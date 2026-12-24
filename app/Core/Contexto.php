<?php

declare(strict_types=1);

namespace App\Core;

/** Quem está a fazer o pedido e de onde. Alimenta a auditoria e as sessões. */
final class Contexto
{
    public string $ip = '';
    public string $userAgent = '';
    public string $actorTipo = 'SISTEMA';
    public ?int $actorId = null;

    public function pedido(Request $pedido): void
    {
        $this->ip = $pedido->ip;
        $this->userAgent = mb_substr(mb_scrub($pedido->cabecalho('User-Agent') ?? ''), 0, 255);
        $this->actorTipo = $pedido->backoffice() ? 'FUNCIONARIO' : 'UTENTE';
        $this->actorId = null;
    }

    public function actor(string $tipo, int $id): void
    {
        $this->actorTipo = $tipo;
        $this->actorId = $id;
    }

    public function ipBinario(): ?string
    {
        return filter_var($this->ip, FILTER_VALIDATE_IP) ? (string) inet_pton($this->ip) : null;
    }
}
