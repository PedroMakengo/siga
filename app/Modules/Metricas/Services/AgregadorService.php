<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Services;

use App\Core\Database;
use App\Shared\Exceptions\ErroDominio;
use DateTimeImmutable;
use DateTimeZone;

/** Preenche as tabelas `metricas_*` a partir das marcações e das senhas (SDD 10 §10.3). Pode repetir-se: substitui o que lá estava. */
final class AgregadorService
{
    private const ESTADOS = ['CONCLUIDA' => 'marcacoes_atendidas', 'INCOMPLETA' => 'marcacoes_atendidas', 'FALTOU' => 'faltas', 'AUSENTE' => 'ausentes',
        'CANCELADA' => 'canceladas', 'CONFIRMADA' => 'por_atender', 'EM_FILA' => 'por_atender', 'EM_ATENDIMENTO' => 'por_atender'];
    private const BLOCO_DIAS = 31;

    /** @var array<string, array<int, array<string, int>>> data => serviço => coluna => valor */
    private array $dias;
    /** @var array<string, array<int, array<int, int>>> data => serviço => minutos => pessoas */
    private array $esperas;
    /** @var array<string, array<int, array<int, array<string, int>>>> data => serviço => hora => coluna => valor */
    private array $horas;
    /** @var array<string, array<int, array<string, int>>> data => funcionário => coluna => valor */
    private array $pessoas;

    public function __construct(private readonly Database $db)
    {
    }

    /** O dia corrente e o anterior, no fuso de cada posto. @return int dias de posto calculados */
    public function actuais(int $dias = 1): int
    {
        $total = 0;
        foreach ($this->postos() as $posto) {
            $hoje = new DateTimeImmutable('now', new DateTimeZone($posto['fuso_horario']));
            $total += $this->posto($posto, $hoje->modify("-{$dias} days")->format('Y-m-d'), $hoje->format('Y-m-d'));
        }

        return $total;
    }

    /** @return int dias de posto calculados */
    public function intervalo(string $de, string $ate): int
    {
        foreach ([$de, $ate] as $data) {
            if (DateTimeImmutable::createFromFormat('!Y-m-d', $data)?->format('Y-m-d') !== $data) {
                throw new ErroDominio('DATA_INVALIDA', t('metricas.datas_invalidas'));
            }
        }
        $total = 0;
        foreach ($this->postos() as $posto) {
            $fim = min($ate, (new DateTimeImmutable('now', new DateTimeZone($posto['fuso_horario'])))->format('Y-m-d'));
            for ($dia = $de; $dia <= $fim; $dia = self::mais($ultimo, 1)) {
                $ultimo = min($fim, self::mais($dia, self::BLOCO_DIAS - 1));
                $total += $this->posto($posto, $dia, $ultimo);
            }
        }

        return $total;
    }

    /** @return list<array<string, mixed>> */
    private function postos(): array
    {
        return $this->db->linhas('SELECT id, fuso_horario FROM postos ORDER BY id');
    }

    /** @param array<string, mixed> $posto */
    private function posto(array $posto, string $de, string $ate): int
    {
        $id = (int) $posto['id'];
        $fuso = new DateTimeZone($posto['fuso_horario']);
        $this->db->transaccao(function () use ($id, $fuso, $de, $ate): void {
            [$this->dias, $this->esperas, $this->horas, $this->pessoas] = [[], [], [], []];
            $this->procura($id, $de, $ate);
            $this->senhas($id, $fuso, $de, $ate);
            $this->balcoes($id, $fuso, $de, $ate);
            foreach (['metricas_diarias', 'metricas_esperas', 'metricas_horas', 'metricas_funcionarios'] as $tabela) {
                $this->db->executar("DELETE FROM {$tabela} WHERE posto_id = ? AND data BETWEEN ? AND ?", [$id, $de, $ate]);
            }
            $this->gravar($id);
        }, 3);

        return (int) (new DateTimeImmutable($de))->diff(new DateTimeImmutable($ate))->days + 1;
    }

    /** Vagas, marcações, avaliações e procura não satisfeita. */
    private function procura(int $posto, string $de, string $ate): void
    {
        $filtro = [$posto, $de, $ate];
        foreach ($this->db->linhas('SELECT data, servico_id, SUM(capacidade) AS n FROM vagas
            WHERE posto_id = ? AND data BETWEEN ? AND ? AND bloqueada = 0 GROUP BY data, servico_id', $filtro) as $v) {
            $this->somar($v, 'vagas_oferecidas', (int) $v['n']);
        }
        $estados = "'" . implode("','", array_keys(self::ESTADOS)) . "'";
        foreach ($this->db->linhas("SELECT data, servico_id, HOUR(hora) AS h, estado, COUNT(*) AS n, SUM(GREATEST(0, DATEDIFF(data, criado_em))) AS antes FROM marcacoes
            WHERE posto_id = ? AND data BETWEEN ? AND ? AND estado IN ({$estados}) GROUP BY data, servico_id, h, estado", $filtro) as $m) {
            $this->somar($m, 'marcacoes', (int) $m['n']);
            $this->somar($m, self::ESTADOS[$m['estado']], (int) $m['n']);
            $this->somar($m, 'antecedencia_soma_dias', (int) $m['antes']);
            if ($m['estado'] !== 'CANCELADA') {
                $this->somarHora($m, (int) $m['h'], 'marcados', (int) $m['n']);
            }
        }
        foreach ($this->db->linhas('SELECT m.data, m.servico_id, COUNT(*) AS n, SUM(a.nota) AS soma FROM marcacoes m JOIN avaliacoes a ON a.marcacao_id = m.id
            WHERE m.posto_id = ? AND m.data BETWEEN ? AND ? GROUP BY m.data, m.servico_id', $filtro) as $a) {
            $this->somar($a, 'avaliacoes_n', (int) $a['n']);
            $this->somar($a, 'avaliacoes_soma', (int) $a['soma']);
        }
        foreach ($this->db->linhas('SELECT data, servico_id, motivo, total FROM procura_nao_satisfeita WHERE posto_id = ? AND data BETWEEN ? AND ?', $filtro) as $p) {
            $this->somar($p, $p['motivo'] === 'SEM_VAGAS' ? 'sem_vagas' : 'sem_quota', (int) $p['total']);
        }
    }

    /** Uma transferência dá duas senhas à mesma pessoa: a chegada e a espera contam na primeira, o atendimento na última. */
    private function senhas(int $posto, DateTimeZone $fuso, string $de, string $ate): void
    {
        $linhas = array_column($this->db->linhas('SELECT s.id, s.data, s.servico_id, s.tipo, s.estado, s.funcionario_id, s.emitida_em, s.ordem_em, s.chamada_em, s.inicio_atendimento_em,
                s.fim_atendimento_em, s.transferida_de, m.data AS data_marcada, m.hora AS hora_marcada
            FROM senhas s LEFT JOIN marcacoes m ON m.id = s.marcacao_id WHERE s.posto_id = ? AND s.data BETWEEN ? AND ?', [$posto, $de, $ate]), null, 'id');
        $seguinte = [];
        foreach ($linhas as $s) {
            if ($s['transferida_de'] !== null) {
                $seguinte[$s['transferida_de']] = $s['id'];
            }
        }
        foreach ($linhas as $s) {
            if ($s['transferida_de'] === null) {
                if ($s['tipo'] === 'WALKIN') {
                    $this->somar($s, 'walkins', 1);
                    $this->somarHora($s, self::hora($s['emitida_em'], $fuso), 'walkins', 1);
                }
                if ($s['chamada_em'] !== null) {
                    $espera = max(0, strtotime($s['chamada_em']) - strtotime($s['ordem_em']));
                    $this->somar($s, 'espera_n', 1);
                    $this->somar($s, 'espera_soma_seg', $espera);
                    $minutos = (int) round($espera / 60);
                    $this->esperas[$s['data']][(int) $s['servico_id']][$minutos] = ($this->esperas[$s['data']][(int) $s['servico_id']][$minutos] ?? 0) + 1;

                    // A marcação passa para a última senha.
                    for ($ultima = $s; isset($seguinte[$ultima['id']]); $ultima = $linhas[$seguinte[$ultima['id']]]);
                    if ($s['tipo'] === 'MARCACAO' && $ultima['hora_marcada'] !== null) {
                        $marcada = new DateTimeImmutable("{$ultima['data_marcada']} {$ultima['hora_marcada']}", $fuso);
                        $this->somar($s, 'marcados_chamados', 1);
                        $this->somar($s, 'marcados_a_horas', (int) (strtotime($s['chamada_em']) <= $marcada->getTimestamp() + Indicadores::PONTUAL_SEG));
                    }
                }
            }
            if (!in_array($s['estado'], ['CONCLUIDA', 'INCOMPLETA'], true)) {
                continue;
            }
            $this->somar($s, 'atendidos', 1);
            $this->somar($s, 'atendidos_marcacao', (int) ($s['tipo'] === 'MARCACAO'));
            $this->somar($s, 'incompletos', (int) ($s['estado'] === 'INCOMPLETA'));
            if ($s['inicio_atendimento_em'] !== null) {
                $this->somarHora($s, self::hora($s['inicio_atendimento_em'], $fuso), 'atendidos', 1);
            }
            $duracao = $s['inicio_atendimento_em'] === null || $s['fim_atendimento_em'] === null ? null
                : max(0, strtotime($s['fim_atendimento_em']) - strtotime($s['inicio_atendimento_em']));
            if ($duracao !== null) {
                $this->somar($s, 'atendimento_n', 1);
                $this->somar($s, 'atendimento_soma_seg', $duracao);
            }
            if ($s['funcionario_id'] !== null) {
                $this->somarPessoa($s['data'], (int) $s['funcionario_id'], ['atendidos' => 1, 'atendimento_n' => (int) ($duracao !== null), 'atendimento_soma_seg' => $duracao ?? 0]);
            }
        }
    }

    /** Tempo de balcão aberto e em pausa. Um balcão por fechar conta até agora, ou até ao fim desse dia. */
    private function balcoes(int $posto, DateTimeZone $fuso, string $de, string $ate): void
    {
        $servidor = new DateTimeZone(date_default_timezone_get());
        $limite = static fn (string $dia): string => (new DateTimeImmutable("{$dia} 00:00", $fuso))->setTimezone($servidor)->format('Y-m-d H:i:s');
        foreach ($this->db->linhas('SELECT sb.funcionario_id, sb.inicio, sb.fim, sb.estado FROM balcoes b JOIN sessoes_balcao sb ON sb.balcao_id = b.id
            WHERE b.posto_id = ? AND sb.inicio >= ? AND sb.inicio < ?', [$posto, $limite($de), $limite(self::mais($ate, 1))]) as $s) {
            $inicio = strtotime($s['inicio']);
            $dia = (new DateTimeImmutable("@{$inicio}"))->setTimezone($fuso)->format('Y-m-d');
            $fim = min($s['fim'] === null ? time() : strtotime($s['fim']), (new DateTimeImmutable(self::mais($dia, 1), $fuso))->getTimestamp());
            $this->somarPessoa($dia, (int) $s['funcionario_id'], [$s['estado'] === 'EM_PAUSA' ? 'pausa_seg' : 'aberto_seg' => max(0, $fim - $inicio)]);
        }
    }

    private function gravar(int $posto): void
    {
        foreach ($this->dias as $data => $servicos) {
            foreach ($servicos as $servico => $valores) {
                $this->db->inserir('metricas_diarias', ['data' => $data, 'posto_id' => $posto, 'servico_id' => $servico] + $valores);
            }
        }
        foreach ($this->horas as $data => $servicos) {
            foreach ($servicos as $servico => $horas) {
                foreach ($horas as $hora => $valores) {
                    $this->db->inserir('metricas_horas', ['data' => $data, 'posto_id' => $posto, 'servico_id' => $servico, 'hora' => $hora] + $valores);
                }
            }
        }
        foreach ($this->esperas as $data => $servicos) {
            foreach ($servicos as $servico => $minutos) {
                foreach ($minutos as $minuto => $total) {
                    $this->db->inserir('metricas_esperas', ['data' => $data, 'posto_id' => $posto, 'servico_id' => $servico, 'minutos' => $minuto, 'total' => $total]);
                }
            }
        }
        foreach ($this->pessoas as $data => $pessoas) {
            foreach ($pessoas as $pessoa => $valores) {
                $this->db->inserir('metricas_funcionarios', ['data' => $data, 'posto_id' => $posto, 'funcionario_id' => $pessoa] + $valores);
            }
        }
    }

    /** @param array<string, mixed> $linha com `data` e `servico_id` */
    private function somar(array $linha, string $coluna, int $valor): void
    {
        $dia = &$this->dias[$linha['data']][(int) $linha['servico_id']][$coluna];
        $dia = ($dia ?? 0) + $valor;
    }

    /** @param array<string, mixed> $linha */
    private function somarHora(array $linha, int $hora, string $coluna, int $valor): void
    {
        $celula = &$this->horas[$linha['data']][(int) $linha['servico_id']][$hora][$coluna];
        $celula = ($celula ?? 0) + $valor;
    }

    /** @param array<string, int> $valores */
    private function somarPessoa(string $data, int $funcionario, array $valores): void
    {
        foreach ($valores as $coluna => $valor) {
            $this->pessoas[$data][$funcionario][$coluna] = ($this->pessoas[$data][$funcionario][$coluna] ?? 0) + $valor;
        }
    }

    private static function hora(string $quando, DateTimeZone $fuso): int
    {
        return (int) (new DateTimeImmutable($quando))->setTimezone($fuso)->format('G');
    }

    private static function mais(string $data, int $dias): string
    {
        return (new DateTimeImmutable($data))->modify("+{$dias} days")->format('Y-m-d');
    }
}
