<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Services;

use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Metricas\Repositories\MetricasRepository;
use App\Shared\Exceptions\ErroValidacao;
use DateTimeImmutable;
use DateTimeZone;

/** Indicadores de um período (RF-64, SDD 10). */
final class MetricasService
{
    /** Uma primeira vaga mais distante do que isto é sinal de falta de capacidade. */
    public const ALERTA_VAGA_DIAS = 10;
    public const META_VAGA_DIAS = 5;
    public const AGRUPAR = ['dia', 'semana', 'mes'];

    public function __construct(private readonly MetricasRepository $metricas, private readonly DisponibilidadeService $disponibilidade)
    {
    }

    /** @return array<string, array{valor: ?float, anterior: ?float, cumpre: ?bool}> */
    public function resumo(Filtro $filtro): array
    {
        $actual = Indicadores::calcular($this->metricas->somas($filtro)['tudo'] ?? []);
        $anterior = Indicadores::calcular($this->metricas->somas($filtro->anterior())['tudo'] ?? []);
        $resumo = [];
        foreach ($actual as $chave => $valor) {
            $resumo[$chave] = ['valor' => $valor, 'anterior' => $anterior[$chave], 'cumpre' => Indicadores::cumpre($chave, $valor)];
        }

        return $resumo;
    }

    /**
     * Todos os indicadores por dia, semana ou mês, com os períodos sem movimento a null.
     *
     * @return array<string, array<string, mixed>> primeiro dia => somas e `kpi`
     */
    public function series(Filtro $filtro, string $agrupar): array
    {
        if (!in_array($agrupar, self::AGRUPAR, true)) {
            throw new ErroValidacao(['agrupar' => [t('validacao.em')]]);
        }
        $somas = $this->metricas->somas($filtro, $agrupar);
        $series = [];
        $dia = new DateTimeImmutable($filtro->de);
        $dia = match ($agrupar) {
            'dia' => $dia, 'semana' => $dia->modify('-' . ((int) $dia->format('N') - 1) . ' days'), 'mes' => $dia->modify('first day of this month'),
        };
        for ($fim = new DateTimeImmutable($filtro->ate); $dia <= $fim; $dia = $dia->modify(['dia' => '+1 day', 'semana' => '+7 days', 'mes' => '+1 month'][$agrupar])) {
            $linha = $somas[$dia->format('Y-m-d')] ?? [];
            $series[$dia->format('Y-m-d')] = $linha + ['kpi' => Indicadores::calcular($linha)];
        }

        return $series;
    }

    /** @return array<int, array<int, int>> dia da semana (0 = segunda) => hora => pessoas */
    public function porHora(Filtro $filtro): array
    {
        $mapa = [];
        foreach ($this->metricas->porHora($filtro) as $c) {
            $mapa[(int) $c['dia']][(int) $c['hora']] = (int) $c['n'];
        }

        return $mapa;
    }

    /** @return list<array{id: int, nome: string, kpi: array<string, float|null>}> do que teve mais atendimentos para o que teve menos */
    public function ranking(Filtro $filtro, string $por): array
    {
        $nomes = match ($por) {
            'posto' => array_column($this->metricas->postos($filtro), 'nome', 'id'),
            'servico' => $this->metricas->servicos(),
            default => throw new ErroValidacao(['por' => [t('validacao.em')]]),
        };
        $lista = [];
        foreach ($this->metricas->somas($filtro, $por) as $id => $somas) {
            $lista[] = ['id' => (int) $id, 'nome' => $nomes[$id] ?? "#{$id}", 'marcacoes' => (int) ($somas['marcacoes'] ?? 0), 'walkins' => (int) ($somas['walkins'] ?? 0), 'kpi' => Indicadores::calcular($somas)];
        }
        usort($lista, static fn (array $a, array $b): int => [$b['kpi']['atendimentos'], $a['nome']] <=> [$a['kpi']['atendimentos'], $b['nome']]);

        return $lista;
    }

    /** @return list<array<string, mixed>> */
    public function funcionarios(Filtro $filtro): array
    {
        return array_map(static fn (array $f): array => [
            'id' => (int) $f['id'], 'nome' => $f['nome'], 'postos' => $f['postos'], 'dias' => (int) $f['dias'], 'atendidos' => (int) $f['atendidos'],
            'atendimento' => (int) $f['atendimento_n'] > 0 ? $f['atendimento_soma_seg'] / $f['atendimento_n'] / 60 : null,
            'horas' => $f['aberto_seg'] / 3600, 'pausa_horas' => $f['pausa_seg'] / 3600,
            'produtividade' => (int) $f['aberto_seg'] > 0 ? $f['atendidos'] * 3600 / $f['aberto_seg'] : null,
        ], $this->metricas->funcionarios($filtro));
    }

    /** RF-77. As percentagens são null quando não há nada para dividir. @return list<array<string, mixed>> */
    public function medicos(Filtro $filtro): array
    {
        $minutos = static fn (array $m, string $campo): ?float => isset($m[$campo]) ? $m[$campo] / 60 : null;

        return array_map(static function (array $m) use ($minutos): array {
            [$atendidos, $faltas, $lugares] = [(int) ($m['atendidos'] ?? 0), (int) ($m['faltas'] ?? 0), (int) ($m['lugares'] ?? 0)];

            return ['id' => (int) $m['id'], 'nome' => $m['nome'], 'especialidade' => $m['especialidade'], 'marcacoes' => (int) ($m['marcacoes'] ?? 0), 'atendidos' => $atendidos,
                'faltas' => $atendidos + $faltas === 0 ? null : 100 * $faltas / ($atendidos + $faltas), 'ocupacao' => $lugares === 0 ? null : 100 * (int) $m['ocupadas'] / $lugares,
                'espera' => $minutos($m, 'espera'), 'atendimento' => $minutos($m, 'atendimento'), 'nota' => isset($m['nota']) ? (float) $m['nota'] : null];
        }, $this->metricas->medicos($filtro));
    }

    /** Fora das clínicas, nada disto aparece. */
    public function temMedicos(): bool
    {
        return $this->metricas->temMedicos();
    }

    /**
     * Comparação dos postos, com a primeira vaga livre de hoje (K15).
     *
     * @return list<array<string, mixed>>
     */
    public function rede(Filtro $filtro): array
    {
        $postos = $this->metricas->postos($filtro);
        $somas = $this->metricas->somas($filtro, 'posto');
        $vagas = $this->primeiraVaga($postos, $filtro->servico);
        $lista = [];
        foreach ($postos as $id => $posto) {
            if ((int) $posto['activo'] === 1 || isset($somas[$id])) {
                $lista[] = $posto + ['kpi' => Indicadores::calcular($somas[$id] ?? [])] + ($vagas[$id] ?? ['vaga' => null, 'vaga_dias' => null, 'alerta' => false]);
            }
        }

        return $lista;
    }

    /**
     * @param array<int, array<string, mixed>> $postos
     * @return array<int, array{vaga: ?string, vaga_dias: ?int, alerta: bool}> só dos postos activos
     */
    private function primeiraVaga(array $postos, ?int $servico): array
    {
        $activos = array_values(array_filter($postos, static fn (array $p): bool => (int) $p['activo'] === 1));
        $vagas = [];
        foreach ($this->disponibilidade->proximaVaga($activos, $servico) as $id => $data) {
            $hoje = new DateTimeImmutable((new DateTimeImmutable('now', new DateTimeZone($postos[$id]['fuso_horario'])))->format('Y-m-d'));
            $dias = $data === null ? null : (int) $hoje->diff(new DateTimeImmutable($data))->days;
            $vagas[$id] = ['vaga' => $data, 'vaga_dias' => $dias, 'alerta' => $dias === null || $dias > self::ALERTA_VAGA_DIAS];
        }

        return $vagas;
    }

    /** @return array<int, string> para o filtro */
    public function servicos(): array
    {
        return $this->metricas->servicos();
    }

    /** @return array<int, int> */
    public function duracoes(): array
    {
        return $this->metricas->duracoes();
    }
}
