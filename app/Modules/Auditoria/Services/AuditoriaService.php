<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Services;

use App\Core\Contexto;
use App\Core\Database;

/** Registo de quem fez o quê (RNF-09). Chamar dentro da mesma transacção da alteração. */
final class AuditoriaService
{
    public function __construct(private readonly Database $db, private readonly Contexto $contexto)
    {
    }

    /**
     * Nunca passar senhas nem tokens.
     *
     * @param array<string, mixed>|null $antes
     * @param array<string, mixed>|null $depois
     */
    public function registar(string $accao, string $entidade, ?int $id, ?array $antes = null, ?array $depois = null): void
    {
        $json = static fn (?array $dados): ?string => $dados === null
            ? null
            : json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $this->db->executar(
            'INSERT INTO auditoria (actor_tipo, actor_id, accao, entidade, entidade_id, dados_antes, dados_depois, ip, user_agent)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$this->contexto->actorTipo, $this->contexto->actorId, $accao, $entidade, $id,
                $json($antes), $json($depois), $this->contexto->ipBinario(), $this->contexto->userAgent],
        );
    }

    /**
     * Regista só os campos que mudaram.
     *
     * @param array<string, mixed> $antes
     * @param array<string, mixed> $depois
     */
    public function registarDiferencas(string $accao, string $entidade, int $id, array $antes, array $depois): void
    {
        $mudou = array_filter(
            $depois,
            static fn (mixed $valor, string $campo): bool => (string) ($antes[$campo] ?? '') !== (string) ($valor ?? ''),
            ARRAY_FILTER_USE_BOTH,
        );
        if ($mudou !== []) {
            $this->registar($accao, $entidade, $id, array_intersect_key($antes, $mudou), $mudou);
        }
    }
}
