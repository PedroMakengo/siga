<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Services;

use App\Core\Database;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Shared\Enums\EstadoMarcacao;

/** Liberta as reservas temporárias que passaram do prazo (RN-07). Corre no cron e antes de cada consulta de vagas. */
final class ExpirarReservas
{
    public function __construct(private readonly Database $db, private readonly MarcacaoRepository $marcacoes)
    {
    }

    /** @return int quantas foram libertadas */
    public function expirar(?int $posto = null, ?int $servico = null): int
    {
        $total = 0;
        foreach ($this->marcacoes->reservasExpiradas($posto, $servico) as $reserva) {
            $total += $this->db->transaccao(function () use ($reserva): int {
                $this->marcacoes->trancarUtente((int) $reserva['utente_id']);
                // Entretanto pode ter sido confirmada ou libertada noutro pedido.
                foreach ($this->marcacoes->reservas((int) $reserva['utente_id']) as $actual) {
                    if ((int) $actual['id'] === (int) $reserva['id']) {
                        $this->libertar($actual, true);

                        return 1;
                    }
                }

                return 0;
            });
        }

        return $total;
    }

    /**
     * O utente já tem de estar trancado.
     *
     * @param array<string, mixed> $reserva com `id` e `vaga_id`
     * @param bool $sistema o prazo acabou, em vez de o utente desistir
     */
    public function libertar(array $reserva, bool $sistema = false): void
    {
        $this->marcacoes->actualizar((int) $reserva['id'], ['estado' => EstadoMarcacao::Expirada->value, 'ordem_semanal' => null, 'expira_em' => null]);
        $this->marcacoes->libertarVaga((int) $reserva['vaga_id']);
        $this->marcacoes->historico((int) $reserva['id'], EstadoMarcacao::Reservada, EstadoMarcacao::Expirada, sistema: $sistema);
    }
}
