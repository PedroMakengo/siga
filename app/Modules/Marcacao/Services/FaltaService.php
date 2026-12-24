<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Services;

use App\Core\Database;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Shared\Enums\EstadoMarcacao;
use DateTimeImmutable;

/** RN-06: quem não faz check-in dentro da tolerância falta, e várias faltas suspendem a conta. */
final class FaltaService
{
    public function __construct(
        private readonly Database $db,
        private readonly MarcacaoRepository $marcacoes,
        private readonly ParametroService $parametros,
        private readonly AuditoriaService $auditoria,
        private readonly AvisosMarcacao $avisos,
    ) {
    }

    /** @return array{faltas: int, suspensas: int} */
    public function marcar(): array
    {
        $contas = ['faltas' => 0, 'suspensas' => 0];
        foreach ($this->marcacoes->vencidas() as $m) {
            $suspendeu = $this->db->transaccao(function () use ($m): ?bool {
                $conta = $this->marcacoes->trancarUtente((int) $m['utente_id']);
                // Só muda se ainda estiver confirmada para a mesma hora: entretanto pode ter sido cancelada ou mudada.
                if ($conta === null || !$this->marcacoes->marcarFalta((int) $m['id'], $m['data'], $m['hora'])) {
                    return null;
                }
                $this->marcacoes->historico((int) $m['id'], EstadoMarcacao::Confirmada, EstadoMarcacao::Faltou, sistema: true);

                return $this->avaliar($conta, $this->marcacoes->porId((int) $m['id']) ?? []);
            });
            $contas['faltas'] += $suspendeu === null ? 0 : 1;
            $contas['suspensas'] += $suspendeu === true ? 1 : 0;
        }

        return $contas;
    }

    /** Não respondeu às chamadas no posto. O utente já tem de estar trancado e a marcação em AUSENTE. */
    public function avaliarAusencia(int $utente, int $marcacao): void
    {
        $conta = $this->marcacoes->trancarUtente($utente);
        if ($conta !== null) {
            $this->avaliar($conta, $this->marcacoes->porId($marcacao) ?? []);
        }
    }

    /**
     * @param array<string, mixed> $conta
     * @param array<string, mixed> $marcacao
     * @return bool se a conta foi suspensa
     */
    private function avaliar(array $conta, array $marcacao): bool
    {
        $limite = $this->parametros->inteiro('faltas_limite');
        $faltas = $this->marcacoes->contarFaltas((int) $conta['id'], $this->parametros->inteiro('faltas_janela_dias'));
        $mais = ['faltas' => (string) $faltas, 'faltas_limite' => (string) $limite];
        if ($faltas < $limite) {
            $this->avisos->enviar('marcacao_falta', $conta, $marcacao, $mais);

            return false;
        }

        $agora = new DateTimeImmutable();
        $ate = $agora->modify('+' . $this->parametros->inteiro('suspensao_dias') . ' days');
        $this->db->actualizar('utentes', (int) $conta['id'], ['suspenso_ate' => $ate->format('Y-m-d H:i:s'), 'faltas_desde' => $agora->format('Y-m-d H:i:s')]);
        $this->auditoria->registar('utente.suspenso', 'utentes', (int) $conta['id'], null, ['faltas' => $faltas, 'ate' => $ate->format('Y-m-d H:i:s')]);
        $this->avisos->enviar('conta_suspensa', $conta, $marcacao, $mais + ['suspenso_ate' => $ate->format('d/m/Y')], sms: true);

        return true;
    }
}
