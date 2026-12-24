<?php

declare(strict_types=1);

namespace App\Shared;

use App\Shared\Exceptions\ErroDominio;

/** Postos a que um funcionário tem acesso (SDD 08 §8.1). Os repositórios do backoffice exigem-no para filtrar. */
final class Ambito
{
    /** @param list<int>|null $postos null = todos */
    private function __construct(private readonly ?array $postos)
    {
    }

    /** @param array<string, mixed>|null $funcionario */
    public static function de(?array $funcionario): self
    {
        return new self(($funcionario['ambito'] ?? '') === 'GLOBAL' ? null : ($funcionario['postos'] ?? []));
    }

    public function global(): bool
    {
        return $this->postos === null;
    }

    public function permite(int $posto): bool
    {
        return $this->postos === null || in_array($posto, array_map(intval(...), $this->postos), true);
    }

    public function exigirGlobal(): void
    {
        if (!$this->global()) {
            throw new ErroDominio('SEM_PERMISSAO', t('erro.403'), 403);
        }
    }

    /** Condição SQL. Os ids são inteiros vindos da base, por isso podem ir no texto. */
    public function sql(string $coluna): string
    {
        return match (true) {
            $this->postos === null => '1 = 1',
            $this->postos === [] => '1 = 0',
            default => "{$coluna} IN (" . implode(',', array_map(intval(...), $this->postos)) . ')',
        };
    }
}
