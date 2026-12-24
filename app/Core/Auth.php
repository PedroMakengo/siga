<?php

declare(strict_types=1);

namespace App\Core;

use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Auth\Repositories\SessaoRepository;
use App\Modules\Auth\Repositories\UtenteRepository;

/**
 * Quem tem sessão iniciada neste pedido. O token fica na sessão PHP (e num cookie, com "lembrar-me");
 * a tabela `sessoes` é que decide se ainda é válido, por isso qualquer sessão pode ser terminada à distância.
 */
final class Auth
{
    public const COOKIE_LEMBRAR = 'siga_lembrar';

    private const CHAVE = '_auth';
    private const MINUTOS = ['UTENTE' => 30, 'FUNCIONARIO' => 15];
    private const MINUTOS_LEMBRAR = 7 * 24 * 60;

    /** @var array<string, array<string, mixed>|null> */
    private array $actual = [];

    public function __construct(
        private readonly Session $sessao,
        private readonly Config $config,
        private readonly Contexto $contexto,
        private readonly SessaoRepository $sessoes,
        private readonly UtenteRepository $utentes,
        private readonly FuncionarioRepository $funcionarios,
    ) {
    }

    /** @return array<string, mixed>|null */
    public function utente(): ?array
    {
        return $this->ler('UTENTE');
    }

    /** @return array<string, mixed>|null inclui `permissoes` e `postos` */
    public function funcionario(): ?array
    {
        return $this->ler('FUNCIONARIO');
    }

    public function sessaoId(): ?int
    {
        foreach ($this->actual as $conta) {
            if ($conta !== null) {
                return (int) $conta['sessao_id'];
            }
        }

        return null;
    }

    public function entrar(string $tipo, int $id, bool $lembrar = false): void
    {
        $token = bin2hex(random_bytes(32));
        $minutos = $lembrar ? self::MINUTOS_LEMBRAR : self::MINUTOS[$tipo];
        $this->sessoes->criar($tipo, $id, hash('sha256', $token), $lembrar, $minutos, $this->contexto);

        $this->sessao->regenerar();
        $this->sessao->limpar();
        $this->sessao->definir(self::CHAVE, $token);
        if ($lembrar) {
            $this->cookie($token, time() + $minutos * 60);
        }
        $this->contexto->actor($tipo, $id);
        $this->actual = [];
    }

    public function sair(): void
    {
        $id = $this->sessaoId();
        if ($id !== null) {
            $this->sessoes->terminar($id);
        }
        $this->sessao->regenerar();
        $this->sessao->limpar();
        $this->cookie('', 1);
        $this->actual = [];
    }

    /** @return array<string, mixed>|null */
    private function ler(string $tipo): ?array
    {
        if (!array_key_exists($tipo, $this->actual)) {
            $this->actual[$tipo] = $this->procurar($tipo);
        }

        return $this->actual[$tipo];
    }

    /** @return array<string, mixed>|null */
    private function procurar(string $tipo): ?array
    {
        $token = $this->sessao->get(self::CHAVE);
        $doCookie = false;
        if (!is_string($token) && $tipo === 'UTENTE' && is_string($_COOKIE[self::COOKIE_LEMBRAR] ?? null)) {
            $token = $_COOKIE[self::COOKIE_LEMBRAR];
            $doCookie = true;
        }
        if (!is_string($token)) {
            return null;
        }

        $sessao = $this->sessoes->valida($tipo, hash('sha256', $token));
        $conta = $sessao === null ? null : ($tipo === 'UTENTE'
            ? $this->utentes->activo((int) $sessao['conta_id'])
            : $this->funcionarios->activo((int) $sessao['conta_id']));
        if ($sessao === null || $conta === null) {
            $this->sessao->remover(self::CHAVE);

            return null;
        }

        if ($doCookie) {
            $this->sessao->regenerar();
            $this->sessao->definir(self::CHAVE, $token);
        }
        $this->sessoes->renovar((int) $sessao['id'], self::MINUTOS[$tipo]);
        $this->contexto->actor($tipo, (int) $conta['id']);

        return $conta + ['sessao_id' => (int) $sessao['id']];
    }

    private function cookie(string $valor, int $expira): void
    {
        setcookie(self::COOKIE_LEMBRAR, $valor, [
            'expires' => $expira,
            'path' => $this->config->get('app.base') . '/',
            'secure' => str_starts_with((string) $this->config->get('app.url'), 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
