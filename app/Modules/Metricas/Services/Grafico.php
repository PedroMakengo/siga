<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Services;

/**
 * Gráficos em SVG, desenhados no servidor: servem o ecrã e o PDF, e funcionam sem JavaScript.
 * Cada cor vai também no atributo `fill` ou `stroke`, para o PDF; no ecrã, as classes `g-*` do CSS mandam, nos dois temas.
 * Cada zona tem em `data-dica` o texto que `graficos.js` mostra. Os valores estão sempre também numa tabela.
 */
final class Grafico
{
    private const CORES = ['#257de0', '#f47230', '#00b894', '#f2a600'];
    private const ESCALA = ['#cce3fd', '#9dc8f7', '#519ced', '#2370cd', '#0f4a96'];
    private const LARGURA = 560;
    private const ALTURA = 240;
    private const ESQUERDA = 44;
    private const BASE = 204;
    private const TOPO = 12;

    /**
     * @param list<string> $rotulos
     * @param array<string, list<int|float|null>> $series nome => valores, no máximo quatro
     */
    public static function colunas(array $rotulos, array $series, string $unidade = 'numero', bool $empilhadas = false): string
    {
        $totais = [];
        foreach (array_keys($rotulos) as $i) {
            $coluna = array_map(static fn (array $v): float => (float) ($v[$i] ?? 0), array_values($series));
            $totais[] = $empilhadas ? array_sum($coluna) : max($coluna ?: [0]);
        }
        [$svg, $maximo] = self::eixo($totais ?: [0], $unidade);
        $faixa = (self::LARGURA - self::ESQUERDA - 8) / max(1, count($rotulos));
        $n = $empilhadas ? 1 : max(1, count($series));
        $largura = min(24, max(1, ($faixa * 0.8 - 2 * ($n - 1)) / $n));
        foreach ($rotulos as $i => $rotulo) {
            $x = self::ESQUERDA + $faixa * $i;
            $inicio = $x + ($faixa - $largura * $n - 2 * ($n - 1)) / 2;
            $y = (float) self::BASE;
            $ultima = null;
            foreach (array_values($series) as $s => $valores) {
                $ultima = ($valores[$i] ?? 0) > 0 ? $s : $ultima;
            }
            foreach (array_values($series) as $s => $valores) {
                $altura = ($valores[$i] ?? 0) / $maximo * (self::BASE - self::TOPO);
                if ($altura <= 0) {
                    continue;
                }
                // Dois pontos de intervalo entre partes empilhadas.
                $folga = $empilhadas && $y < self::BASE && $altura > 3 ? 2 : 0;
                $fundo = $y - $folga;
                $svg .= self::barra($inicio + ($empilhadas ? 0 : $s * ($largura + 2)), $y - $altura, $largura, $fundo - $y + $altura, !$empilhadas || $s === $ultima, $s);
                $y = $empilhadas ? $y - $altura : self::BASE;
            }
            $svg .= self::zona($x, $faixa, $rotulo, $series, $i, $unidade);
        }

        return self::fechar($svg . self::rotulos($rotulos, $faixa, $faixa / 2));
    }

    /**
     * @param list<string> $rotulos
     * @param array<string, list<int|float|null>> $series um null interrompe a linha
     * @param int|null $meta desenha uma linha tracejada neste valor, com o texto $nomeMeta
     */
    public static function linhas(array $rotulos, array $series, string $unidade = 'min', ?int $meta = null, string $nomeMeta = ''): string
    {
        [$svg, $maximo] = self::eixo(array_map(floatval(...), [$meta ?? 0, ...array_merge(...array_values($series))]), $unidade);
        $faixa = (self::LARGURA - self::ESQUERDA - 8) / max(1, count($rotulos));
        if ($meta !== null) {
            $y = self::BASE - $meta / $maximo * (self::BASE - self::TOPO);
            $svg .= '<line class="g-meta" x1="' . self::ESQUERDA . '" y1="' . self::n($y) . '" x2="' . self::LARGURA . '" y2="' . self::n($y) . '" stroke="#555555" stroke-width="1.5" stroke-dasharray="5 4"/>'
                . self::texto(self::LARGURA, $y - 5, $nomeMeta, 'end');
        }
        foreach (array_values($series) as $s => $valores) {
            $caminho = '';
            $pontos = '';
            foreach ($valores as $i => $valor) {
                if ($valor === null) {
                    continue;
                }
                $x = self::n(self::ESQUERDA + $faixa * ($i + 0.5));
                $y = self::n(self::BASE - $valor / $maximo * (self::BASE - self::TOPO));
                $ligada = ($valores[$i - 1] ?? null) !== null;
                $caminho .= ($ligada ? 'L' : 'M') . "{$x} {$y} ";
                // Um ponto só onde a linha não chega para ver o valor: sozinho, ou no fim.
                if ((!$ligada || $i === count($valores) - 1) && ($valores[$i + 1] ?? null) === null) {
                    $pontos .= "<circle class=\"g-serie-{$s} g-ponto\" cx=\"{$x}\" cy=\"{$y}\" r=\"4\" fill=\"" . self::CORES[$s] . '"/>';
                }
            }
            $svg .= $caminho === '' ? '' : "<path class=\"g-linha-{$s}\" d=\"" . trim($caminho) . '" fill="none" stroke="' . self::CORES[$s] . '" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>' . $pontos;
        }
        foreach ($rotulos as $i => $rotulo) {
            $svg .= self::zona(self::ESQUERDA + $faixa * $i, $faixa, $rotulo, $series, $i, $unidade);
        }

        return self::fechar($svg . self::rotulos($rotulos, $faixa, $faixa / 2));
    }

    /**
     * @param list<string> $linhas
     * @param list<string> $colunas
     * @param list<list<int>> $valores por linha e coluna
     */
    public static function calor(array $linhas, array $colunas, array $valores): string
    {
        $maximo = max(1, ...array_merge([1], ...$valores));
        $esquerda = 64;
        $largura = (self::LARGURA - $esquerda) / max(1, count($colunas));
        $svg = '';
        foreach ($linhas as $l => $linha) {
            $y = $l * 30;
            $svg .= self::texto($esquerda - 8, $y + 19, $linha, 'end');
            foreach ($colunas as $c => $coluna) {
                $valor = $valores[$l][$c] ?? 0;
                $nivel = $valor === 0 ? null : min(4, (int) floor($valor / $maximo * 5));
                $svg .= '<rect class="' . ($nivel === null ? 'g-vazio' : "g-calor-{$nivel}") . '" x="' . self::n($esquerda + $c * $largura) . "\" y=\"{$y}\" width=\"" . self::n($largura - 2)
                    . '" height="28" rx="3" fill="' . ($nivel === null ? '#f2f2f2' : self::ESCALA[$nivel]) . '" data-dica="' . e("{$linha}, {$coluna}\n{$valor}") . '"/>';
            }
        }
        $altura = count($linhas) * 30 + 20;
        foreach ($colunas as $c => $coluna) {
            $svg .= self::texto($esquerda + ($c + 0.5) * $largura, $altura - 4, $coluna);
        }

        return self::fechar($svg, $altura);
    }

    /** Linhas horizontais em números redondos. @param list<float|int> $valores @return array{string, float} */
    private static function eixo(array $valores, string $unidade): array
    {
        $maior = max(1.0, (float) max($valores));
        $potencia = 10 ** floor(log10($maior / 4));
        $passo = 10 * $potencia;
        foreach ([1, 2, 2.5, 5] as $m) {
            if ($m * $potencia * 4 >= $maior) {
                $passo = $m * $potencia;
                break;
            }
        }
        $passo = $unidade === 'numero' ? max(1, ceil($passo)) : $passo;
        $maximo = $passo * ceil($maior / $passo);
        $svg = '';
        for ($v = 0; $v <= $maximo + 0.001; $v += $passo) {
            $y = self::n(self::BASE - $v / $maximo * (self::BASE - self::TOPO));
            $svg .= '<line class="g-grelha" x1="' . self::ESQUERDA . "\" y1=\"{$y}\" x2=\"" . self::LARGURA . "\" y2=\"{$y}\" stroke=\"#e2e2e2\" stroke-width=\"1\"/>"
                . self::texto(self::ESQUERDA - 8, (float) $y + 4, number_format($v, fmod($v, 1) > 0 ? 1 : 0, ',', ' '), 'end');
        }

        return [$svg, (float) $maximo];
    }

    private static function barra(float $x, float $y, float $largura, float $altura, bool $redonda, int $serie): string
    {
        $raio = $redonda ? min(4, $largura / 2, $altura) : 0;
        [$x1, $x2, $y1, $y2, $xr, $xl, $yr] = array_map(self::n(...), [$x, $x + $largura, $y, $y + $altura, $x + $largura - $raio, $x + $raio, $y + $raio]);
        $d = $redonda ? "M{$x1} {$y2}L{$x1} {$yr}Q{$x1} {$y1} {$xl} {$y1}L{$xr} {$y1}Q{$x2} {$y1} {$x2} {$yr}L{$x2} {$y2}Z" : "M{$x1} {$y2}L{$x1} {$y1}L{$x2} {$y1}L{$x2} {$y2}Z";

        return "<path class=\"g-serie-{$serie}\" d=\"{$d}\" fill=\"" . self::CORES[$serie] . '"/>';
    }

    /** @param array<string, list<int|float|null>> $series */
    private static function zona(float $x, float $largura, string $rotulo, array $series, int $i, string $unidade): string
    {
        $dica = $rotulo;
        foreach ($series as $nome => $valores) {
            $dica .= "\n{$nome}: " . (($valores[$i] ?? null) === null ? '–' : Indicadores::formatar($unidade, (float) $valores[$i]));
        }

        return '<rect class="g-zona" x="' . self::n($x) . '" y="' . self::TOPO . '" width="' . self::n($largura) . '" height="' . (self::BASE - self::TOPO) . '" fill="none" data-dica="' . e($dica) . '"/>';
    }

    /** Só os que cabem sem se tocarem. @param list<string> $rotulos */
    private static function rotulos(array $rotulos, float $faixa, float $meio): string
    {
        $maior = max([1, ...array_map(mb_strlen(...), $rotulos)]);
        $cada = max(1, (int) ceil(($maior * 7 + 10) / $faixa));
        $svg = '';
        foreach ($rotulos as $i => $rotulo) {
            $svg .= $i % $cada === 0 ? self::texto(self::ESQUERDA + $faixa * $i + $meio, self::BASE + 18, $rotulo) : '';
        }

        return $svg;
    }

    private static function texto(float $x, float $y, string $texto, string $ancora = 'middle'): string
    {
        return '<text class="g-texto" x="' . self::n($x) . '" y="' . self::n($y) . "\" text-anchor=\"{$ancora}\" font-size=\"12\" font-family=\"DejaVu Sans\" fill=\"#555555\">" . e($texto) . '</text>';
    }

    private static function fechar(string $conteudo, int $altura = self::ALTURA): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . self::LARGURA . " {$altura}\" aria-hidden=\"true\">{$conteudo}</svg>";
    }

    private static function n(float $valor): string
    {
        return rtrim(rtrim(number_format($valor, 2, '.', ''), '0'), '.') ?: '0';
    }
}
