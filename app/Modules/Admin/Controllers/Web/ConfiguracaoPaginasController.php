<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Web;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Admin\Repositories\ServicoRepository;
use App\Modules\Admin\Services\BloqueioService;
use App\Modules\Admin\Services\CadastroService;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Admin\Services\PostoService;
use App\Modules\Admin\Services\ServicoService;
use App\Modules\Admin\Services\UtenteService;
use App\Modules\Disponibilidade\Repositories\VagaRepository;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Fila\Services\PainelService;
use App\Shared\Ambito;
use App\Shared\Exceptions\NaoEncontrado;

/** Páginas de postos, serviços, feriados e parâmetros. Toda a escrita passa pela API. */
final class ConfiguracaoPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly PostoService $postos,
        private readonly PostoRepository $postosRepo,
        private readonly ServicoService $servicos,
        private readonly ServicoRepository $servicosRepo,
        private readonly CadastroService $cadastros,
        private readonly ParametroService $parametros,
        private readonly BloqueioService $bloqueios,
        private readonly UtenteService $utentes,
        private readonly PainelService $painel,
        private readonly VagaRepository $vagas,
        private readonly GeradorVagas $gerador,
    ) {
    }

    public function postos(Request $pedido): Response
    {
        return $this->pagina('admin/postos/lista', t('admin.postos'), 'postos', [
            'pagina' => $this->postosRepo->listar($this->ambito(), $pedido->query),
            'filtros' => $this->filtros($pedido, ['q', 'tipo', 'provincia', 'estado']),
            'contas' => $this->postosRepo->contas($this->ambito(), $pedido->query),
            'global' => $this->ambito()->global(),
        ]);
    }

    public function novoPosto(Request $pedido): Response
    {
        return $this->pagina('admin/postos/dados', t('posto.novo'), 'postos', [
            'posto' => null, 'entidades' => $this->entidades(),
        ]);
    }

    public function posto(Request $pedido, string $id, string $separador = ''): Response
    {
        $posto = $this->postos->obter((int) $id, $this->ambito());
        $separadores = ['horario', 'balcoes', 'vagas', 'painel', 'aparelho'];
        if ($this->ambito()->global()) {
            $separadores = ['dados', 'horario', 'servicos', 'balcoes', 'vagas', 'painel', 'aparelho'];
            if (in_array('parametros.gerir', $this->auth->funcionario()['permissoes'] ?? [], true)) {
                $separadores[] = 'parametros';
            }
        }
        if ($separador === '') {
            return Response::redireccionar(url("admin/postos/{$posto['id']}/{$separadores[0]}"));
        }
        if (!in_array($separador, $separadores, true)) {
            throw new NaoEncontrado();
        }

        return $this->pagina("admin/postos/{$separador}", $posto['nome'], 'postos', [
            'posto' => $posto,
            'separador' => $separador,
            'separadores' => $separadores,
            'pronto' => (int) $posto['activo'] === 1 ? [] : $this->postosRepo->pronto((int) $id),
            'global' => $this->ambito()->global(),
        ] + match ($separador) {
            'dados' => ['entidades' => $this->entidades()],
            'horario' => ['horario' => $this->postosRepo->horario((int) $id)],
            'servicos' => ['servicos' => $this->postosRepo->servicosPossiveis((int) $id)],
            'balcoes' => ['balcoes' => $this->postosRepo->balcoes((int) $id), 'servicos' => $this->postosRepo->servicosActivos((int) $id)],
            'vagas' => ['hoje' => $hoje = $this->gerador->hoje((int) $id)->format('Y-m-d'), 'resumo' => $this->vagas->resumo((int) $id, $hoje)],
            'painel', 'aparelho' => ['temEndereco' => $this->painel->temEndereco((int) $id, $separador)],
            'parametros' => ['parametros' => $this->parametros->listar((int) $id)],
        });
    }

    public function paginaEntidades(Request $pedido): Response
    {
        return $this->pagina('admin/entidades', t('entidade.titulo'), 'postos', ['entidades' => $this->cadastros->entidades()]);
    }

    public function servicos(Request $pedido): Response
    {
        return $this->pagina('admin/servicos/lista', t('admin.servicos'), 'servicos', [
            'pagina' => $this->servicosRepo->listar($pedido->query),
            'filtros' => $this->filtros($pedido, ['q', 'tipo', 'categoria_id', 'estado']),
            'contas' => $this->servicosRepo->contas($pedido->query),
            'categorias' => $this->categorias(),
        ]);
    }

    public function novoServico(Request $pedido): Response
    {
        return $this->pagina('admin/servicos/formulario', t('servico.novo'), 'servicos', [
            'servico' => null, 'categorias' => $this->categorias(), 'deSaude' => $this->categoriasDeSaude(), 'postos' => [],
        ]);
    }

    public function servico(Request $pedido, string $id): Response
    {
        $servico = $this->servicos->obter((int) $id);

        return $this->pagina('admin/servicos/formulario', $servico['nome'], 'servicos', [
            'servico' => $servico, 'categorias' => $this->categorias(), 'deSaude' => $this->categoriasDeSaude(), 'postos' => $this->servicosRepo->postos((int) $id),
        ]);
    }

    public function paginaCategorias(Request $pedido): Response
    {
        return $this->pagina('admin/categorias', t('categoria.titulo'), 'servicos', ['categorias' => $this->cadastros->categorias()]);
    }

    public function bloqueios(Request $pedido): Response
    {
        $postos = [];
        foreach ($this->postosRepo->activos($this->ambito()) as $id => $nome) {
            $postos[] = ['id' => $id, 'nome' => $nome, 'servicos' => $this->postosRepo->servicosActivos($id), 'balcoes' => $this->postosRepo->balcoes($id), 'medicos' => $this->postosRepo->medicos($id)];
        }

        return $this->pagina('admin/bloqueios', t('admin.bloqueios'), 'bloqueios', ['bloqueios' => $this->bloqueios->listar($this->ambito()), 'postos' => $postos]);
    }

    public function utentes(Request $pedido): Response
    {
        return $this->pagina('admin/utentes/lista', t('admin.utentes'), 'utentes', [
            'pagina' => $this->utentes->pesquisar($pedido->query, $this->ambito()),
            'contas' => $this->utentes->contas($this->ambito()),
            'filtros' => ['q' => (string) texto_ou_nulo($pedido->query['q'] ?? null), 'estado' => (string) texto_ou_nulo($pedido->query['estado'] ?? null)],
        ]);
    }

    public function utente(Request $pedido, string $id): Response
    {
        return $this->pagina('admin/utentes/ficha', t('utente.ficha'), 'utentes', [
            'u' => $this->utentes->ficha((int) $id, $this->ambito()),
            'podeBloquear' => in_array('utentes.bloquear', $this->auth->funcionario()['permissoes'] ?? [], true),
            'global' => $this->ambito()->global(),
        ]);
    }

    public function feriados(Request $pedido): Response
    {
        $ano = CadastroService::ano($pedido->query['ano'] ?? null);

        return $this->pagina('admin/feriados', t('admin.bloqueios'), 'bloqueios', [
            'ano' => $ano,
            'feriados' => $this->cadastros->feriados($ano),
            'global' => $this->ambito()->global(),
        ]);
    }

    public function configuracoes(Request $pedido): Response
    {
        return $this->pagina('admin/configuracoes', t('admin.configuracoes'), 'configuracoes', [
            'parametros' => array_column($this->parametros->listar(), null, 'chave'),
            'proprios' => $this->parametros->proprios(),
        ]);
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }

    /** @return array<int, string> */
    private function entidades(): array
    {
        return array_column($this->cadastros->entidades(), 'nome', 'id');
    }

    /** Com o tipo à frente: «Beleza: Cabelo». @return array<int, string> */
    private function categorias(): array
    {
        $nomes = [];
        foreach ($this->cadastros->categorias() as $c) {
            $nomes[(int) $c['id']] = t("tipo.{$c['tipo']}") . ': ' . $c['nome'];
        }
        asort($nomes);

        return $nomes;
    }

    /** @return list<int> as categorias cujos serviços se podem marcar com médico */
    private function categoriasDeSaude(): array
    {
        return array_map(intval(...), array_column(array_filter($this->cadastros->categorias(), static fn (array $c): bool => de_saude($c['tipo'])), 'id'));
    }

    /**
     * @param list<string> $nomes
     * @return array<string, string>
     */
    private function filtros(Request $pedido, array $nomes): array
    {
        $filtros = [];
        foreach ($nomes as $nome) {
            $filtros[$nome] = texto_ou_nulo($pedido->query[$nome] ?? null) ?? '';
        }

        return $filtros;
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $view, string $titulo, string $modulo, array $dados): Response
    {
        return Response::html($this->view->pagina($view, ['titulo' => $titulo, 'activo' => $modulo] + $dados, 'admin'));
    }
}
