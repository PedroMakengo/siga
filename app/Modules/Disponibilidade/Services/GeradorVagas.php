<?php

declare(strict_types=1);

namespace App\Modules\Disponibilidade\Services;

use App\Core\Database;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Disponibilidade\Repositories\VagaRepository;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Horario;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Gera as vagas (RF-56) a partir do horário, dos balcões, da duração, dos feriados e dos bloqueios.
 *
 * Calcula as vagas que deviam existir e acerta a tabela com elas. Pode por isso correr sempre que a
 * configuração muda, e quantas vezes for preciso. As marcações existentes nunca se perdem: se a sua hora
 * deixar de existir, a vaga fica bloqueada para novas marcações e conta em `conflitos`.
 *
 * Num serviço com médico (RF-73), cada médico tem as suas vagas, uma por hora, dentro do seu horário e do horário do posto.
 *
 * @phpstan-type Resultado array{criadas: int, dias: int, alteradas: int, retiradas: int, conflitos: int}
 */
final class GeradorVagas
{
    private const NADA = ['criadas' => 0, 'dias' => 0, 'alteradas' => 0, 'retiradas' => 0, 'conflitos' => 0];

    private int $conflitos = 0;

    /** @var array<int, int> */
    private array $semLugar = [];

    public function __construct(
        private readonly Database $db,
        private readonly VagaRepository $vagas,
        private readonly PostoRepository $postos,
        private readonly ParametroService $parametros,
    ) {
    }

    /**
     * Acerta um posto de hoje até ao fim da janela de marcação, ou até à última vaga gerada à mão.
     *
     * @return Resultado
     */
    public function actualizarPosto(int $posto, ?int $servico = null): array
    {
        $hoje = $this->hoje($posto);
        $fim = $hoje->modify('+' . $this->parametros->inteiro('antecedencia_max_dias', $posto) . ' days')->format('Y-m-d');

        return $this->gerar($posto, $hoje->format('Y-m-d'), max($fim, (string) $this->vagas->ultimaData($posto)), $servico);
    }

    /** @return Resultado todos os postos, ou só os que têm ou tiveram o serviço */
    public function actualizarTodos(?int $servico = null): array
    {
        return $this->somar($servico === null
            ? $this->db->linhas('SELECT id FROM postos WHERE activo = 1 ORDER BY id')
            : $this->db->linhas('SELECT posto_id AS id FROM posto_servicos WHERE servico_id = ? ORDER BY posto_id', [$servico]),
            fn (int $posto): array => $this->actualizarPosto($posto, $servico));
    }

    /** @return Resultado depois de mudar um feriado */
    public function actualizarDia(string $data, ?string $provincia): array
    {
        return $this->somar(
            $this->db->linhas('SELECT id FROM postos WHERE activo = 1 AND (? IS NULL OR provincia = ?) ORDER BY id', [$provincia, $provincia]),
            fn (int $posto): array => $this->actualizarDias($posto, $data, $data),
        );
    }

    /** @return Resultado só os dias que já estão abertos: os outros são gerados quando chegar a sua vez */
    public function actualizarDias(int $posto, string $de, string $ate, bool $simular = false): array
    {
        $hoje = $this->hoje($posto);
        $de = max($de, $hoje->format('Y-m-d'));
        $fim = $hoje->modify('+' . $this->parametros->inteiro('antecedencia_max_dias', $posto) . ' days')->format('Y-m-d');
        $ate = min($ate, max($fim, (string) $this->vagas->ultimaData($posto)));

        $this->semLugar = [];

        return $de > $ate ? self::NADA : $this->gerar($posto, $de, $ate, null, $simular);
    }

    /**
     * @param string $de AAAA-MM-DD
     * @param bool $simular só conta, sem gravar
     * @return Resultado `criadas` são lugares; `alteradas` e `retiradas`, horas; `conflitos`, marcações sem lugar
     */
    public function gerar(int $posto, string $de, string $ate, ?int $servico = null, bool $simular = false): array
    {
        return $this->db->transaccao(function () use ($posto, $de, $ate, $servico, $simular): array {
            $dados = $this->vagas->trancarPosto($posto) ?? throw new NaoEncontrado();
            $existentes = $this->vagas->existentes($posto, $de, $ate, $servico);
            $resultado = self::NADA;
            $semLugar = [];
            $gravar = [];
            $diasNovos = [];

            if ((int) $dados['activo'] === 1) {
                $horario = $this->postos->horario($posto);
                $balcoes = $this->vagas->balcoesPorServico($posto);
                $feriados = $this->vagas->feriados($dados['provincia'], $de, $ate);
                $bloqueios = $this->vagas->bloqueios($posto, $de, $ate);
                $servicos = $this->vagas->servicos($posto, $servico);
                $medicos = $this->vagas->medicos($posto);

                for ($dia = new DateTimeImmutable($de); ($data = $dia->format('Y-m-d')) <= $ate; $dia = $dia->modify('+1 day')) {
                    $intervalos = isset($feriados[$data]) ? [] : $horario[(int) $dia->format('N')];
                    if ($intervalos === []) {
                        continue;
                    }
                    foreach ($servicos as $s) {
                        $id = (int) $s['id'];
                        foreach (self::quemAtende($s, $medicos, $intervalos, $data, $balcoes[$id] ?? [], $bloqueios) as $medico => [$dele, $maximo, $livres]) {
                            $doDia = $existentes[$id][$medico][$data] ?? [];
                            $horas = GrelhaVagas::calcular(
                                $dele,
                                (int) $s['duracao_min'],
                                (int) $s['permite_walkin'] === 1 ? (int) $s['quota_walkin_pct'] : 0,
                                $maximo,
                                static fn (string $inicio, string $fim): int => $livres($inicio, $fim) - self::ocupadasPorOutraHora($doDia, $inicio, $fim),
                            );
                            foreach ($horas as $inicio => $hora) {
                                $vaga = $doDia[$inicio] ?? null;
                                $ocupadas = (int) ($vaga['ocupadas'] ?? 0);
                                if ($vaga !== null && $ocupadas > $hora['balcoes']) {
                                    $semLugar[(int) $vaga['id']] = $ocupadas - $hora['balcoes'];
                                }
                                if ($hora['capacidade'] === 0) {
                                    continue; // fica na lista das que vão ser retiradas
                                }
                                unset($existentes[$id][$medico][$data][$inicio]);
                                $capacidade = max($hora['capacidade'], $ocupadas);
                                if ($vaga === null) {
                                    $resultado['criadas'] += $capacidade;
                                    $diasNovos[$data] = true;
                                } elseif ((int) $vaga['capacidade'] !== $capacidade || (int) $vaga['capacidade_prevista'] !== $hora['capacidade'] || (int) $vaga['bloqueada'] === 1
                                    || ($ocupadas === 0 && $vaga['fim'] !== $hora['fim'])) {
                                    $resultado['alteradas']++;
                                } else {
                                    continue;
                                }
                                $gravar[] = [$id, $data, $inicio, $hora['fim'], $hora['capacidade'], $medico];
                            }
                            // Estas horas existem na grelha, mas sem lugares online: o conflito já foi contado.
                            foreach ($horas as $inicio => $hora) {
                                if (isset($existentes[$id][$medico][$data][$inicio])) {
                                    $existentes[$id][$medico][$data][$inicio]['contada'] = true;
                                }
                            }
                        }
                    }
                }
            }

            $retirar = [];
            foreach (array_merge(...array_values($existentes)) as $porData) {
                foreach ($porData as $porHora) {
                    foreach ($porHora as $vaga) {
                        if (!isset($vaga['contada']) && (int) $vaga['ocupadas'] > 0) {
                            $semLugar[(int) $vaga['id']] = (int) $vaga['ocupadas'];
                        }
                        $retirar[] = (int) $vaga['id'];
                        $resultado['retiradas'] += (int) $vaga['bloqueada'] === 1 ? 0 : 1;
                    }
                }
            }
            $resultado['conflitos'] = array_sum($semLugar);
            $this->semLugar = $semLugar;
            if (!$simular) {
                $this->vagas->gravar($posto, $gravar);
                $this->vagas->retirar($retirar);
                $this->conflitos += $resultado['conflitos'];
            }

            return ['dias' => count($diasNovos)] + $resultado;
        });
    }

    /** @return array<int, int> serviço => senhas sem marcação para esse dia (RN-21): a parte da capacidade que não é marcada online */
    public function quotaPresencial(int $posto, string $data): array
    {
        $dados = $this->db->linha('SELECT provincia FROM postos WHERE id = ? AND activo = 1', [$posto]);
        if ($dados === null || $this->vagas->feriados($dados['provincia'], $data, $data) !== []) {
            return [];
        }
        $intervalos = $this->postos->horario($posto)[(int) (new DateTimeImmutable($data))->format('N')];
        $balcoes = $this->vagas->balcoesPorServico($posto);
        $bloqueios = $this->vagas->bloqueios($posto, $data, $data);
        $medicos = $this->vagas->medicos($posto);
        $quotas = [];
        foreach ($this->vagas->servicos($posto, null) as $s) {
            $id = (int) $s['id'];
            $total = 0;
            foreach (self::quemAtende($s, $medicos, $intervalos, $data, $balcoes[$id] ?? [], $bloqueios) as [$dele, , $livres]) {
                $total += array_sum(array_column(GrelhaVagas::calcular($dele, (int) $s['duracao_min'], 0, null, $livres), 'balcoes'));
            }
            $total = min($total, (int) ($s['capacidade_max_dia'] ?? $total));
            $quotas[$id] = (int) $s['permite_walkin'] === 1 ? $total - (int) ceil($total * (100 - (int) $s['quota_walkin_pct']) / 100) : 0;
        }

        return $quotas;
    }

    /** @return array<int, int> vaga => marcações a mais, segundo a última geração */
    public function semLugar(): array
    {
        return $this->semLugar;
    }

    /** @return array{aviso: string}|null para a resposta da API, se a última mudança deixou marcações sem lugar */
    public function aviso(): ?array
    {
        return $this->conflitos === 0 ? null : ['aviso' => t('vagas.conflitos', ['conflitos' => $this->conflitos])];
    }

    public function hoje(int $posto): DateTimeImmutable
    {
        $fuso = (string) ($this->db->valor('SELECT fuso_horario FROM postos WHERE id = ?', [$posto]) ?: 'Africa/Luanda');

        return new DateTimeImmutable('today', new DateTimeZone($fuso));
    }

    /**
     * Quem atende um serviço nesse dia: os balcões todos juntos (0) ou cada médico por si. O tecto diário é repartido pelos médicos.
     *
     * @param array<string, mixed> $s
     * @param array<int, array{servicos: list<int>, horario: array<int, list<array{string, string}>>}> $medicos
     * @param list<array{string, string}> $intervalos em que o posto está aberto
     * @param list<int> $balcoes
     * @param list<array<string, mixed>> $bloqueios
     * @return array<int, array{list<array{string, string}>, ?int, callable(string, string): int}> médico => [intervalos, tecto, lugares entre duas horas]
     */
    private static function quemAtende(array $s, array $medicos, array $intervalos, string $data, array $balcoes, array $bloqueios): array
    {
        $servico = (int) $s['id'];
        $maximo = $s['capacidade_max_dia'] === null ? null : (int) $s['capacidade_max_dia'];
        $lugares = static fn (int $medico): callable => static fn (string $inicio, string $fim): int
            => self::balcoesLivres($balcoes, $servico, $medico, "{$data} {$inicio}", "{$data} {$fim}", $bloqueios);
        if ((int) $s['com_profissional'] === 0) {
            return [0 => [$intervalos, $maximo, $lugares(0)]];
        }

        $dia = (int) (new DateTimeImmutable($data))->format('N');
        $presentes = [];
        foreach ($medicos as $id => $medico) {
            if (in_array($servico, $medico['servicos'], true) && ($dele = Horario::cruzar($intervalos, $medico['horario'][$dia])) !== []) {
                $presentes[$id] = $dele;
            }
        }
        $quem = [];
        $n = count($presentes);
        foreach ($presentes as $id => $dele) {
            $parte = $maximo === null ? null : intdiv($maximo, $n) + (int) (count($quem) < $maximo % $n);
            $quem[$id] = [$dele, $parte, static fn (string $inicio, string $fim): int => min(1, $lugares($id)($inicio, $fim))];
        }

        return $quem;
    }

    /**
     * @param list<int> $balcoes
     * @param int $medico 0 = sem médico: as ausências dos médicos não contam
     * @param list<array<string, mixed>> $bloqueios
     */
    private static function balcoesLivres(array $balcoes, int $servico, int $medico, string $inicio, string $fim, array $bloqueios): int
    {
        foreach ($bloqueios as $b) {
            if ($b['inicio'] >= $fim || $b['fim'] <= $inicio || ($b['servico_id'] !== null && (int) $b['servico_id'] !== $servico)) {
                continue;
            }
            if ($b['profissional_id'] !== null) {
                if ((int) $b['profissional_id'] === $medico) {
                    return 0;
                }
                continue;
            }
            if ($b['balcao_id'] === null) {
                return 0;
            }
            $balcoes = array_diff($balcoes, [(int) $b['balcao_id']]);
        }

        return count($balcoes);
    }

    /**
     * Depois de mudar a duração, há marcações em horas que já não estão na grelha mas que ainda ocupam um balcão.
     *
     * @param array<string, array<string, mixed>> $doDia
     */
    private static function ocupadasPorOutraHora(array $doDia, string $inicio, string $fim): int
    {
        $ocupadas = 0;
        foreach ($doDia as $hora => $vaga) {
            if ((int) $vaga['ocupadas'] > 0 && $hora !== $inicio && $hora < $fim && $vaga['fim'] > $inicio) {
                $ocupadas += (int) $vaga['ocupadas'];
            }
        }

        return $ocupadas;
    }

    /**
     * @param list<array<string, mixed>> $postos
     * @param callable(int): Resultado $accao
     * @return Resultado
     */
    private function somar(array $postos, callable $accao): array
    {
        $soma = self::NADA;
        foreach ($postos as $posto) {
            foreach ($accao((int) $posto['id']) as $campo => $n) {
                $soma[$campo] = $campo === 'dias' ? max($soma['dias'], $n) : $soma[$campo] + $n;
            }
        }

        return $soma;
    }
}
