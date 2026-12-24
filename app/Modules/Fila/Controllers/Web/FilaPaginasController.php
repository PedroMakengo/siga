<?php

declare(strict_types=1);

namespace App\Modules\Fila\Controllers\Web;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Fila\Services\AparelhoService;
use App\Modules\Fila\Services\BalcaoService;
use App\Modules\Fila\Services\PainelService;
use App\Modules\Fila\Services\SenhaService;
use App\Shared\Ambito;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

/** Recepção, balcão, aparelho de senhas, painel da TV e acompanhamento da senha. */
final class FilaPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly PostoRepository $postos,
        private readonly SenhaService $senhas,
        private readonly BalcaoService $balcao,
        private readonly PainelService $painel,
        private readonly Config $config,
        private readonly FuncionarioRepository $funcionarios,
        private readonly AparelhoService $aparelho,
        private readonly FilaRepository $fila,
    ) {
    }

    public function recepcao(Request $pedido): Response
    {
        $ambito = $this->ambito();
        $postos = $this->postos->activos($ambito);
        $posto = (int) ($pedido->query['posto_id'] ?? 0);
        $posto = isset($postos[$posto]) ? $posto : (int) array_key_first($postos);

        return $this->pagina('admin/fila/recepcao', 'admin.recepcao', 'admin', [
            'activo' => 'recepcao',
            'postos' => $postos,
            'posto' => $posto,
            'codigo' => (string) texto_ou_nulo($pedido->query['codigo'] ?? null),
            'estado' => $posto === 0 ? null : $this->senhas->recepcao($posto, $ambito) + ['aparelho' => $this->aparelho->sinal($posto)],
            'presencial' => in_array('fila.walkin', $this->auth->funcionario()['permissoes'] ?? [], true),
        ]);
    }

    public function balcao(Request $pedido): Response
    {
        $balcoes = [];
        $eu = (int) ($this->auth->funcionario()['id'] ?? 0);
        $permitidos = $this->funcionarios->balcoes($eu);
        foreach ($this->postos->activos($this->ambito()) as $id => $nome) {
            $balcoes[$nome] = array_values(array_filter($this->postos->balcoes($id), static fn (array $b): bool => (int) $b['activo'] === 1 && $b['servicos'] !== [] && ($permitidos === [] || in_array((int) $b['id'], $permitidos, true))));
        }

        return $this->pagina('admin/fila/balcao', 'admin.balcao', 'admin', [
            'activo' => 'balcao',
            'balcoes' => array_filter($balcoes),
            'ocupados' => $this->fila->ocupados($eu),
            'estado' => $this->balcao->estado($eu),
        ]);
    }

    public function painel(Request $pedido, string $codigo): Response
    {
        $posto = $this->painel->posto($codigo, $pedido->query['token'] ?? null);

        // O endereço tem o token: não pode seguir para outro sítio nem ficar guardado.
        return $this->pagina('fila/painel', 'painel.titulo', null, [
            'posto' => $posto,
            'token' => (string) $pedido->query['token'],
            'qr' => (new SvgWriter())->write(new QrCode((string) $this->config->get('app.url'), size: 240, margin: 4))->getDataUri(),
        ])
            ->comCabecalhos(['Cache-Control' => 'no-store']);
    }

    public function aparelho(Request $pedido, string $codigo): Response
    {
        $posto = $this->aparelho->posto($codigo, $pedido->query['token'] ?? null);

        return $this->pagina('fila/aparelho', 'aparelho.titulo', null, [
            'posto' => $posto,
            'token' => (string) $pedido->query['token'],
            'imprimir' => marcado($pedido->query['imprimir'] ?? null),
            'servicos' => $this->aparelho->estado($posto)['servicos'],
        ])->comCabecalhos(['Cache-Control' => 'no-store']);
    }

    public function acompanhar(Request $pedido, string $token): Response
    {
        $senha = $this->painel->acompanhar($token);
        usar_palavras($this->fila->porToken($token)['posto_tipo'] ?? null);

        return $this->pagina('fila/acompanhar', 'senha.titulo', 'utente', ['token' => $token, 'senha' => $senha])
            ->comCabecalhos(['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $view, string $titulo, ?string $layout, array $dados): Response
    {
        return Response::html($this->view->pagina($view, ['titulo' => t($titulo)] + $dados, $layout));
    }
}
