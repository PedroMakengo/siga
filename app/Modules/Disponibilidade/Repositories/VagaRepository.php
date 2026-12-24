<?php

declare(strict_types=1);

namespace App\Modules\Disponibilidade\Repositories;

use App\Core\Database;
use App\Shared\Horario;

final class VagaRepository
{
    private const LOTE = 500;
    /** O médico da vaga `v` não tem outro paciente a essa hora, seja de que serviço ou posto for (RN-23). Sem médico, é sempre verdade. */
    private const MEDICO_LIVRE = "(v.profissional_id = 0 OR NOT EXISTS (SELECT 1 FROM marcacoes o JOIN vagas ov ON ov.id = o.vaga_id
        WHERE o.profissional_id = v.profissional_id AND o.data = v.data AND o.hora < v.hora_fim AND ov.hora_fim > v.hora_inicio
          AND (o.estado IN ('CONFIRMADA', 'EM_FILA', 'EM_ATENDIMENTO') OR (o.estado = 'RESERVADA' AND o.expira_em > NOW()))))";
    /** RN-24: quantas marcações o médico já tem nesse dia. */
    private const CARGA = "IF(v.profissional_id = 0, 0, (SELECT COUNT(*) FROM marcacoes c WHERE c.profissional_id = v.profissional_id AND c.data = v.data AND c.estado NOT IN ('CANCELADA', 'EXPIRADA')))";

    public function __construct(private readonly Database $db)
    {
    }

    /** Tranca o posto: duas gerações para o mesmo posto esperam uma pela outra. @return array<string, mixed>|null */
    public function trancarPosto(int $posto): ?array
    {
        return $this->db->linha('SELECT id, provincia, activo, fuso_horario FROM postos WHERE id = ? FOR UPDATE', [$posto]);
    }

    /** @return list<array<string, mixed>> serviços que o posto presta */
    public function servicos(int $posto, ?int $servico): array
    {
        return $this->db->linhas(
            'SELECT s.id, s.duracao_min, s.permite_walkin, s.com_profissional, ps.quota_walkin_pct, ps.capacidade_max_dia
               FROM posto_servicos ps JOIN servicos s ON s.id = ps.servico_id
              WHERE ps.posto_id = ? AND ps.activo = 1 AND s.activo = 1 AND (? IS NULL OR s.id = ?)',
            [$posto, $servico, $servico],
        );
    }

    /** @return array<int, list<int>> serviço => balcões activos que o atendem */
    public function balcoesPorServico(int $posto): array
    {
        $balcoes = [];
        foreach ($this->db->linhas(
            'SELECT bs.servico_id, b.id FROM balcoes b JOIN balcao_servicos bs ON bs.balcao_id = b.id WHERE b.posto_id = ? AND b.activo = 1',
            [$posto],
        ) as $linha) {
            $balcoes[(int) $linha['servico_id']][] = (int) $linha['id'];
        }

        return $balcoes;
    }

    /** Médicos activos com horário no posto. @return array<int, array{servicos: list<int>, horario: array<int, list<array{string, string}>>}> por id */
    public function medicos(int $posto): array
    {
        $medicos = [];
        foreach ($this->db->linhas(
            'SELECT h.profissional_id, h.dia_semana, h.hora_inicio, h.hora_fim FROM horarios_profissional h JOIN profissionais p ON p.id = h.profissional_id AND p.activo = 1
              WHERE h.posto_id = ? ORDER BY h.profissional_id, h.dia_semana, h.hora_inicio',
            [$posto],
        ) as $linha) {
            $medicos[(int) $linha['profissional_id']][] = $linha;
        }
        $servicos = [];
        foreach ($medicos === [] ? [] : $this->db->linhas('SELECT profissional_id, servico_id FROM profissional_servicos') as $linha) {
            $servicos[(int) $linha['profissional_id']][] = (int) $linha['servico_id'];
        }
        foreach ($medicos as $id => $linhas) {
            $medicos[$id] = ['servicos' => $servicos[$id] ?? [], 'horario' => Horario::deLinhas($linhas)];
        }

        return $medicos;
    }

    /** Os que o paciente pode escolher (RF-74). Vazio se o serviço não tiver médico. @return list<array{id: int, nome: string, especialidade: ?string, fotografia: ?string}> */
    public function medicosDoServico(int $posto, int $servico): array
    {
        return array_map(static fn (array $m): array => ['id' => (int) $m['id']] + $m, $this->db->linhas(
            'SELECT p.id, p.nome, p.especialidade, p.fotografia FROM profissionais p
               JOIN profissional_servicos ps ON ps.profissional_id = p.id AND ps.servico_id = ? JOIN servicos s ON s.id = ps.servico_id AND s.com_profissional = 1
              WHERE p.activo = 1 AND EXISTS (SELECT 1 FROM horarios_profissional h WHERE h.profissional_id = p.id AND h.posto_id = ?) ORDER BY p.nome, p.id',
            [$servico, $posto],
        ));
    }

    /** @return array<string, string> data => nome */
    public function feriados(string $provincia, string $de, string $ate): array
    {
        return array_column($this->db->linhas(
            'SELECT data, nome FROM feriados WHERE data BETWEEN ? AND ? AND (provincia IS NULL OR provincia = ?) ORDER BY provincia IS NULL',
            [$de, $ate, $provincia],
        ), 'nome', 'data');
    }

    /** @return list<array<string, mixed>> */
    public function bloqueios(int $posto, string $de, string $ate): array
    {
        return $this->db->linhas(
            "SELECT servico_id, balcao_id, profissional_id, DATE_FORMAT(inicio, '%Y-%m-%d %H:%i') AS inicio, DATE_FORMAT(fim, '%Y-%m-%d %H:%i') AS fim
               FROM bloqueios WHERE posto_id = ? AND inicio < ? + INTERVAL 1 DAY AND fim > ?",
            [$posto, $ate, $de],
        );
    }

    /** @return array<int, array<int, array<string, array<string, array<string, mixed>>>>> serviço => médico (0 = sem médico) => data => hora => vaga */
    public function existentes(int $posto, string $de, string $ate, ?int $servico): array
    {
        $vagas = [];
        foreach ($this->db->linhas(
            "SELECT id, servico_id, profissional_id, data, TIME_FORMAT(hora_inicio, '%H:%i') AS inicio, TIME_FORMAT(hora_fim, '%H:%i') AS fim, capacidade, capacidade_prevista, ocupadas, bloqueada
               FROM vagas WHERE posto_id = ? AND data BETWEEN ? AND ? AND (? IS NULL OR servico_id = ?)",
            [$posto, $de, $ate, $servico, $servico],
        ) as $vaga) {
            $vagas[(int) $vaga['servico_id']][(int) $vaga['profissional_id']][$vaga['data']][$vaga['inicio']] = $vaga;
        }

        return $vagas;
    }

    public function ultimaData(int $posto): ?string
    {
        $data = $this->db->valor('SELECT MAX(data) FROM vagas WHERE posto_id = ?', [$posto]);

        return is_string($data) ? $data : null;
    }

    /**
     * Cria ou acerta vagas. A capacidade nunca fica abaixo do que já está ocupado, e a hora de fim de uma
     * vaga ocupada não muda, mesmo que alguém marque enquanto isto corre.
     *
     * @param list<array{int, string, string, string, int, int}> $vagas [serviço, data, início, fim, capacidade, médico]
     */
    public function gravar(int $posto, array $vagas): void
    {
        foreach (array_chunk($vagas, self::LOTE) as $lote) {
            $valores = [];
            foreach ($lote as $vaga) {
                array_push($valores, $posto, ...$vaga, ...[$vaga[4]]);
            }
            $this->db->executar(
                'INSERT INTO vagas (posto_id, servico_id, data, hora_inicio, hora_fim, capacidade, profissional_id, capacidade_prevista) VALUES '
                . implode(', ', array_fill(0, count($lote), '(?, ?, ?, ?, ?, ?, ?, ?)'))
                . ' ON DUPLICATE KEY UPDATE capacidade = GREATEST(VALUES(capacidade), ocupadas), capacidade_prevista = VALUES(capacidade_prevista),
                    hora_fim = IF(ocupadas > 0, hora_fim, VALUES(hora_fim)), bloqueada = 0',
                $valores,
            );
        }
    }

    /**
     * Retira vagas que deixaram de existir. As que têm marcações, mesmo canceladas, ficam bloqueadas.
     *
     * @param list<int> $ids
     */
    public function retirar(array $ids): void
    {
        foreach (array_chunk($ids, self::LOTE) as $lote) {
            $lugares = implode(', ', array_fill(0, count($lote), '?'));
            $this->db->executar("UPDATE vagas SET bloqueada = 1 WHERE id IN ({$lugares})", $lote);
            $this->db->executar(
                "DELETE FROM vagas WHERE id IN ({$lugares}) AND ocupadas = 0 AND NOT EXISTS (SELECT 1 FROM marcacoes m WHERE m.vaga_id = vagas.id)",
                $lote,
            );
        }
    }

    /** @return list<array<string, mixed>> total de lugares por dia, para o backoffice */
    public function resumo(int $posto, string $de): array
    {
        return $this->db->linhas(
            'SELECT data, COUNT(DISTINCT servico_id) AS servicos, SUM(IF(bloqueada = 1, ocupadas, capacidade)) AS capacidade, SUM(ocupadas) AS ocupadas
               FROM vagas WHERE posto_id = ? AND data >= ? GROUP BY data ORDER BY data',
            [$posto, $de],
        );
    }

    /** @return array<string, mixed>|null o serviço naquele posto, se o público o puder marcar */
    public function contexto(int $posto, int $servico): ?array
    {
        return $this->db->linha(
            'SELECT p.id AS posto_id, p.codigo AS posto_codigo, p.provincia, p.fuso_horario, s.id AS servico_id, s.limite_semanal, s.intervalo_min_dias
               FROM posto_servicos ps
               JOIN postos p ON p.id = ps.posto_id AND p.activo = 1
               JOIN entidades e ON e.id = p.entidade_id AND e.activo = 1
               JOIN servicos s ON s.id = ps.servico_id AND s.activo = 1
              WHERE ps.posto_id = ? AND ps.servico_id = ? AND ps.activo = 1',
            [$posto, $servico],
        );
    }

    /**
     * Totais por dia. `abertas` são os lugares do dia; `livres`, os que ainda se podem marcar depois de $minimo.
     *
     * @return array<string, array{abertas: int, dentro: int, livres: int}>
     */
    public function dias(int $posto, int $servico, string $de, string $ate, string $minimo, ?int $medico = null): array
    {
        $dias = [];
        foreach ($this->db->linhas(
            'SELECT data, SUM(capacidade) AS abertas, SUM(IF(TIMESTAMP(data, hora_inicio) >= ?, capacidade, 0)) AS dentro,
                    SUM(IF(TIMESTAMP(data, hora_inicio) >= ? AND ' . self::MEDICO_LIVRE . ', capacidade - ocupadas, 0)) AS livres
               FROM vagas v WHERE posto_id = ? AND servico_id = ? AND bloqueada = 0 AND data BETWEEN ? AND ? AND (? IS NULL OR profissional_id = ?) GROUP BY data',
            [$minimo, $minimo, $posto, $servico, $de, $ate, $medico, $medico],
        ) as $dia) {
            $dias[$dia['data']] = ['abertas' => (int) $dia['abertas'], 'dentro' => (int) $dia['dentro'], 'livres' => (int) $dia['livres']];
        }

        return $dias;
    }

    /**
     * Todos os períodos do dia; os cheios vêm com `livres` a 0. Sem médico escolhido, cada hora traz a vaga do primeiro disponível (RN-24).
     *
     * @return list<array{vaga_id: int, hora: string, fim: string, livres: int, medico?: string}>
     */
    public function horas(int $posto, int $servico, string $data, string $minimo, ?int $medico = null): array
    {
        $horas = [];
        foreach ($this->db->linhas(
            "SELECT v.id, TIME_FORMAT(v.hora_inicio, '%H:%i') AS hora, TIME_FORMAT(v.hora_fim, '%H:%i') AS fim, IF(" . self::MEDICO_LIVRE . ', v.capacidade - v.ocupadas, 0) AS livres, p.nome AS medico
               FROM vagas v LEFT JOIN profissionais p ON p.id = v.profissional_id
              WHERE v.posto_id = ? AND v.servico_id = ? AND v.data = ? AND v.bloqueada = 0 AND TIMESTAMP(v.data, v.hora_inicio) >= ? AND (? IS NULL OR v.profissional_id = ?)
              ORDER BY v.hora_inicio, livres = 0, ' . self::CARGA . ', v.profissional_id',
            [$posto, $servico, $data, $minimo, $medico, $medico],
        ) as $v) {
            $horas[$v['hora']] ??= ['vaga_id' => (int) $v['id'], 'hora' => $v['hora'], 'fim' => $v['fim'], 'livres' => 0] + ($v['medico'] === null ? [] : ['medico' => $v['medico']]);
            $horas[$v['hora']]['livres'] += (int) $v['livres'];
        }

        return array_values($horas);
    }

    /** Vagas livres dos médicos que atendem o mesmo serviço à mesma hora, pela ordem da RN-24. @return list<int> */
    public function mesmaHora(int $vaga): array
    {
        return array_map(intval(...), array_column($this->db->linhas(
            'SELECT v.id FROM vagas e JOIN vagas v ON v.posto_id = e.posto_id AND v.servico_id = e.servico_id AND v.data = e.data AND v.hora_inicio = e.hora_inicio
              WHERE e.id = ? AND v.bloqueada = 0 AND v.ocupadas < v.capacidade AND ' . self::MEDICO_LIVRE . ' ORDER BY ' . self::CARGA . ', v.profissional_id',
            [$vaga],
        ), 'id'));
    }

    /**
     * Marcações do utente que contam para o limite do serviço (RN-01), em qualquer posto.
     * A reserva temporária não entra: uma reserva nova substitui-a.
     *
     * @return list<array{id: int, codigo: string, data: string, hora: string, posto: string}>
     */
    public function marcacoesDoUtente(int $utente, int $servico, string $de, string $ate, int $excepto): array
    {
        return $this->db->linhas(
            "SELECT m.id, m.codigo, m.data, TIME_FORMAT(m.hora, '%H:%i') AS hora, p.nome AS posto
               FROM marcacoes m JOIN postos p ON p.id = m.posto_id
              WHERE m.utente_id = ? AND m.servico_id = ? AND m.data BETWEEN ? AND ? AND m.estado NOT IN ('CANCELADA', 'EXPIRADA', 'RESERVADA')
                AND m.id <> ?
              ORDER BY m.data, m.hora",
            [$utente, $servico, $de, $ate, $excepto],
        );
    }

    /** Com lugar, da mais próxima de $quando para a mais distante. À mesma hora, primeiro a do médico indicado. @return list<array{id: int, data: string, hora: string, profissional_id: int}> */
    public function proximas(int $posto, int $servico, string $quando, string $minimo, string $ultimo, int $medico = 0): array
    {
        return $this->db->linhas(
            "SELECT id, data, TIME_FORMAT(hora_inicio, '%H:%i') AS hora, profissional_id FROM vagas v
              WHERE posto_id = ? AND servico_id = ? AND data BETWEEN ? AND ? AND bloqueada = 0 AND ocupadas < capacidade
                AND TIMESTAMP(data, hora_inicio) >= ? AND " . self::MEDICO_LIVRE . '
              ORDER BY ABS(TIMESTAMPDIFF(MINUTE, ?, TIMESTAMP(data, hora_inicio))), data, hora_inicio, profissional_id <> ?, profissional_id',
            [$posto, $servico, substr($minimo, 0, 10), $ultimo, $minimo, $quando, $medico],
        );
    }

    /** Primeiro dia com um lugar livre entre $minimo (data e hora) e $ultimo. */
    public function primeiraData(int $posto, ?int $servico, string $minimo, string $ultimo): ?string
    {
        $data = $this->db->valor(
            'SELECT v.data FROM vagas v
              WHERE v.posto_id = ? AND v.data BETWEEN ? AND ? AND v.bloqueada = 0 AND v.ocupadas < v.capacidade
                AND TIMESTAMP(v.data, v.hora_inicio) >= ? AND (? IS NULL OR v.servico_id = ?) AND ' . self::MEDICO_LIVRE . '
              ORDER BY v.data, v.hora_inicio LIMIT 1',
            [$posto, substr($minimo, 0, 10), $ultimo, $minimo, $servico, $servico],
        );

        return is_string($data) ? $data : null;
    }
}
