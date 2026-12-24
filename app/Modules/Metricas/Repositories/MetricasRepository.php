<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Repositories;

use App\Core\Database;
use App\Modules\Metricas\Services\Filtro;
use App\Modules\Metricas\Services\Indicadores;

/** Lê os totais já agregados. */
final class MetricasRepository
{
    private const SOMAS = ['vagas_oferecidas', 'marcacoes', 'marcacoes_atendidas', 'faltas', 'ausentes', 'canceladas', 'por_atender', 'antecedencia_soma_dias', 'walkins',
        'atendidos', 'atendidos_marcacao', 'incompletos', 'espera_n', 'espera_soma_seg', 'marcados_chamados', 'marcados_a_horas', 'atendimento_n', 'atendimento_soma_seg',
        'avaliacoes_n', 'avaliacoes_soma', 'sem_vagas', 'sem_quota'];

    /** agrupar => expressão SQL sobre a tabela `d` */
    private const GRUPOS = ['tudo' => "'tudo'", 'dia' => 'd.data', 'semana' => 'd.data - INTERVAL WEEKDAY(d.data) DAY', 'mes' => "DATE_FORMAT(d.data, '%Y-%m-01')",
        'posto' => 'd.posto_id', 'servico' => 'd.servico_id'];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Somas prontas para `Indicadores::calcular`.
     *
     * @return array<int|string, array<string, mixed>> por grupo, pela ordem do grupo
     */
    public function somas(Filtro $filtro, string $agrupar = 'tudo'): array
    {
        $grupo = self::GRUPOS[$agrupar];
        [$onde, $parametros] = $filtro->sql('d');
        $colunas = implode(', ', array_map(static fn (string $c): string => "SUM(d.{$c}) AS {$c}", self::SOMAS));
        $grupos = array_column($this->db->linhas("SELECT {$grupo} AS g, {$colunas} FROM metricas_diarias d JOIN postos p ON p.id = d.posto_id
            WHERE {$onde} GROUP BY g ORDER BY g", $parametros), null, 'g');

        $contagens = [];
        foreach ($this->db->linhas("SELECT {$grupo} AS g, d.minutos, SUM(d.total) AS n FROM metricas_esperas d JOIN postos p ON p.id = d.posto_id
            WHERE {$onde} GROUP BY g, d.minutos", $parametros) as $e) {
            $contagens[$e['g']][(int) $e['minutos']] = (int) $e['n'];
        }
        foreach ($contagens as $g => $minutos) {
            $grupos[$g]['espera_p90'] = Indicadores::percentil($minutos, 90);
        }

        // Um balcão atende vários serviços ao mesmo tempo, por isso as horas de balcão não se podem dividir por serviço.
        if ($filtro->servico === null && $agrupar !== 'servico') {
            [$onde, $parametros] = $filtro->sql('d', false);
            foreach ($this->db->linhas("SELECT {$grupo} AS g, SUM(d.atendidos) AS n, SUM(d.aberto_seg) AS seg FROM metricas_funcionarios d JOIN postos p ON p.id = d.posto_id
                WHERE {$onde} GROUP BY g", $parametros) as $b) {
                $grupos[$b['g']] = ($grupos[$b['g']] ?? []) + ['balcao_atendidos' => $b['n'], 'balcao_seg' => $b['seg']];
            }
        }
        ksort($grupos);

        return $grupos;
    }

    /** @return list<array<string, mixed>> por dia da semana (0 = segunda) e hora */
    public function porHora(Filtro $filtro): array
    {
        [$onde, $parametros] = $filtro->sql('d');

        return $this->db->linhas("SELECT WEEKDAY(d.data) AS dia, d.hora, SUM(d.marcados) + SUM(d.walkins) AS n FROM metricas_horas d JOIN postos p ON p.id = d.posto_id
            WHERE {$onde} GROUP BY dia, d.hora", $parametros);
    }

    /** @return list<array<string, mixed>> */
    public function funcionarios(Filtro $filtro): array
    {
        [$onde, $parametros] = $filtro->sql('d', false);

        return $this->db->linhas("SELECT f.id, f.nome, GROUP_CONCAT(DISTINCT p.nome ORDER BY p.nome SEPARATOR ', ') AS postos, COUNT(DISTINCT d.data) AS dias, SUM(d.atendidos) AS atendidos,
                SUM(d.atendimento_n) AS atendimento_n, SUM(d.atendimento_soma_seg) AS atendimento_soma_seg, SUM(d.aberto_seg) AS aberto_seg, SUM(d.pausa_seg) AS pausa_seg
            FROM metricas_funcionarios d JOIN postos p ON p.id = d.posto_id JOIN funcionarios f ON f.id = d.funcionario_id
            WHERE {$onde} GROUP BY f.id, f.nome ORDER BY atendidos DESC, f.nome", $parametros);
    }

    /** Uma linha por médico com marcações ou horas abertas no período (RF-77). @return list<array<string, mixed>> */
    public function medicos(Filtro $filtro): array
    {
        [$onde, $parametros] = $filtro->sql('m');
        $feito = array_column($this->db->linhas("SELECT m.profissional_id AS id, COUNT(*) AS marcacoes, SUM(m.estado IN ('CONCLUIDA', 'INCOMPLETA')) AS atendidos, SUM(m.estado IN ('FALTOU', 'AUSENTE')) AS faltas,
                AVG(GREATEST(0, TIMESTAMPDIFF(SECOND, s.ordem_em, s.chamada_em))) AS espera, AVG(TIMESTAMPDIFF(SECOND, s.inicio_atendimento_em, s.fim_atendimento_em)) AS atendimento, AVG(a.nota) AS nota
            FROM marcacoes m JOIN postos p ON p.id = m.posto_id LEFT JOIN senhas s ON s.marcacao_id = m.id AND s.servico_id = m.servico_id LEFT JOIN avaliacoes a ON a.marcacao_id = m.id
            WHERE m.profissional_id IS NOT NULL AND m.estado NOT IN ('RESERVADA', 'EXPIRADA', 'CANCELADA') AND {$onde} GROUP BY m.profissional_id", $parametros), null, 'id');
        [$onde, $parametros] = $filtro->sql('v');
        // Em minutos: quem faz dois serviços às mesmas horas não tem o dobro do tempo.
        $duracao = 'TIMESTAMPDIFF(MINUTE, TIMESTAMP(v.data, v.hora_inicio), TIMESTAMP(v.data, v.hora_fim))';
        $aberto = array_column($this->db->linhas("SELECT id, SUM(aberto) AS lugares, SUM(cheio) AS ocupadas FROM (
                SELECT id, data, posto_id, MAX(aberto) AS aberto, SUM(cheio) AS cheio FROM (
                    SELECT v.profissional_id AS id, v.data, v.posto_id, v.servico_id, SUM({$duracao} * IF(v.bloqueada = 1, v.ocupadas, v.capacidade)) AS aberto, SUM({$duracao} * v.ocupadas) AS cheio
                      FROM vagas v JOIN postos p ON p.id = v.posto_id WHERE v.profissional_id > 0 AND {$onde} GROUP BY v.profissional_id, v.data, v.posto_id, v.servico_id
                ) s GROUP BY id, data, posto_id
            ) d GROUP BY id HAVING lugares > 0", $parametros), null, 'id');
        $ids = array_keys($feito + $aberto);

        return $ids === [] ? [] : array_map(static fn (array $m): array => $m + ($feito[$m['id']] ?? []) + ($aberto[$m['id']] ?? []),
            $this->db->linhas('SELECT id, nome, especialidade FROM profissionais WHERE id IN (' . implode(',', array_map(intval(...), $ids)) . ') ORDER BY nome, id'));
    }

    public function temMedicos(): bool
    {
        return $this->db->valor('SELECT 1 FROM profissionais LIMIT 1') !== false;
    }

    /** @return array<int, array<string, mixed>> por id. Inclui os postos inactivos, porque têm histórico */
    public function postos(Filtro $filtro): array
    {
        [$onde, $parametros] = $filtro->sqlPostos();

        return array_column($this->db->linhas("SELECT p.id, p.codigo, p.nome, p.provincia, p.municipio, p.fuso_horario, p.activo FROM postos p WHERE {$onde} ORDER BY p.nome", $parametros), null, 'id');
    }

    /** @return array<int, string> */
    public function servicos(): array
    {
        return array_column($this->db->linhas('SELECT id, nome FROM servicos ORDER BY nome'), 'nome', 'id');
    }

    /** @return array<int, int> id => minutos previstos, para comparar com o K8 */
    public function duracoes(): array
    {
        return array_map(intval(...), array_column($this->db->linhas('SELECT id, duracao_min FROM servicos'), 'duracao_min', 'id'));
    }
}
