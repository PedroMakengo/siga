<?php

declare(strict_types=1);

namespace App\Core;

use App\Shared\Exceptions\ErroValidacao;

final class Request
{
    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $corpo
     * @param array<string, string> $cabecalhos chaves em minúsculas
     */
    public function __construct(
        public readonly string $metodo,
        public readonly string $caminho,
        public readonly array $query = [],
        public readonly array $corpo = [],
        public readonly array $cabecalhos = [],
        public readonly string $ip = '0.0.0.0',
        public readonly bool $corpoInvalido = false,
    ) {
    }

    /** @param string $base caminho onde a aplicação está instalada (ex.: /agendamento-inteligente) */
    public static function capturar(string $base): self
    {
        $cabecalhos = [];
        foreach ($_SERVER as $chave => $valor) {
            if (str_starts_with($chave, 'HTTP_')) {
                $cabecalhos[strtolower(str_replace('_', '-', substr($chave, 5)))] = (string) $valor;
            }
        }
        $cabecalhos['content-type'] = (string) ($_SERVER['CONTENT_TYPE'] ?? '');

        $caminho = self::normalizarCaminho((string) ($_SERVER['REQUEST_URI'] ?? '/'), $base);
        $metodo = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        $corpo = $_POST;
        if (str_starts_with($cabecalhos['content-type'], 'application/json')) {
            $corpo = self::lerJson((string) file_get_contents('php://input'));
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        return new self($metodo, $caminho, $_GET, $corpo ?? [], $cabecalhos, $ip, $corpo === null);
    }

    public static function normalizarCaminho(string $uri, string $base): string
    {
        $caminho = rawurldecode(explode('?', $uri, 2)[0]);
        if ($base !== '' && ($caminho === $base || str_starts_with($caminho, $base . '/'))) {
            $caminho = substr($caminho, strlen($base));
        }

        return '/' . trim($caminho, '/');
    }

    /** @return array<string, mixed>|null null se não for um objecto JSON válido */
    public static function lerJson(string $texto): ?array
    {
        if (trim($texto) === '') {
            return [];
        }
        $dados = json_decode($texto, true);

        return is_array($dados) ? $dados : null;
    }

    public function cabecalho(string $nome): ?string
    {
        return $this->cabecalhos[strtolower($nome)] ?? null;
    }

    /** UUID que o browser gera uma vez por acção, para um pedido repetido não a fazer duas vezes. */
    public function chaveIdempotente(): string
    {
        $chave = strtolower($this->cabecalho('Idempotency-Key') ?? '');

        return preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/D', $chave) === 1 ? $chave : throw new ErroValidacao([], t('confirmar.sem_chave'));
    }

    public function input(string $chave, mixed $omissao = null): mixed
    {
        return $this->corpo[$chave] ?? $this->query[$chave] ?? $omissao;
    }

    public function alteraDados(): bool
    {
        return !in_array($this->metodo, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    public function api(): bool
    {
        return $this->caminho === '/api' || str_starts_with($this->caminho, '/api/');
    }

    /** O backoffice tem sessão e cookie próprios (SDD 08). */
    public function backoffice(): bool
    {
        return preg_match('#^(/api/v1)?/admin(/|$)#', $this->caminho) === 1;
    }
}
