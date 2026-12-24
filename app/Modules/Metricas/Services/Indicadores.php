<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Services;

/** Fórmulas dos indicadores K1 a K14 (SDD 10 §10.1), a partir de somas. Sem dados para dividir, o valor é null. */
final class Indicadores
{
    /** Quanto tempo depois da hora marcada uma chamada ainda é pontual (K9). */
    public const PONTUAL_SEG = 600;

    /** chave => [unidade, sentido bom (1 sobe, -1 desce, 0 nenhum), meta mínima, meta máxima] */
    public const LISTA = [
        'atendimentos' => ['numero', 0, null, null],
        'com_marcacao' => ['pct', 1, 70, null],
        'ocupacao' => ['pct', 0, 80, 95],
        'faltas' => ['pct', -1, null, 15],
        'cancelamento' => ['pct', -1, null, null],
        'espera' => ['min', -1, null, 20],
        'espera_p90' => ['min', -1, null, 40],
        'atendimento' => ['min', 0, null, null],
        'pontualidade' => ['pct', 1, 85, null],
        'resolucao' => ['pct', 1, 90, null],
        'produtividade' => ['por_hora', 1, null, null],
        'satisfacao' => ['nota', 1, 4, null],
        'respostas' => ['pct', 1, null, null],
        'antecedencia' => ['dias', 0, null, null],
        'procura' => ['numero', -1, null, null],
    ];

    /**
     * @param array<string, mixed> $s somas das colunas de `metricas_diarias`, com `espera_p90` em minutos e, se houver, `balcao_atendidos` e `balcao_seg`
     * @return array<string, float|null>
     */
    public static function calcular(array $s): array
    {
        $n = static fn (string $campo): float => (float) ($s[$campo] ?? 0);
        $razao = static fn (float $parte, float $todo, float $vezes = 1): ?float => $todo > 0 ? $parte * $vezes / $todo : null;

        return [
            'atendimentos' => $n('atendidos'),
            'com_marcacao' => $razao($n('atendidos_marcacao'), $n('atendidos'), 100),
            'ocupacao' => $razao($n('marcacoes') - $n('canceladas'), $n('vagas_oferecidas'), 100),
            'faltas' => $razao($n('faltas'), $n('marcacoes') - $n('canceladas') - $n('por_atender'), 100),
            'cancelamento' => $razao($n('canceladas'), $n('marcacoes'), 100),
            'espera' => $razao($n('espera_soma_seg'), $n('espera_n'), 1 / 60),
            'espera_p90' => isset($s['espera_p90']) ? (float) $s['espera_p90'] : null,
            'atendimento' => $razao($n('atendimento_soma_seg'), $n('atendimento_n'), 1 / 60),
            'pontualidade' => $razao($n('marcados_a_horas'), $n('marcados_chamados'), 100),
            'resolucao' => $razao($n('atendidos') - $n('incompletos'), $n('atendidos'), 100),
            'produtividade' => $razao($n('balcao_atendidos'), $n('balcao_seg'), 3600),
            'satisfacao' => $razao($n('avaliacoes_soma'), $n('avaliacoes_n')),
            'respostas' => $razao($n('avaliacoes_n'), $n('marcacoes_atendidas'), 100),
            'antecedencia' => $razao($n('antecedencia_soma_dias'), $n('marcacoes')),
            'procura' => $n('sem_vagas') + $n('sem_quota'),
        ];
    }

    /**
     * Percentil pelo método da posição mais próxima.
     *
     * @param array<int, int> $contagens valor => quantas vezes aparece
     */
    public static function percentil(array $contagens, int $percentil): ?int
    {
        ksort($contagens);
        $posicao = (int) ceil(array_sum($contagens) * $percentil / 100);
        foreach ($contagens as $valor => $vezes) {
            $posicao -= $vezes;
            if ($posicao <= 0) {
                return $valor;
            }
        }

        return null;
    }

    /** @return bool|null null quando não há meta ou valor. Compara o que é mostrado, já arredondado. */
    public static function cumpre(string $chave, ?float $valor): ?bool
    {
        [, , $minimo, $maximo] = self::LISTA[$chave];
        if ($valor === null || ($minimo === null && $maximo === null)) {
            return null;
        }
        $valor = round($valor, 1);

        return ($minimo === null || $valor >= $minimo) && ($maximo === null || $valor <= $maximo);
    }

    public static function texto(string $chave, ?float $valor): string
    {
        return $valor === null ? '–' : self::formatar(self::LISTA[$chave][0], $valor);
    }

    public static function formatar(string $unidade, float $valor): string
    {
        return t("unidade.{$unidade}", ['n' => number_format($valor, $unidade === 'numero' ? 0 : 1, ',', ' ')]);
    }
}
