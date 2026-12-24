<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

/** Views em PHP. Tudo o que vem de dados é escapado com e(). */
final class View
{
    public function __construct(private readonly string $pasta)
    {
    }

    /**
     * @param array<string, mixed> $dados
     * @param string|null $layout nome em layouts/ ou null para não usar layout
     */
    public function pagina(string $view, array $dados = [], ?string $layout = 'utente'): string
    {
        $conteudo = $this->incluir($view, $dados);

        return $layout === null
            ? $conteudo
            : $this->incluir("layouts/{$layout}", ['conteudo' => $conteudo] + $dados);
    }

    /** @param array<string, mixed> $dados */
    public function componente(string $nome, array $dados = []): string
    {
        return $this->incluir("components/{$nome}", $dados);
    }

    /** @param array<string, mixed> $dados */
    private function incluir(string $view, array $dados): string
    {
        $ficheiro = "{$this->pasta}/{$view}.php";
        if (!is_file($ficheiro)) {
            throw new RuntimeException("View não encontrada: {$view}");
        }

        $nivel = ob_get_level();
        ob_start();
        try {
            (static function (string $__ficheiro, array $__dados): void {
                extract($__dados, EXTR_SKIP);
                require $__ficheiro;
            })($ficheiro, $dados);

            return (string) ob_get_clean();
        } catch (Throwable $erro) {
            while (ob_get_level() > $nivel) {
                ob_end_clean();
            }
            throw $erro;
        }
    }
}
