<?php

declare(strict_types=1);

namespace Tests\Integration;

/** Browser mínimo: guarda cookies e envia o token CSRF. */
final class Cliente
{
    /** @var array<string, string> */
    public array $cookies = [];

    /** @var array<string, string> */
    public array $cabecalhos = [];

    /** @var list<string> enviados em todos os pedidos */
    public array $fixos = [];

    public string $corpo = '';

    public function __construct(private readonly string $url, private readonly bool $backoffice = false)
    {
    }

    /**
     * @param array<string, mixed>|null $dados
     * @return array{int, array<string, mixed>|null} estado e JSON
     */
    public function pedir(string $metodo, string $caminho, ?array $dados = null, ?string $csrf = null): array
    {
        $cabecalhos = ['Accept: application/json', 'User-Agent: Teste Chrome/1 Windows', ...$this->fixos];
        if ($this->cookies !== []) {
            $cabecalhos[] = 'Cookie: ' . http_build_query($this->cookies, '', '; ');
        }
        if ($dados !== null) {
            $cabecalhos[] = 'Content-Type: application/json';
        }
        if ($csrf !== null) {
            $cabecalhos[] = "X-CSRF-Token: {$csrf}";
        }
        $fluxo = fopen($this->url . $caminho, 'r', false, stream_context_create(['http' => [
            'method' => $metodo,
            'header' => implode("\r\n", $cabecalhos),
            'content' => $dados === null ? '' : json_encode($dados, JSON_THROW_ON_ERROR),
            'ignore_errors' => true,
            'follow_location' => 0,
            'timeout' => 10,
        ]]));
        $this->corpo = (string) stream_get_contents($fluxo);
        $linhas = stream_get_meta_data($fluxo)['wrapper_data'];
        $this->cabecalhos = [];
        foreach ($linhas as $linha) {
            if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $linha, $c) === 1) {
                $this->cookies[$c[1]] = urldecode($c[2]);
                if ($c[2] === '' || $c[2] === 'deleted') {
                    unset($this->cookies[$c[1]]);
                }
            } elseif (str_contains($linha, ': ')) {
                [$nome, $valor] = explode(': ', $linha, 2);
                $this->cabecalhos[strtolower($nome)] = $valor;
            }
        }

        return [(int) explode(' ', $linhas[0])[1], json_decode($this->corpo, true)];
    }

    /**
     * POST ou PUT na API, com o token CSRF da sessão.
     *
     * @param array<string, mixed> $dados
     * @return array{int, array<string, mixed>|null}
     */
    public function api(string $caminho, array $dados = [], string $metodo = 'POST'): array
    {
        [, $csrf] = $this->pedir('GET', '/api/v1/' . ($this->backoffice ? 'admin/' : '') . 'auth/csrf');

        return $this->pedir($metodo, "/api/v1/{$caminho}", $dados, $csrf['data']['token']);
    }
}
