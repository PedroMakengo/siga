<?php

declare(strict_types=1);

namespace App\Core;

final class Response
{
    /** @param array<string, string> $cabecalhos */
    public function __construct(
        public readonly string $corpo = '',
        public readonly int $estado = 200,
        public readonly array $cabecalhos = [],
    ) {
    }

    public static function html(string $html, int $estado = 200): self
    {
        return new self($html, $estado, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    /** @param array<string, mixed> $conteudo */
    public static function json(array $conteudo, int $estado = 200): self
    {
        return new self(
            json_encode($conteudo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $estado,
            ['Content-Type' => 'application/json; charset=utf-8', 'Cache-Control' => 'no-store'],
        );
    }

    /**
     * Resposta de sucesso no formato da API (SDD 06 §6.1).
     *
     * @param array<string, mixed>|null $meta
     */
    public static function sucesso(mixed $dados, int $estado = 200, ?array $meta = null): self
    {
        return self::json(['ok' => true, 'data' => $dados] + ($meta === null ? [] : ['meta' => $meta]), $estado);
    }

    /** Para ecrãs que perguntam de poucos em poucos segundos: 304, sem corpo, se nada mudou. */
    public static function seMudou(Request $pedido, mixed $dados): self
    {
        $resposta = self::sucesso($dados);
        $marca = substr(hash('sha256', $resposta->corpo), 0, 24);

        // O Apache pode juntar "-gzip" à etiqueta, por isso basta que contenha a marca.
        return (str_contains($pedido->cabecalho('If-None-Match') ?? '', $marca)
            ? new self('', 304, ['Cache-Control' => 'no-store'])
            : $resposta)->comCabecalhos(['ETag' => "\"{$marca}\""]);
    }

    /**
     * Resposta de erro no formato da API (SDD 06 §6.1).
     *
     * @param array<string, mixed>|null $detalhes
     * @param array<string, list<string>>|null $campos
     */
    public static function erro(string $codigo, string $mensagem, int $estado, ?array $detalhes = null, ?array $campos = null): self
    {
        return self::json(['ok' => false, 'erro' => [
            'codigo' => $codigo,
            'mensagem' => $mensagem,
            'detalhes' => $detalhes,
            'campos' => $campos,
        ]], $estado);
    }

    public static function redireccionar(string $url, int $estado = 302): self
    {
        return new self('', $estado, ['Location' => $url]);
    }

    /** @param array<string, string> $cabecalhos */
    public function comCabecalhos(array $cabecalhos): self
    {
        return new self($this->corpo, $this->estado, $cabecalhos + $this->cabecalhos);
    }

    public function enviar(): void
    {
        http_response_code($this->estado);
        foreach ($this->cabecalhos as $nome => $valor) {
            header("{$nome}: {$valor}");
        }
        echo $this->corpo;
    }
}
