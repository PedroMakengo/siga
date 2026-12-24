<?php

declare(strict_types=1);

namespace App\Core;

/** Textos em lang/<idioma>.php (RNF-08). Uma chave em falta aparece tal como está escrita. */
final class Tradutor
{
    /** @var array<string, string> */
    private array $doTipo = [];

    /** @param array<string, string> $textos @param string $pasta onde estão os textos de cada tipo de estabelecimento */
    public function __construct(private readonly array $textos, private readonly string $pasta = '')
    {
    }

    /** A página passa a falar como o tipo de estabelecimento que mostra: numa clínica, o balcão é o consultório. */
    public function usar(?string $tipo): void
    {
        $ficheiro = "{$this->pasta}/{$tipo}.php";
        $this->doTipo = $tipo !== null && preg_match('/^[a-z]+$/D', $tipo) === 1 && is_file($ficheiro) ? require $ficheiro : [];
    }

    /** @param array<string, string|int> $variaveis substituem `{nome}` no texto */
    public function texto(string $chave, array $variaveis = []): string
    {
        $trocas = [];
        foreach ($variaveis as $nome => $valor) {
            $trocas['{' . $nome . '}'] = (string) $valor;
        }

        return strtr($this->doTipo[$chave] ?? $this->textos[$chave] ?? $chave, $trocas);
    }
}
