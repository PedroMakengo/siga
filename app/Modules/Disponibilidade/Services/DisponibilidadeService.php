<?php

declare(strict_types=1);

namespace App\Modules\Disponibilidade\Services;

use App\Modules\Admin\Services\ParametroService;
use App\Modules\Disponibilidade\Repositories\VagaRepository;
use App\Modules\Marcacao\Services\ExpirarReservas;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\SemanaIso;
use DateTimeImmutable;
use DateTimeZone;

/** Dias e horas que um utente pode marcar (RF-09, RN-01, RN-05, RN-09). */
final class DisponibilidadeService
{
    public function __construct(
        private readonly VagaRepository $vagas,
        private readonly ParametroService $parametros,
        private readonly ExpirarReservas $reservas,
    ) {
    }

    /**
     * Estado de cada dia do mês: `disponivel`, `esgotado`, `fechado`, `fora_janela` ou `limite_semanal`.
     *
     * @param string $mes AAAA-MM
     * @param int $excepto marcação que se está a reagendar: não conta para o limite
     * @param int|null $medico só os dias deste médico
     * @return array{primeiro: string, ultimo: string, dias: list<array<string, mixed>>}
     */
    public function dias(int $utente, int $posto, int $servico, string $mes, int $excepto = 0, ?int $medico = null): array
    {
        $contexto = $this->contexto($posto, $servico);
        $this->reservas->expirar($posto, $servico);
        [$minimo, $ultimo] = $this->janela($contexto);
        $de = new DateTimeImmutable("{$mes}-01");
        $ate = $de->modify('last day of this month');
        $totais = $this->vagas->dias($posto, $servico, $de->format('Y-m-d'), $ate->format('Y-m-d'), $minimo, $medico);
        $feriados = $this->vagas->feriados($contexto['provincia'], $de->format('Y-m-d'), $ate->format('Y-m-d'));
        $conflitos = $this->conflitos($utente, $contexto, $de, $ate, $excepto);

        $dias = [];
        for ($dia = $de; $dia <= $ate; $dia = $dia->modify('+1 day')) {
            $data = $dia->format('Y-m-d');
            $total = $totais[$data] ?? null;
            $dias[] = ['data' => $data] + match (true) {
                $data < substr($minimo, 0, 10) || $data > $ultimo => ['estado' => 'fora_janela'],
                $total === null => ['estado' => 'fechado', 'motivo' => $feriados[$data] ?? null],
                $total['dentro'] === 0 => ['estado' => 'fora_janela'],
                isset($conflitos[$data]) => ['estado' => 'limite_semanal', 'conflito' => $conflitos[$data]],
                $total['livres'] === 0 => ['estado' => 'esgotado'],
                default => ['estado' => 'disponivel', 'livres' => $total['livres']],
            };
        }

        return ['primeiro' => substr($minimo, 0, 10), 'ultimo' => $ultimo, 'dias' => $dias];
    }

    /** @return list<array{vaga_id: int, hora: string, fim: string, livres: int, medico?: string}> os períodos cheios vêm com `livres` a 0 */
    public function horas(int $posto, int $servico, string $data, ?int $medico = null): array
    {
        [$minimo, $ultimo] = $this->janela($this->contexto($posto, $servico));
        $this->reservas->expirar($posto, $servico);

        return $data > $ultimo ? [] : $this->vagas->horas($posto, $servico, $data, $minimo, $medico);
    }

    /** Médicos que o paciente pode escolher; vazio se o serviço não tiver médico. @return list<array{id: int, nome: string, especialidade: ?string, fotografia: ?string}> */
    public function medicos(int $posto, int $servico): array
    {
        return $this->vagas->medicosDoServico($posto, $servico);
    }

    /** RN-24. @return list<int> vagas livres à mesma hora, da do primeiro médico disponível para a do último */
    public function mesmaHora(int $vaga): array
    {
        return $this->vagas->mesmaHora($vaga);
    }

    /**
     * Primeiro dia com lugares em cada posto, para os cartões do assistente.
     *
     * @param list<array<string, mixed>> $postos com `id`
     * @return array<int, ?string> id => data
     */
    public function proximaVaga(array $postos, ?int $servico): array
    {
        $datas = [];
        foreach ($postos as $posto) {
            $id = (int) $posto['id'];
            [$minimo, $ultimo] = $this->janela(['posto_id' => $id, 'fuso_horario' => $posto['fuso_horario']]);
            $datas[$id] = $this->vagas->primeiraData($id, $servico, $minimo, $ultimo);
        }

        return $datas;
    }

    /**
     * @param array<string, mixed> $contexto
     * @param int $medico à mesma hora, a vaga dele vem primeiro
     * @return list<array{id: int, data: string, hora: string, profissional_id: int}> vagas livres dentro da janela, da mais próxima para a mais distante
     */
    public function vagasProximas(array $contexto, string $quando, int $medico = 0): array
    {
        return $this->vagas->proximas((int) $contexto['posto_id'], (int) $contexto['servico_id'], $quando, ...[...$this->janela($contexto), $medico]);
    }

    /** @param array<string, mixed> $contexto */
    public function dentroDaJanela(array $contexto, string $data, string $hora): bool
    {
        [$minimo, $ultimo] = $this->janela($contexto);

        return "{$data} {$hora}:00" >= $minimo && $data <= $ultimo;
    }

    /**
     * Marcação que impede o utente de marcar nesse dia (RN-01 e RN-09).
     *
     * @param array<string, mixed> $contexto
     * @return array<string, mixed>|null
     */
    public function conflito(int $utente, array $contexto, string $data, int $excepto = 0): ?array
    {
        $dia = new DateTimeImmutable($data);

        return $this->conflitos($utente, $contexto, $dia, $dia, $excepto)[$data] ?? null;
    }

    /** @return array<string, mixed> o serviço naquele posto, se o público o puder marcar */
    public function contexto(int $posto, int $servico): array
    {
        return $this->vagas->contexto($posto, $servico) ?? throw new NaoEncontrado();
    }

    /**
     * Janela de marcação (RN-05), à hora do posto.
     *
     * @param array<string, mixed> $contexto
     * @return array{string, string} primeira data e hora, e último dia
     */
    private function janela(array $contexto): array
    {
        $posto = (int) $contexto['posto_id'];
        $agora = new DateTimeImmutable('now', new DateTimeZone($contexto['fuso_horario']));

        return [
            $agora->modify('+' . $this->parametros->inteiro('antecedencia_min_horas', $posto) . ' hours')->format('Y-m-d H:i:s'),
            $agora->modify('+' . $this->parametros->inteiro('antecedencia_max_dias', $posto) . ' days')->format('Y-m-d'),
        ];
    }

    /**
     * Dias que o utente não pode marcar por já ter marcações deste serviço.
     *
     * @param array<string, mixed> $contexto
     * @return array<string, array<string, mixed>> data => marcação em conflito
     */
    private function conflitos(int $utente, array $contexto, DateTimeImmutable $de, DateTimeImmutable $ate, int $excepto): array
    {
        $limite = (int) $contexto['limite_semanal'];
        $intervalo = (int) $contexto['intervalo_min_dias'];
        if ($limite === 0 && $intervalo === 0) {
            return [];
        }

        // A semana do primeiro e do último dia pode começar ou acabar noutro mês.
        $folga = max(6, $intervalo);
        $marcacoes = $this->vagas->marcacoesDoUtente(
            $utente,
            (int) $contexto['servico_id'],
            $de->modify("-{$folga} days")->format('Y-m-d'),
            $ate->modify("+{$folga} days")->format('Y-m-d'),
            $excepto,
        );
        $porSemana = [];
        foreach ($marcacoes as $marcacao) {
            $porSemana[SemanaIso::chave(new DateTimeImmutable($marcacao['data']))][] = $marcacao;
        }

        $conflitos = [];
        for ($dia = $de; $dia <= $ate; $dia = $dia->modify('+1 day')) {
            $semana = $porSemana[SemanaIso::chave($dia)] ?? [];
            if ($limite > 0 && count($semana) >= $limite) {
                $conflitos[$dia->format('Y-m-d')] = $semana[0];
                continue;
            }
            foreach ($marcacoes as $marcacao) {
                if ($dia->diff(new DateTimeImmutable($marcacao['data']))->days < $intervalo) {
                    $conflitos[$dia->format('Y-m-d')] = $marcacao;
                    break;
                }
            }
        }

        return $conflitos;
    }
}
