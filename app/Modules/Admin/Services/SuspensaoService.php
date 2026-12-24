<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Shared\Ambito;
use App\Shared\Exceptions\NaoEncontrado;

/** Contas suspensas por faltas (RN-06). Um gestor de posto só vê as de quem marcou nos seus postos. */
final class SuspensaoService
{
    public function __construct(private readonly Database $db, private readonly Validator $validator, private readonly AuditoriaService $auditoria)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listar(Ambito $ambito): array
    {
        return $this->db->linhas(
            "SELECT u.id, u.nome_completo, u.email, u.telemovel, u.suspenso_ate,
                    (SELECT COUNT(*) FROM marcacoes f WHERE f.utente_id = u.id AND f.estado IN ('FALTOU', 'AUSENTE')) AS faltas
               FROM utentes u WHERE u.suspenso_ate > NOW() AND " . UtenteService::visivel($ambito) . ' ORDER BY u.suspenso_ate, u.id LIMIT 200',
        );
    }

    /** @param array<string, mixed> $dados */
    public function levantar(int $utente, array $dados, Ambito $ambito): void
    {
        $motivo = $this->validator->validar($dados, ['motivo' => 'obrigatorio|texto|min:3|max:255'])['motivo'];
        $this->db->transaccao(function () use ($utente, $motivo, $ambito): void {
            $antes = $this->db->linha(
                'SELECT u.suspenso_ate FROM utentes u WHERE u.id = ? AND u.suspenso_ate > NOW() AND ' . UtenteService::visivel($ambito) . ' FOR UPDATE',
                [$utente],
            ) ?? throw new NaoEncontrado();
            $this->db->actualizar('utentes', $utente, ['suspenso_ate' => null]);
            $this->auditoria->registar('utente.suspensao_levantada', 'utentes', $utente, $antes, ['motivo' => $motivo]);
        });
    }
}
