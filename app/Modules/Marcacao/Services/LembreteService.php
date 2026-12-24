<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Services;

use App\Core\Database;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Shared\Enums\EstadoMarcacao;

/** Lembretes das marcações que estão a menos de `lembrete_horas_antes` (SDD 04 §4.8). Um por data marcada. */
final class LembreteService
{
    public function __construct(
        private readonly Database $db,
        private readonly MarcacaoRepository $marcacoes,
        private readonly ParametroService $parametros,
        private readonly AvisosMarcacao $avisos,
    ) {
    }

    /** @return int marcações com lembrete posto na fila */
    public function enfileirar(): int
    {
        $total = 0;
        foreach ($this->marcacoes->porLembrar($this->parametros->inteiro('lembrete_horas_antes')) as $id) {
            $total += $this->db->transaccao(function () use ($id): int {
                $marcacao = $this->marcacoes->porId($id);
                $conta = $marcacao === null ? null : $this->marcacoes->trancarUtente((int) $marcacao['utente_id']);
                $marcacao = $this->marcacoes->porId($id); // pode ter mudado enquanto se esperava pelo utente
                if ($conta === null || $marcacao === null || $marcacao['estado'] !== EstadoMarcacao::Confirmada->value) {
                    return 0;
                }
                $this->avisos->enviar('marcacao_lembrete', $conta, $marcacao, sms: true, unico: "lembrete:{$id}:{$marcacao['data']} {$marcacao['hora']}");

                return 1;
            });
        }

        return $total;
    }
}
