<?php

declare(strict_types=1);

namespace App\Modules\Fila\Services;

/** Ordem de chamada (RN-20). Só cálculo, sem base de dados. */
final class OrdemFila
{
    /**
     * Marcados cuja hora já chegou, depois prioritários e depois quem veio sem marcação. A cada `$racio` marcados passa
     * um dos outros, para não esperarem para sempre. Os marcados que chegaram cedo só passam se não houver mais ninguém.
     *
     * @template T of array<string, mixed>
     * @param list<T> $espera com `id`, `tipo`, `prioritario` e `ordem_em`
     * @param int $seguidos marcados chamados desde a última vez que passou um dos outros
     * @param string $agora no formato de `ordem_em`
     * @return list<T>
     */
    public static function ordenar(array $espera, int $seguidos, int $racio, string $agora): array
    {
        usort($espera, static fn (array $a, array $b): int => [$a['ordem_em'], (int) $a['id']] <=> [$b['ordem_em'], (int) $b['id']]);
        $marcados = $prioritarios = $presenciais = $cedo = [];
        foreach ($espera as $senha) {
            $marcado = $senha['tipo'] === 'MARCACAO';
            if ($marcado && $senha['ordem_em'] <= $agora) {
                $marcados[] = $senha;
            } elseif ((int) $senha['prioritario'] === 1) {
                $prioritarios[] = $senha;
            } elseif (!$marcado) {
                $presenciais[] = $senha;
            } else {
                $cedo[] = $senha;
            }
        }

        $outros = [...$prioritarios, ...$presenciais];
        $ordem = [];
        while ($marcados !== [] || $outros !== []) {
            if ($marcados !== [] && ($outros === [] || $seguidos < $racio)) {
                $ordem[] = array_shift($marcados);
                $seguidos++;
            } else {
                $ordem[] = array_shift($outros);
                $seguidos = 0;
            }
        }

        return [...$ordem, ...$cedo];
    }

    /** @param list<array<string, mixed>> $chamadas as últimas, da mais recente para a mais antiga */
    public static function seguidos(array $chamadas): int
    {
        $n = 0;
        foreach ($chamadas as $senha) {
            if ($senha['tipo'] !== 'MARCACAO' || (int) $senha['prioritario'] === 1) {
                break;
            }
            $n++;
        }

        return $n;
    }
}
