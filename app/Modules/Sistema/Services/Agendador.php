<?php

declare(strict_types=1);

namespace App\Modules\Sistema\Services;

use App\Core\Config;
use App\Core\Container;
use App\Core\Database;
use App\Modules\Auth\Repositories\UtenteRepository;
use App\Modules\Auth\Services\AnonimizacaoService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Fila\Services\BalcaoService;
use App\Modules\Marcacao\Services\AvaliacaoService;
use App\Modules\Marcacao\Services\ExpirarReservas;
use App\Modules\Marcacao\Services\FaltaService;
use App\Modules\Marcacao\Services\LembreteService;
use App\Modules\Metricas\Services\AgregadorService;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Modules\Relatorios\Services\AgendaDiariaService;
use App\Modules\Relatorios\Services\ExportacaoService;
use DateTimeImmutable;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tarefas de manutenção (SDD 04 §4.8). O comando `cron`, corrido a cada minuto, chama as que estiverem na hora.
 * Guarda o período em que cada uma correu, por isso um minuto perdido não faz perder uma tarefa diária.
 */
final class Agendador
{
    public function __construct(
        private readonly Container $c,
        private readonly Database $db,
        private readonly Config $config,
        private readonly LoggerInterface $log,
    ) {
    }

    /** @return array<string, array{string, string, callable(): string}> nome => [descrição, período, acção] */
    public function tarefas(): array
    {
        return [
            'reservas:expirar' => ['Liberta as reservas que não foram confirmadas a tempo (a cada minuto)', '1 min',
                fn (): string => 'Reservas libertadas: ' . $this->c->get(ExpirarReservas::class)->expirar() . '.'],
            'vagas:gerar' => ['Abre as vagas até ao fim da janela de marcação, em todos os postos (diário, às 00:00)', '1 dia', function (): string {
                $r = $this->c->get(GeradorVagas::class)->actualizarTodos();

                return "Lugares criados: {$r['criadas']}. Horas alteradas: {$r['alteradas']}. Horas retiradas: {$r['retiradas']}. Marcações sem lugar: {$r['conflitos']}.";
            }],
            'lembretes:enviar' => ['Põe na fila os lembretes das próximas marcações (a cada 15 minutos)', '15 min',
                fn (): string => 'Lembretes na fila: ' . $this->c->get(LembreteService::class)->enfileirar() . '.'],
            'faltas:marcar' => ['Marca as faltas de quem não fez check-in e suspende as contas com faltas a mais (a cada 5 minutos)', '5 min', function (): string {
                $r = $this->c->get(FaltaService::class)->marcar();

                return "Faltas: {$r['faltas']}. Contas suspensas: {$r['suspensas']}.";
            }],
            'fila:fechar' => ['Fecha as senhas e os balcões que ficaram abertos no dia anterior (diário)', '1 dia',
                fn (): string => 'Senhas fechadas: ' . $this->c->get(BalcaoService::class)->fecharDiasAnteriores() . '.'],
            // Depois das faltas e do fecho das senhas, que mudam os números do dia anterior.
            'metricas:fechar' => ['Volta a calcular as métricas dos últimos dias, com as avaliações entretanto recebidas (diário)', '1 dia',
                fn (): string => 'Dias calculados: ' . $this->c->get(AgregadorService::class)->actuais(AvaliacaoService::DIAS + 1) . '.'],
            'metricas:agregar' => ['Calcula as métricas de hoje e de ontem (a cada 15 minutos). Com --de=AAAA-MM-DD --ate=AAAA-MM-DD, recalcula esse período', '15 min',
                fn (): string => 'Dias calculados: ' . $this->c->get(AgregadorService::class)->actuais() . '.'],
            'avaliacoes:pedir' => ['Pede a avaliação a quem foi atendido há uma hora (a cada 15 minutos)', '15 min',
                fn (): string => 'Pedidos na fila: ' . $this->c->get(AvaliacaoService::class)->pedir() . '.'],
            'agenda:enviar' => ['Envia a cada gestor de posto a agenda do dia em PDF (diário, às 06:00)', '1 dia às 6',
                fn (): string => 'Agendas na fila: ' . $this->c->get(AgendaDiariaService::class)->enviar() . '.'],
            'dados:reter' => ['Retira os dados pessoais das marcações antigas e apaga os relatórios guardados (diário)', '1 dia', function (): string {
                $marcacoes = $this->c->get(AnonimizacaoService::class)->aplicarRetencao();

                return "Marcações anonimizadas: {$marcacoes}. Relatórios apagados: {$this->c->get(ExportacaoService::class)->apagarAntigas()}.";
            }],
            'contas:limpar' => ['Apaga contas não verificadas há mais de 7 dias e dados expirados (diário)', '1 dia', function (): string {
                $contas = $this->c->get(UtenteRepository::class)->apagarNaoVerificadas();
                $this->db->executar('DELETE FROM tokens WHERE expira_em < NOW() - INTERVAL 7 DAY');
                $this->db->executar('DELETE FROM sessoes WHERE expira_em < NOW() - INTERVAL 30 DAY');
                $this->db->executar('DELETE FROM limites_pedidos WHERE expira_em < NOW()');

                return "Contas apagadas: {$contas}.";
            }],
            // No fim, para enviar logo o que as outras puseram na fila.
            'notificacoes:enviar' => ['Envia os emails e SMS pendentes (a cada minuto)', '1 min', function (): string {
                $r = $this->c->get(NotificacaoService::class)->enviarPendentes();

                return "Enviadas: {$r['enviadas']}. Falhadas: {$r['falhadas']}.";
            }],
            // Pode demorar: fica para depois de tudo o que tem hora.
            'exportacoes:gerar' => ['Faz os relatórios grandes que foram pedidos (a cada minuto)', '1 min',
                fn (): string => 'Relatórios feitos: ' . $this->c->get(ExportacaoService::class)->gerarPendentes() . '.'],
        ];
    }

    /** @return array<string, string> tarefa => resultado, só das que correram */
    public function correr(?DateTimeImmutable $agora = null): array
    {
        $agora ??= new DateTimeImmutable();
        $trinco = substr('siga_cron_' . $this->config->get('database.nome'), 0, 64);
        if ((int) $this->db->valor('SELECT GET_LOCK(?, 0)', [$trinco]) !== 1) {
            return []; // a volta anterior ainda não acabou
        }
        try {
            $feitas = array_column($this->db->linhas('SELECT nome, periodo FROM tarefas'), 'periodo', 'nome');
            $resultados = [];
            foreach ($this->tarefas() as $nome => [, $intervalo, $accao]) {
                if (($feitas[$nome] ?? null) === ($periodo = self::periodo($intervalo, $agora))) {
                    continue;
                }
                try {
                    $resultados[$nome] = $accao();
                    $this->db->executar(
                        'INSERT INTO tarefas (nome, periodo, corrida_em) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE periodo = VALUES(periodo), corrida_em = NOW()',
                        [$nome, $periodo],
                    );
                } catch (Throwable $erro) {
                    // Uma tarefa com erro não impede as outras, e volta a ser tentada no minuto seguinte.
                    $this->log->error("A tarefa {$nome} falhou", ['excepcao' => $erro]);
                    $resultados[$nome] = "ERRO: {$erro->getMessage()}";
                }
            }

            return $resultados;
        } finally {
            $this->db->valor('SELECT RELEASE_LOCK(?)', [$trinco]);
        }
    }

    private static function periodo(string $intervalo, DateTimeImmutable $agora): string
    {
        if (preg_match('/^1 dia(?: às (\d+))?$/', $intervalo, $m) === 1) {
            return $agora->modify('-' . ($m[1] ?? 0) . ' hours')->format('Y-m-d');
        }
        $minutos = (int) $intervalo;

        return $agora->format('Y-m-d H:') . sprintf('%02d', intdiv((int) $agora->format('i'), $minutos) * $minutos);
    }
}
