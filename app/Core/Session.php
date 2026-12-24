<?php

declare(strict_types=1);

namespace App\Core;

/** Sessão por cookie. O portal e o backoffice usam cookies diferentes (SDD 08 e 11). */
final class Session
{
    public const COOKIE_UTENTE = 'siga_utente';
    public const COOKIE_STAFF = 'siga_staff';

    public function __construct(private readonly Config $config)
    {
    }

    public function iniciar(bool $backoffice): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $url = (string) $this->config->get('app.url');
        session_name($backoffice ? self::COOKIE_STAFF : self::COOKIE_UTENTE);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => ((string) $this->config->get('app.base')) . '/',
            'secure' => str_starts_with($url, 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        // Pasta própria: na pasta partilhada do servidor, outras aplicações apagariam as nossas sessões.
        session_save_path(dirname(__DIR__, 2) . '/storage/sessoes');
        session_start(['gc_maxlifetime' => '7200', 'use_strict_mode' => '1', 'use_only_cookies' => '1']);
    }

    public function get(string $chave, mixed $omissao = null): mixed
    {
        return $_SESSION[$chave] ?? $omissao;
    }

    public function definir(string $chave, mixed $valor): void
    {
        $_SESSION[$chave] = $valor;
    }

    public function remover(string $chave): void
    {
        unset($_SESSION[$chave]);
    }

    public function limpar(): void
    {
        $_SESSION = [];
    }

    /** Chamar sempre no login, para impedir a fixação de sessão. */
    public function regenerar(): void
    {
        session_regenerate_id(true);
    }
}
