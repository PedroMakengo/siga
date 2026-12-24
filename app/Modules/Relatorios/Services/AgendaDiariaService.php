<?php

declare(strict_types=1);

namespace App\Modules\Relatorios\Services;

use App\Core\Database;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Shared\Formatos;

/** Contingência (SDD 11 §11.5): de manhã, cada gestor de posto recebe a agenda do dia em PDF, para atender mesmo sem sistema. */
final class AgendaDiariaService
{
    public function __construct(private readonly Database $db, private readonly NotificacaoService $notificacoes)
    {
    }

    /** O PDF só é feito no envio. @return int emails postos na fila */
    public function enviar(): int
    {
        $total = 0;
        foreach ($this->db->linhas('SELECT id, nome, fuso_horario FROM postos WHERE activo = 1') as $posto) {
            $hoje = FilaRepository::hoje($posto);
            $marcacoes = (int) $this->db->valor("SELECT COUNT(*) FROM marcacoes WHERE posto_id = ? AND data = ? AND estado = 'CONFIRMADA'", [$posto['id'], $hoje]);
            if ($marcacoes === 0) {
                continue;
            }
            foreach ($this->gestores((int) $posto['id']) as $gestor) {
                $this->notificacoes->enfileirar('agenda_do_dia', 'EMAIL', $gestor['email'], ['nome' => $gestor['nome'], 'posto' => $posto['nome'], 'data' => Formatos::dia($hoje), 'marcacoes' => (string) $marcacoes],
                    unica: "agenda:{$posto['id']}:{$hoje}:{$gestor['id']}");
                $total++;
            }
        }

        return $total;
    }

    /** @return list<array<string, mixed>> quem gere os funcionários do posto */
    private function gestores(int $posto): array
    {
        return $this->db->linhas("SELECT f.id, f.nome, f.email FROM funcionarios f JOIN perfis pf ON pf.id = f.perfil_id AND pf.ambito = 'POSTO' JOIN funcionario_postos fp ON fp.funcionario_id = f.id AND fp.posto_id = ?
            WHERE f.activo = 1 AND EXISTS (SELECT 1 FROM perfil_permissoes pp JOIN permissoes pe ON pe.id = pp.permissao_id WHERE pp.perfil_id = pf.id AND pe.chave = 'funcionarios.gerir')", [$posto]);
    }
}
