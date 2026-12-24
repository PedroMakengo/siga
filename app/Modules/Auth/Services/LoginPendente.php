<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Session;
use App\Shared\Totp;

/** Funcionário que já acertou na senha mas ainda não deu o código. Dura 10 minutos. */
final class LoginPendente
{
    private const CHAVE = '_login_pendente';
    private const SEGUNDOS = 600;

    public function __construct(private readonly Session $sessao)
    {
    }

    public function guardar(int $id): void
    {
        $this->sessao->regenerar();
        $this->sessao->definir(self::CHAVE, ['id' => $id, 'ate' => time() + self::SEGUNDOS, 'segredo' => Totp::novoSegredo()]);
    }

    public function funcionario(): ?int
    {
        $pendente = $this->sessao->get(self::CHAVE);

        return is_array($pendente) && $pendente['ate'] > time() ? $pendente['id'] : null;
    }

    /** Segredo proposto a quem ainda não associou uma aplicação de autenticação. */
    public function segredo(): ?string
    {
        return $this->funcionario() === null ? null : $this->sessao->get(self::CHAVE)['segredo'];
    }
}
