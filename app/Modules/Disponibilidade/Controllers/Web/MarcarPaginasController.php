<?php

declare(strict_types=1);

namespace App\Modules\Disponibilidade\Controllers\Web;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Auth\Repositories\UtenteRepository;
use App\Modules\Auth\Services\DependenteService;
use App\Modules\Catalogo\Repositories\CatalogoRepository;
use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Enums\EstadoMarcacao;

/**
 * Assistente de marcação (SDD 07 §7.4). O passo depende só do endereço:
 * sem `posto` ou `servico`, 1; com os dois, 2; com `data`, 3; com `marcacao` (a reserva), 4. `passo` volta a um anterior.
 * Com `reagendar`, só o calendário.
 */
final class MarcarPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly CatalogoRepository $catalogo,
        private readonly DisponibilidadeService $disponibilidade,
        private readonly MarcacaoService $marcacoes,
        private readonly DependenteService $dependentes,
        private readonly UtenteRepository $utentes,
        private readonly MarcacaoRepository $reservas,
    ) {
    }

    public function marcar(Request $pedido): Response
    {
        $utente = $this->auth->utente() ?? [];
        foreach (['marcacao' => 'confirmar', 'reagendar' => 'reagendar'] as $parametro => $metodo) {
            if (($id = texto_ou_nulo($pedido->query[$parametro] ?? null)) !== null) {
                return $this->{$metodo}($this->marcacoes->ver((int) $utente['id'], (int) $id) + ['para' => $this->numero($pedido, 'para')]);
            }
        }

        $servico = $this->numero($pedido, 'servico');
        $servicoEscolhido = $servico === null ? null : $this->catalogo->servico('id', $servico);
        $posto = $this->numero($pedido, 'posto');
        $postoEscolhido = $posto === null ? null : $this->catalogo->posto('id', $posto);

        $presta = $postoEscolhido !== null && $servicoEscolhido !== null
            && in_array($servico, array_column($postoEscolhido['servicos'], 'id'), true);
        $passo = $this->numero($pedido, 'passo') ?? (isset($pedido->query['data']) ? 3 : 2);
        if (!$presta || $passo === 1) {
            return $this->passoServico($postoEscolhido, $servicoEscolhido, $presta, texto_ou_nulo($pedido->query['tipo'] ?? null));
        }

        usar_palavras($postoEscolhido['tipo']);
        $dados = ['posto' => $postoEscolhido, 'servico' => $servicoEscolhido];

        return $passo === 2 ? $this->passo(2, 'documentos', $dados) : $this->passo(3, 'hora', $dados + [
            'medicos' => $this->disponibilidade->medicos((int) $posto, (int) $servico),
            'medico' => $this->numero($pedido, 'medico'),
            'existente' => $servicoEscolhido['limite_semanal'] === 0 ? null : $this->marcacoes->verificarLimite((int) $utente['id'], (int) $servico, null),
        ]);
    }

    /**
     * Quem chega pela página de um serviço só vê os postos que o prestam. Os outros podem escolher primeiro o tipo de estabelecimento.
     *
     * @param array<string, mixed>|null $posto
     * @param array<string, mixed>|null $servico
     */
    private function passoServico(?array $posto, ?array $servico, bool $presta, ?string $tipo): Response
    {
        $filtro = $posto === null ? $servico['id'] ?? null : null;
        $tipos = $this->catalogo->tipos();
        $tipo = $filtro !== null ? null : (isset($tipos[$tipo ?? '']) ? $tipo : $posto['tipo'] ?? null);
        if ($posto !== null && $posto['tipo'] !== $tipo) {
            $posto = $servico = null; // mudou de tipo: a escolha anterior já não serve
        }
        usar_palavras($tipo ?? $servico['tipo'] ?? null);
        $postos = $this->catalogo->postos(['servico_id' => $filtro, 'tipo' => $tipo]);
        if ($posto === null && count($postos) === 1) {
            $posto = $this->catalogo->posto('id', $postos[0]['id']);
            $presta = $servico !== null;
        }

        return $this->passo(1, 'servico', [
            'postos' => $postos,
            'tipos' => $filtro !== null || count($tipos) < 2 ? [] : $tipos,
            'tipo' => $tipo,
            'proximas' => $this->disponibilidade->proximaVaga($postos, $filtro),
            'posto' => $posto,
            'servico' => $servico,
            'recusado' => $posto !== null && $servico !== null && !$presta,
        ]);
    }

    /** @param array<string, mixed> $marcacao */
    private function confirmar(array $marcacao): Response
    {
        usar_palavras($marcacao['posto_tipo']);
        $estado = EstadoMarcacao::from($marcacao['estado']);
        if ($estado !== EstadoMarcacao::Reservada && $estado !== EstadoMarcacao::Expirada) {
            return Response::redireccionar(url("conta/marcacoes/{$marcacao['id']}"));
        }

        $saude = de_saude($marcacao['posto_tipo']);

        return $this->passo(4, 'confirmar', ($saude ? [
            'para' => $marcacao['para'],
            'dependentes' => $this->dependentes->lista((int) $marcacao['utente_id']),
        ] : []) + [
            'tipos' => array_column($this->utentes->tiposDocumento(), 'nome', 'id'),
            'comIdade' => $saude && $this->reservas->idadeMinima((int) $marcacao['servico_id']) > 0,
            'm' => $marcacao,
            'segundos' => $estado === EstadoMarcacao::Reservada ? (int) $marcacao['segundos'] : 0,
            'voltar' => url('marcar') . "?posto={$marcacao['posto_id']}&servico={$marcacao['servico_id']}&data={$marcacao['data']}&hora=" . substr($marcacao['hora'], 0, 5) . ($marcacao['profissional_id'] === null ? '' : "&medico={$marcacao['profissional_id']}"),
        ]);
    }

    /** @param array<string, mixed> $marcacao */
    private function reagendar(array $marcacao): Response
    {
        if (!$marcacao['pode_reagendar']) {
            return Response::redireccionar(url("conta/marcacoes/{$marcacao['id']}"));
        }

        usar_palavras($marcacao['posto_tipo']);

        return $this->passo(0, 'reagendar', ['m' => $marcacao]);
    }

    /** @param array<string, mixed> $dados */
    private function passo(int $numero, string $view, array $dados): Response
    {
        return Response::html($this->view->pagina('marcar/assistente', [
            'titulo' => t($numero === 0 ? 'reagendar.titulo' : "marcar.passo{$numero}") . ($numero === 0 ? '' : ' · ' . t('nav.marcar')),
            'activo' => 'marcar',
            'numero' => $numero,
            'posto' => $dados['posto'] ?? null,
            'medicos' => $dados['medicos'] ?? [],
            'servico' => ($dados['recusado'] ?? false) ? null : $dados['servico'] ?? null,
            'passo' => $this->view->pagina("marcar/{$view}", $dados, null),
        ], 'conta'));
    }

    private function numero(Request $pedido, string $nome): ?int
    {
        $texto = texto_ou_nulo($pedido->query[$nome] ?? null);

        return $texto === null || !ctype_digit($texto) ? null : (int) $texto;
    }
}
