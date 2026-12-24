<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Web;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Admin\Services\ProfissionalService;
use App\Shared\Ambito;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Fotografia;

/** Páginas dos médicos. Toda a escrita passa pela API. */
final class ProfissionalPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly ProfissionalService $medicos,
        private readonly PostoRepository $postos,
    ) {
    }

    public function lista(Request $pedido): Response
    {
        $filtros = [];
        foreach (['q', 'servico_id', 'posto_id', 'estado'] as $nome) {
            $filtros[$nome] = texto_ou_nulo($pedido->query[$nome] ?? null) ?? '';
        }

        return $this->pagina('lista', t('admin.medicos'), [
            'pagina' => $this->medicos->listar($pedido->query, $this->ambito()),
            'contas' => $this->medicos->contas($pedido->query, $this->ambito()),
            'filtros' => $filtros,
            'servicos' => $this->medicos->servicos(),
            'postos' => $this->postos->activos($this->ambito(), true),
        ]);
    }

    public function novo(Request $pedido): Response
    {
        return $this->formulario(null);
    }

    public function medico(Request $pedido, string $id): Response
    {
        return $this->formulario($this->medicos->obter((int) $id, $this->ambito()));
    }

    public function horario(Request $pedido, string $id): Response
    {
        $medico = $this->medicos->obter((int) $id, $this->ambito());
        $postos = $this->postos->activos($this->ambito(), true);
        $posto = (int) texto_ou_nulo($pedido->query['posto_id'] ?? null);
        if (!isset($postos[$posto])) {
            $posto = (int) (array_key_first(array_intersect_key($postos, $medico['horas'])) ?? array_key_first($postos));
        }

        return $this->pagina('horario', $medico['nome'], [
            'm' => $medico,
            'criado' => isset($pedido->query['criado']),
            'postos' => $postos,
            'posto' => $posto,
            'horario' => $this->medicos->horario((int) $id, $posto),
            'aberto' => $this->postos->horario($posto),
        ]);
    }

    /** Pública: os pacientes vêem-na ao escolher. O nome muda com a imagem, por isso pode ficar em cache. */
    public function fotografia(Request $pedido, string $nome): Response
    {
        return new Response(Fotografia::ler($nome) ?? throw new NaoEncontrado(), 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    /** @param array<string, mixed>|null $m */
    private function formulario(?array $m): Response
    {
        return $this->pagina('formulario', $m['nome'] ?? t('medico.novo'), [
            'm' => $m,
            'servicos' => $this->medicos->servicos(),
            'contas' => $this->medicos->contasLivres($this->ambito(), $m === null ? null : (int) $m['id']),
        ]);
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $view, string $titulo, array $dados): Response
    {
        return Response::html($this->view->pagina("admin/medicos/{$view}", ['titulo' => $titulo, 'activo' => 'medicos'] + $dados, 'admin'));
    }
}
