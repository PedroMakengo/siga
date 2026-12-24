<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Controllers\Web;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Auth\Repositories\UtenteRepository;
use App\Modules\Auth\Services\DependenteService;
use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Marcacao\Services\AgendaService;
use App\Modules\Marcacao\Services\ComprovativoService;
use App\Modules\Marcacao\Services\MarcacaoNoPostoService;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Ambito;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;

final class AgendaPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly PostoRepository $postos,
        private readonly AgendaService $agenda,
        private readonly ComprovativoService $comprovativo,
        private readonly MarcacaoNoPostoService $novas,
        private readonly MarcacaoService $marcacoes,
        private readonly DisponibilidadeService $disponibilidade,
        private readonly UtenteRepository $utentes,
        private readonly DependenteService $dependentes,
    ) {
    }

    public function agenda(Request $pedido): Response
    {
        $postos = $this->postos->activos(Ambito::de($this->actor()));
        if ($postos === []) {
            return $this->pagina('admin/agenda/vazia', t('admin.agenda'));
        }
        $dados = $pedido->query;
        $dados['posto_id'] = (string) self::escolhido($postos, $dados);
        try {
            $f = $this->agenda->filtros($dados, $this->actor());
        } catch (ErroValidacao) {
            $f = $this->agenda->filtros(['data' => null] + $dados, $this->actor());
        }
        $semana = ($dados['vista'] ?? '') === 'semana' && $f['q'] === null;

        return $this->pagina($semana ? 'admin/agenda/semana' : 'admin/agenda/dia', t('admin.agenda'), [
            'f' => $f,
            'postos' => $postos,
            'servicos' => $this->servicos($f['posto']),
            'medicos' => $this->agenda->medicos($f['posto'], $this->actor()),
        ] + ($semana ? $this->agenda->semana($f, $this->actor()) : [
            'pagina' => $this->agenda->dia($f, $this->actor(), $dados['pagina'] ?? 1),
            'resumo' => $f['q'] === null ? $this->agenda->resumo($f, $this->actor()) : [],
            'dias' => $f['q'] === null ? $this->agenda->porDia($f, $this->actor()) : [],
        ]));
    }

    /** RF-62. Primeiro a pessoa, depois o serviço e a hora. */
    public function nova(Request $pedido): Response
    {
        $postos = $this->postos->activos(Ambito::de($this->actor()));
        if ($postos === []) {
            return $this->pagina('admin/agenda/vazia', t('nova.titulo'));
        }
        $posto = self::escolhido($postos, $pedido->query);
        $referencia = texto_ou_nulo($pedido->query['utente'] ?? null);
        try {
            $utente = $referencia === null ? null : $this->novas->utente($referencia, $this->actor());
        } catch (NaoEncontrado) {
            $utente = null; // a referência é de outro dia ou de outro funcionário
        }
        if ($utente === null) {
            return $this->pagina('admin/agenda/nova-utente', t('nova.titulo'), ['posto' => $posto, 'tipos' => array_column($this->utentes->tiposDocumento(), 'nome', 'id'), 'perdido' => $referencia !== null]);
        }
        $saude = de_saude($this->postos->porId($posto, Ambito::de($this->actor()))['tipo'] ?? null);
        $servicos = $this->servicos($posto);
        $servico = (int) (texto_ou_nulo($pedido->query['servico_id'] ?? null) ?? 0);
        $servico = isset($servicos[$servico]) ? $servico : null;
        $existente = $servico === null || (int) $this->disponibilidade->contexto($posto, $servico)['limite_semanal'] === 0 ? null : $this->marcacoes->verificarLimite((int) $utente['id'], $servico, null);

        return $this->pagina('admin/agenda/nova', t('nova.titulo'), [
            'utente' => $utente, 'referencia' => $referencia, 'postos' => $postos, 'posto' => $posto, 'servicos' => $servicos, 'servico' => $servico, 'existente' => $existente,
            'abrirExistente' => $existente !== null && Ambito::de($this->actor())->permite((int) $existente['posto_id']), 'criada' => ($pedido->query['criada'] ?? '') === '1',
            'medicos' => $servico === null ? [] : $this->disponibilidade->medicos($posto, $servico),
            'saude' => $saude, 'dependentes' => $saude ? $this->dependentes->lista((int) $utente['id']) : [], 'tipos' => $saude ? array_column($this->utentes->tiposDocumento(), 'nome', 'id') : [],
        ]);
    }

    public function detalhe(Request $pedido, string $id): Response
    {
        $m = $this->agenda->detalhe((int) $id, $this->actor());

        return $this->pagina('admin/agenda/detalhe', $m['codigo'], [
            'm' => $m, 'accoes' => AgendaService::accoes($m, FilaRepository::hoje($m), $this->actor()), 'feito' => in_array($pedido->query['feito'] ?? '', ['reagendada', 'marcada'], true) ? $pedido->query['feito'] : null,
            'podeVerDocumento' => array_intersect(['fila.checkin', 'utentes.ver'], $this->actor()['permissoes']) !== [],
        ]);
    }

    public function reagendar(Request $pedido, string $id): Response
    {
        $m = $this->confirmada($id);

        return $this->pagina('admin/agenda/reagendar', t('reagendar.titulo'), ['m' => $m, 'medicos' => $this->disponibilidade->medicos((int) $m['posto_id'], (int) $m['servico_id'])]);
    }

    public function comprovativo(Request $pedido, string $id): Response
    {
        $m = $this->confirmada($id);

        return new Response($this->comprovativo->pdf($m), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "inline; filename=\"{$m['codigo']}.pdf\"", 'Cache-Control' => 'private, no-store']);
    }

    /** @param non-empty-array<int, string> $postos @param array<string, mixed> $dados */
    private static function escolhido(array $postos, array $dados): int
    {
        $posto = (int) (texto_ou_nulo($dados['posto_id'] ?? null) ?? 0);

        return isset($postos[$posto]) ? $posto : array_key_first($postos);
    }

    /** @return array<int, string> os do posto que este funcionário pode ver: id => nome */
    private function servicos(int $posto): array
    {
        $lista = $this->postos->servicosActivos($posto);
        $seus = $this->agenda->servicos($this->actor());

        return $seus === null ? $lista : array_intersect_key($lista, array_flip($seus));
    }

    /** @return array<string, mixed> */
    private function confirmada(string $id): array
    {
        $m = $this->agenda->obter((int) $id, $this->actor());

        return $m['estado'] === EstadoMarcacao::Confirmada->value ? $m : throw new NaoEncontrado();
    }

    /** @return array<string, mixed> */
    private function actor(): array
    {
        return $this->auth->funcionario() ?? [];
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $view, string $titulo, array $dados = []): Response
    {
        return Response::html($this->view->pagina($view, ['titulo' => $titulo, 'activo' => 'agenda'] + $dados, 'admin'));
    }
}
