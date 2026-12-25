<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Web;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Admin\Services\FuncionarioService;
use App\Modules\Admin\Services\PerfilService;
use App\Shared\Ambito;

/** Páginas de funcionários e de perfis. Toda a escrita passa pela API. */
final class EquipaPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly FuncionarioService $funcionarios,
        private readonly PerfilService $perfis,
        private readonly PostoRepository $postos,
    ) {
    }

    public function lista(Request $pedido): Response
    {
        $filtros = [];
        foreach (['q', 'perfil_id', 'posto_id', 'estado'] as $nome) {
            $filtros[$nome] = texto_ou_nulo($pedido->query[$nome] ?? null) ?? '';
        }
        $global = Ambito::de($this->actor())->global();

        return $this->pagina('admin/funcionarios/lista', t('admin.funcionarios'), 'funcionarios', [
            'pagina' => $this->funcionarios->listar($pedido->query, $this->actor()),
            'contas' => $this->funcionarios->contas($pedido->query, $this->actor()),
            'filtros' => $filtros,
            'perfis' => array_column(array_filter($this->perfis->listar(), static fn (array $p): bool => $global || $p['ambito'] === 'POSTO'), 'nome', 'id'),
            'postos' => $this->postos->todos(Ambito::de($this->actor())),
        ]);
    }

    public function novo(Request $pedido): Response
    {
        return $this->formulario(null, t('funcionario.novo'));
    }

    public function funcionario(Request $pedido, string $id): Response
    {
        $f = $this->funcionarios->obter((int) $id, $this->actor());

        return isset($pedido->query['criado'])
            ? $this->pagina('admin/funcionarios/criado', t('funcionario.criado_titulo'), 'funcionarios', ['f' => $f, 'postos' => $this->postos->todos(Ambito::de($this->actor()))])
            : $this->formulario($f, $f['nome']);
    }

    public function perfis(Request $pedido): Response
    {
        $perfis = $this->perfis->listar();
        $ids = array_column($perfis, 'id');
        $pedidoId = (int) texto_ou_nulo($pedido->query['perfil'] ?? null);
        // Sem escolha, abre o primeiro que se pode alterar.
        $primeiro = array_values(array_filter($perfis, fn (array $p): bool => $p['nome'] !== PerfilService::ADMINISTRADOR && $p['id'] !== (int) $this->actor()['perfil_id']))[0] ?? null;

        return $this->pagina('admin/perfis', t('perfis.titulo'), 'perfis', [
            'perfis' => $perfis,
            'grupos' => $this->perfis->grupos(),
            'aberto' => in_array($pedidoId, $ids, true) ? $pedidoId : ($primeiro['id'] ?? $ids[0]),
            'comparar' => ($pedido->query['vista'] ?? '') === 'comparar',
            'meu' => (int) $this->actor()['perfil_id'],
            'tenho' => $this->actor()['permissoes'],
        ]);
    }

    /** @param array<string, mixed>|null $f */
    private function formulario(?array $f, string $titulo): Response
    {
        $postos = $this->postos->todos(Ambito::de($this->actor()));
        // Quem também trabalha noutro posto só pode ser visto: mostra-os todos.
        foreach ($f['postos'] ?? [] as $id) {
            $postos[$id] ??= $this->postos->porId($id, Ambito::de(['ambito' => 'GLOBAL']))['nome'] ?? '';
        }
        $balcoes = [];
        foreach (array_keys($postos) as $id) {
            $balcoes[$id] = array_filter($this->postos->balcoes($id), static fn (array $b): bool => (int) $b['activo'] === 1 || in_array((int) $b['id'], $f['balcoes'] ?? [], true));
        }

        return $this->pagina('admin/funcionarios/formulario', $titulo, 'funcionarios', [
            'f' => $f, 'perfis' => $this->funcionarios->perfisPossiveis($this->actor()), 'postos' => $postos, 'balcoes' => $balcoes,
            'proprio' => $f !== null && (int) $f['id'] === (int) $this->actor()['id'],
        ]);
    }

    /** @return array<string, mixed> */
    private function actor(): array
    {
        return $this->auth->funcionario() ?? [];
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $view, string $titulo, string $modulo, array $dados): Response
    {
        return Response::html($this->view->pagina($view, ['titulo' => $titulo, 'activo' => $modulo] + $dados, 'admin'));
    }
}
