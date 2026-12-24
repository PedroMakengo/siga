<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Services;

use App\Core\Database;
use App\Modules\Fila\Repositories\FilaRepository;
use DateTimeImmutable;
use DateTimeZone;

/** O dia de hoje, lido directamente das marcações e das senhas (SDD 10 §10.2, "Hoje"). */
final class TempoRealService
{
    /** A partir de quantos minutos uma espera passa a meta (K6). */
    public const META_ESPERA = Indicadores::LISTA['espera'][3];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<int, string> $postos id => nome. Com um só, a lista traz os balcões; com vários, `postos` traz o resumo de cada um
     * @return array<string, mixed>
     */
    public function hoje(array $postos): array
    {
        $dados = ['marcados' => 0, 'atendidos' => 0, 'em_espera' => 0, 'espera' => null, 'faltas' => 0, 'balcoes_abertos' => 0, 'balcoes_pausa' => 0, 'balcoes' => 0, 'horas' => [], 'lista' => [],
            'por_chegar' => 0, 'ultima_hora' => 0, 'antiga' => null, 'servicos' => [], 'postos' => [], 'alertas' => []];
        if ($postos === []) {
            return $dados;
        }
        // Cada posto tem a sua data de hoje.
        $ids = implode(',', array_map(intval(...), array_keys($postos)));
        $dias = [];
        $fusos = [];
        foreach ($this->db->linhas("SELECT id, fuso_horario FROM postos WHERE id IN ({$ids})") as $p) {
            $dias[FilaRepository::hoje($p)][] = (int) $p['id'];
            $fusos[(int) $p['id']] = new DateTimeZone($p['fuso_horario']);
        }
        $onde = implode(' OR ', array_map(static fn (string $dia, array $em): string => "(posto_id IN (" . implode(',', $em) . ") AND data = '{$dia}')", array_keys($dias), $dias));

        $horas = [];
        $somarHora = static function (int $hora, string $campo, int $n) use (&$horas): void {
            $horas[$hora] ??= ['marcados' => 0, 'atendidos' => 0, 'walkins' => 0];
            $horas[$hora][$campo] += $n;
        };
        foreach ($this->db->linhas("SELECT HOUR(hora) AS h, estado, COUNT(*) AS n FROM marcacoes WHERE ({$onde}) AND estado NOT IN ('RESERVADA', 'EXPIRADA', 'CANCELADA') GROUP BY h, estado") as $m) {
            $dados['marcados'] += (int) $m['n'];
            $dados['por_chegar'] += $m['estado'] === 'CONFIRMADA' ? (int) $m['n'] : 0;
            $dados['faltas'] += in_array($m['estado'], ['FALTOU', 'AUSENTE'], true) ? (int) $m['n'] : 0;
            $somarHora((int) $m['h'], 'marcados', (int) $m['n']);
        }
        $esperas = [];
        $filas = [];
        foreach ($this->db->linhas("SELECT posto_id, servico_id, estado, tipo, transferida_de, emitida_em, ordem_em, inicio_atendimento_em, fim_atendimento_em FROM senhas WHERE {$onde}") as $s) {
            $hora = static fn (string $quando): int => (int) (new DateTimeImmutable($quando))->setTimezone($fusos[(int) $s['posto_id']])->format('G');
            if ($s['tipo'] === 'WALKIN' && $s['transferida_de'] === null) {
                $somarHora($hora($s['emitida_em']), 'walkins', 1);
            }
            if ($s['estado'] === 'EM_ESPERA') {
                $dados['em_espera']++;
                $esperas[] = $filas[(int) $s['posto_id']][(int) $s['servico_id']][] = max(0, time() - strtotime($s['ordem_em']));
            } elseif (in_array($s['estado'], ['CONCLUIDA', 'INCOMPLETA'], true)) {
                $dados['atendidos']++;
                $dados['ultima_hora'] += (int) ($s['fim_atendimento_em'] !== null && strtotime($s['fim_atendimento_em']) > time() - 3600);
                if ($s['inicio_atendimento_em'] !== null) {
                    $somarHora($hora($s['inicio_atendimento_em']), 'atendidos', 1);
                }
            }
        }
        $dados['antiga'] = $esperas === [] ? null : intdiv(max($esperas), 60);
        $dados['espera'] = $esperas === [] ? null : (int) round(array_sum($esperas) / count($esperas) / 60);
        if ($horas !== []) {
            foreach (range(min(array_keys($horas)), max(array_keys($horas))) as $h) {
                $dados['horas'][$h] = $horas[$h] ?? ['marcados' => 0, 'atendidos' => 0, 'walkins' => 0];
            }
        }

        $balcoes = $this->balcoes($ids, $onde);
        $dados['balcoes'] = count($balcoes);
        foreach ($balcoes as $b) {
            $dados['balcoes_abertos'] += (int) ($b['estado'] !== 'fechado');
            $dados['balcoes_pausa'] += (int) ($b['estado'] === 'pausa');
        }
        $dados['lista'] = count($postos) === 1 ? $balcoes : [];
        foreach ($postos as $id => $nome) {
            $this->juntarPosto($dados, $id, $nome, $filas[$id] ?? [], array_filter($balcoes, static fn (array $b): bool => $b['posto'] === $id), count($postos) === 1);
        }
        usort($dados['servicos'], static fn (array $a, array $b): int => [$b['em_espera'], $b['antiga']] <=> [$a['em_espera'], $a['antiga']]);
        usort($dados['postos'], static fn (array $a, array $b): int => [$b['em_espera'], $b['abertos'], $a['nome']] <=> [$a['em_espera'], $a['abertos'], $b['nome']]);
        $peso = ['sem_balcao' => 0, 'servico' => 1, 'espera' => 2];
        usort($dados['alertas'], static fn (array $a, array $b): int => [$peso[$a['tipo']], $b['n']] <=> [$peso[$b['tipo']], $a['n']]);

        return $dados;
    }

    /**
     * A fila por serviço, o resumo do posto e o que nele precisa de atenção.
     *
     * @param array<string, mixed> $dados
     * @param array<int, list<int>> $fila serviço => segundos de espera de cada pessoa
     * @param array<int, array<string, mixed>> $balcoes os deste posto
     */
    private function juntarPosto(array &$dados, int $id, string $nome, array $fila, array $balcoes, bool $unico): void
    {
        $abertos = array_filter($balcoes, static fn (array $b): bool => $b['estado'] !== 'fechado');
        $esperas = array_merge(...array_values($fila));
        $alerta = static function (string $tipo, int $n, ?string $servico = null) use (&$dados, $id, $nome, $esperas): void {
            $dados['alertas'][] = ['tipo' => $tipo, 'posto' => $id, 'nome' => $nome, 'n' => $n, 'servico' => $servico, 'antiga' => intdiv(max($esperas), 60)];
        };
        if (!$unico) {
            $dados['postos'][] = ['id' => $id, 'nome' => $nome, 'em_espera' => count($esperas), 'antiga' => $esperas === [] ? null : intdiv(max($esperas), 60), 'abertos' => count($abertos), 'balcoes' => count($balcoes)];
        }
        if ($fila === []) {
            return;
        }
        $nomes = array_column($this->db->linhas('SELECT id, nome FROM servicos WHERE id IN (' . implode(',', array_keys($fila)) . ')'), 'nome', 'id');
        foreach ($fila as $servico => $segundos) {
            $atendem = count(array_filter($abertos, static fn (array $b): bool => in_array($servico, $b['servicos'], true)));
            if ($unico) {
                $dados['servicos'][] = ['nome' => $nomes[$servico], 'em_espera' => count($segundos), 'antiga' => intdiv(max($segundos), 60), 'balcoes' => $atendem];
            }
            if ($atendem === 0 && $abertos !== []) {
                $alerta('servico', count($segundos), $nomes[$servico]);
            }
        }
        if ($abertos === []) {
            $alerta('sem_balcao', count($esperas));
        }
        $passaram = count(array_filter($esperas, static fn (int $s): bool => $s > self::META_ESPERA * 60));
        if ($passaram > 0) {
            $alerta('espera', $passaram);
        }
    }

    /** @return list<array<string, mixed>> */
    private function balcoes(string $ids, string $onde): array
    {
        return array_map(static fn (array $b): array => [
            'numero' => $b['numero'],
            'posto' => (int) $b['posto_id'],
            'servicos' => array_map(intval(...), explode(',', (string) $b['servicos'])),
            'funcionario' => $b['funcionario'],
            'estado' => match (true) {
                $b['funcionario'] === null => 'fechado', $b['sessao'] === 'EM_PAUSA' => 'pausa', $b['senha'] !== null => 'atender', default => 'livre',
            },
            'senha' => $b['senha'],
            'atendidos' => (int) $b['atendidos'],
            'media' => $b['media'] === null ? null : (int) $b['media'],
        ], $this->db->linhas("SELECT b.numero, b.posto_id, f.nome AS funcionario, (SELECT GROUP_CONCAT(bs.servico_id) FROM balcao_servicos bs WHERE bs.balcao_id = b.id
                AND NOT EXISTS (SELECT 1 FROM profissionais pr WHERE pr.funcionario_id = sb.funcionario_id AND pr.activo = 1
                    AND NOT EXISTS (SELECT 1 FROM profissional_servicos ps WHERE ps.profissional_id = pr.id AND ps.servico_id = bs.servico_id))) AS servicos, sb.estado AS sessao, COALESCE(t.atendidos, 0) AS atendidos, t.media,
                (SELECT a.numero FROM senhas a WHERE a.balcao_id = b.id AND a.estado IN ('CHAMADA', 'EM_ATENDIMENTO') ORDER BY a.id DESC LIMIT 1) AS senha
            FROM balcoes b LEFT JOIN sessoes_balcao sb ON sb.balcao_id = b.id AND sb.fim IS NULL AND sb.inicio >= NOW() - INTERVAL 24 HOUR LEFT JOIN funcionarios f ON f.id = sb.funcionario_id
            LEFT JOIN (SELECT balcao_id, COUNT(*) AS atendidos, ROUND(AVG(TIMESTAMPDIFF(SECOND, inicio_atendimento_em, fim_atendimento_em)) / 60) AS media FROM senhas
                WHERE ({$onde}) AND estado IN ('CONCLUIDA', 'INCOMPLETA') GROUP BY balcao_id) t ON t.balcao_id = b.id
            WHERE b.posto_id IN ({$ids}) AND b.activo = 1 ORDER BY LENGTH(b.numero), b.numero"));
    }
}
