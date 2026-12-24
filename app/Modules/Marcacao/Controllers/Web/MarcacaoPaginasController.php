<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Controllers\Web;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Catalogo\Repositories\CatalogoRepository;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Fila\Services\PainelService;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Modules\Marcacao\Services\AvaliacaoService;
use App\Modules\Marcacao\Services\ComprovativoService;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Exceptions\NaoEncontrado;
use DateTimeImmutable;
use DateTimeZone;

/** O painel do utente, "As minhas marcações" e o comprovativo (SDD 07 §7.5 e §7.6). */
final class MarcacaoPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly MarcacaoService $servico,
        private readonly MarcacaoRepository $marcacoes,
        private readonly ComprovativoService $comprovativo,
        private readonly FilaRepository $fila,
        private readonly AvaliacaoService $avaliacoes,
        private readonly PainelService $painel,
        private readonly CatalogoRepository $catalogo,
    ) {
    }

    public function inicio(Request $pedido): Response
    {
        $marcacoes = $this->marcacoes->listar($this->utente(), true, null, 1)->linhas;
        $anteriores = array_slice($this->marcacoes->listar($this->utente(), false, null, 1)->linhas, 0, 4);
        $proxima = null;
        // Quem já está no posto vê primeiro a sua senha.
        foreach ([[EstadoMarcacao::EmFila->value, EstadoMarcacao::EmAtendimento->value], [EstadoMarcacao::Confirmada->value]] as $estados) {
            $proxima ??= array_values(array_filter($marcacoes, static fn (array $m): bool => in_array($m['estado'], $estados, true)))[0] ?? null;
        }
        $confirmada = $proxima !== null && $proxima['estado'] === EstadoMarcacao::Confirmada->value;
        $senha = $proxima === null || $confirmada ? null : $this->fila->daMarcacao((int) $proxima['id']);
        usar_palavras($senha['posto_tipo'] ?? null);
        $porAvaliar = array_values(array_filter($anteriores, fn (array $m): bool => $this->avaliacoes->da($m)['pode']))[0] ?? null;
        $hora = (int) date('G');

        return Response::html($this->view->pagina('conta/inicio', [
            'titulo' => t('nav.conta'),
            'activo' => 'inicio',
            'utente' => $this->auth->utente(),
            'momento' => $hora >= 5 && $hora < 12 ? 'manha' : ($hora >= 12 && $hora < 18 ? 'tarde' : 'noite'),
            'proxima' => $proxima,
            'prazo' => $proxima === null ? null : self::prazo($proxima),
            'qr' => $confirmada ? $this->comprovativo->qr($proxima['codigo']) : null,
            'senha' => $senha === null ? null : ['token' => $senha['token'], 'estado' => $this->painel->acompanhar($senha['token'])],
            'outras' => array_values(array_filter($marcacoes, static fn (array $m): bool => $m['id'] !== ($proxima['id'] ?? null))),
            'anteriores' => $anteriores,
            'porAvaliar' => $porAvaliar,
            'servicos' => $proxima === null ? CatalogoRepository::variados($this->catalogo->servicos(), 6) : [],
        ], 'conta'));
    }

    public function proximas(Request $pedido): Response
    {
        return $this->lista($pedido, true);
    }

    public function anteriores(Request $pedido): Response
    {
        return $this->lista($pedido, false);
    }

    public function detalhe(Request $pedido, string $id): Response
    {
        $marcacao = $this->servico->ver($this->utente(), (int) $id);
        $estado = EstadoMarcacao::from($marcacao['estado']);
        if ($estado === EstadoMarcacao::Reservada) {
            return Response::redireccionar(url('marcar') . "?marcacao={$id}");
        }
        usar_palavras($marcacao['posto_tipo']);
        $feito = $pedido->query['feito'] ?? null;

        return Response::html($this->view->pagina('marcacoes/detalhe', [
            'titulo' => t('marcacao.titulo', ['codigo' => $marcacao['codigo']]),
            'activo' => 'marcacoes',
            'm' => $marcacao,
            'estado' => $estado,
            'feito' => $estado === EstadoMarcacao::Confirmada && in_array($feito, ['confirmada', 'reagendada'], true) ? $feito : null,
            'qr' => $estado === EstadoMarcacao::Confirmada ? $this->comprovativo->qr($marcacao['codigo']) : null,
            'senha' => $estado === EstadoMarcacao::EmFila ? $this->fila->daMarcacao((int) $id) : null,
            'historico' => $this->marcacoes->linhaDoTempo((int) $id),
            'avaliacao' => $this->avaliacoes->da($marcacao),
        ], 'conta'));
    }

    public function pdf(Request $pedido, string $id): Response
    {
        $marcacao = $this->confirmada($id);

        return new Response($this->comprovativo->pdf($marcacao), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$marcacao['codigo']}.pdf\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function calendario(Request $pedido, string $id): Response
    {
        $marcacao = $this->confirmada($id);

        return new Response($this->comprovativo->calendario($marcacao), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => "attachment; filename=\"{$marcacao['codigo']}.ics\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function lista(Request $pedido, bool $proximas): Response
    {
        $filtros = $proximas ? [] : ['CONCLUIDA', 'INCOMPLETA', 'FALTOU', 'AUSENTE', 'CANCELADA'];
        $estado = texto_ou_nulo($pedido->query['estado'] ?? null);
        $estado = in_array($estado, $filtros, true) ? $estado : null;
        $pagina = $this->marcacoes->listar($this->utente(), $proximas, $estado, $pedido->query['pagina'] ?? 1);

        return Response::html($this->view->pagina('marcacoes/lista', [
            'titulo' => t('marcacoes.titulo'),
            'activo' => 'marcacoes',
            'proximas' => $proximas,
            'pagina' => $pagina,
            'marcacoes' => array_map($this->servico->comPrazos(...), $pagina->linhas),
            'filtros' => $filtros,
            'estado' => $estado ?? '',
        ], 'conta'));
    }

    /**
     * Quanto falta, no fuso do posto, e que parte do tempo desde que marcou já passou (de 0 a 1).
     *
     * @param array<string, mixed> $m
     * @return array{dias: int, quando: string, percurso: float}
     */
    private static function prazo(array $m): array
    {
        $fuso = new DateTimeZone($m['fuso_horario']);
        $agora = new DateTimeImmutable('now', $fuso);
        $quando = new DateTimeImmutable("{$m['data']} {$m['hora']}", $fuso);
        $desde = (int) strtotime((string) $m['criado_em']);

        return [
            'dias' => max(0, (int) $agora->setTime(0, 0)->diff($quando->setTime(0, 0))->format('%r%a')),
            'quando' => $quando->format(DATE_ATOM),
            'percurso' => round(min(1, max(0, (time() - $desde) / max(1, $quando->getTimestamp() - $desde))), 3),
        ];
    }

    /** @return array<string, mixed> */
    private function confirmada(string $id): array
    {
        $marcacao = $this->servico->ver($this->utente(), (int) $id);
        usar_palavras($marcacao['posto_tipo']);

        return $marcacao['estado'] === EstadoMarcacao::Confirmada->value ? $marcacao : throw new NaoEncontrado();
    }

    private function utente(): int
    {
        return (int) ($this->auth->utente()['id'] ?? 0);
    }
}
