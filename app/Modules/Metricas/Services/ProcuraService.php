<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Services;

use App\Core\Database;

/** Conta as pessoas que queriam ser atendidas e não encontraram lugar (K14). Chamar fora de uma transacção que vá ser desfeita. */
final class ProcuraService
{
    public function __construct(private readonly Database $db)
    {
    }

    public function semVagas(int $posto, int $servico): void
    {
        $this->contar($posto, $servico, 'SEM_VAGAS');
    }

    public function semQuota(int $posto, int $servico): void
    {
        $this->contar($posto, $servico, 'SEM_QUOTA');
    }

    private function contar(int $posto, int $servico, string $motivo): void
    {
        $this->db->executar('INSERT INTO procura_nao_satisfeita (data, posto_id, servico_id, motivo, total) VALUES (CURDATE(), ?, ?, ?, 1)
            ON DUPLICATE KEY UPDATE total = total + 1', [$posto, $servico, $motivo]);
    }
}
