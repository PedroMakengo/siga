<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Controllers\Web;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Metricas\Services\Filtro;
use App\Modules\Metricas\Services\MetricasService;
use App\Modules\Metricas\Services\TempoRealService;
use App\Modules\Relatorios\Services\ExportacaoService;
use App\Modules\Relatorios\Services\RelatorioService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroValidacao;

/** Dashboards e relatórios (SDD 10 §10.2 e §10.4). */
final class MetricasPaginasController
{
    public function __construct(
        private readonly View $view,
        private readonly Auth $auth,
        private readonly MetricasService $metricas,
        private readonly TempoRealService $tempoReal,
        private readonly PostoRepository $postos,
        private readonly ExportacaoService $exportacoes,
    ) {
    }

    /** Página inicial do backoffice. Quem trabalha na recepção ou ao balcão vai directamente para o seu ecrã. */
    public function inicio(Request $pedido): Response
    {
        if (!$this->pode('dashboard.ver')) {
            foreach (['fila.checkin' => 'recepcao', 'fila.atender' => 'balcao', 'agenda.ver' => 'agenda'] as $permissao => $modulo) {
                if ($this->pode($permissao)) {
                    return Response::redireccionar(url("admin/{$modulo}"));
                }
            }

            return $this->pagina('admin/inicio', 'admin.inicio', 'inicio', ['funcionario' => $this->auth->funcionario()]);
        }
        $ambito = $this->ambito();
        $postos = $this->postos->activos($ambito);
        $escolhido = texto_ou_nulo($pedido->query['posto_id'] ?? null);
        $posto = $escolhido !== null && isset($postos[$escolhido]) ? (int) $escolhido : (count($postos) === 1 ? (int) array_key_first($postos) : null);
        $semana = Filtro::ler(['de' => date('Y-m-d', strtotime('-7 days')), 'ate' => date('Y-m-d', strtotime('-1 day')), 'posto_id' => (string) $posto], $ambito);

        return $this->pagina('admin/metricas/hoje', 'metricas.hoje', 'inicio', [
            'postos' => $postos,
            'posto' => $posto,
            'hoje' => $this->tempoReal->hoje($posto === null ? $postos : [$posto => $postos[$posto]]),
            'semana' => $this->metricas->series($semana, 'dia'),
        ]);
    }

    public function periodo(Request $pedido): Response
    {
        [$filtro, $erro] = $this->filtro($pedido);
        $duracoes = $this->metricas->duracoes();

        return $this->pagina('admin/metricas/periodo', 'admin.metricas', 'metricas', $this->filtros($filtro) + [
            'erro' => $erro,
            'resumo' => $this->metricas->resumo($filtro),
            'dias' => $this->metricas->series($filtro, 'dia'),
            'semanas' => $this->metricas->series($filtro, 'semana'),
            'porHora' => $this->metricas->porHora($filtro),
            'rankingPostos' => $this->metricas->ranking($filtro, 'posto'),
            'rankingServicos' => array_map(static fn (array $s): array => $s + ['duracao' => $duracoes[$s['id']] ?? null], $this->metricas->ranking($filtro, 'servico')),
            'funcionarios' => $this->pode('funcionarios.gerir') ? $this->metricas->funcionarios($filtro) : null,
            'medicos' => $this->pode('funcionarios.gerir') ? $this->metricas->medicos($filtro) : [],
        ]);
    }

    public function rede(Request $pedido): Response
    {
        [$filtro, $erro] = $this->filtro($pedido);

        return $this->pagina('admin/metricas/rede', 'admin.metricas', 'metricas', $this->filtros($filtro) + ['erro' => $erro, 'rede' => $this->metricas->rede($filtro)]);
    }

    public function relatorios(Request $pedido): Response
    {
        $permissoes = $this->auth->funcionario()['permissoes'] ?? [];

        return $this->pagina('admin/relatorios', 'admin.relatorios', 'relatorios', [
            'tipos' => array_filter(RelatorioService::TIPOS, fn (array $t, string $tipo): bool => ($t[1] === null || in_array($t[1], $permissoes, true)) && ($tipo !== 'medicos' || $this->metricas->temMedicos()), ARRAY_FILTER_USE_BOTH),
            'postos' => $this->postos->activos($this->ambito()),
            'servicos' => $this->metricas->servicos(),
            'exportacoes' => $this->exportacoes->doFuncionario((int) ($this->auth->funcionario()['id'] ?? 0)),
            'pedido' => isset($pedido->query['pedido']),
        ]);
    }

    /** Um filtro inválido no endereço não impede de ver a página: mostra o erro e o período habitual. @return array{Filtro, ?string} */
    private function filtro(Request $pedido): array
    {
        try {
            return [Filtro::ler($pedido->query, $this->ambito()), null];
        } catch (ErroValidacao $erro) {
            return [Filtro::ler([], $this->ambito()), array_values($erro->campos)[0][0]];
        }
    }

    /** @return array<string, mixed> */
    private function filtros(Filtro $filtro): array
    {
        return ['filtro' => $filtro, 'postos' => $this->postos->activos($this->ambito()), 'servicos' => $this->metricas->servicos()];
    }

    private function pode(string $permissao): bool
    {
        return in_array($permissao, $this->auth->funcionario()['permissoes'] ?? [], true);
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }

    /** @param array<string, mixed> $dados */
    private function pagina(string $view, string $titulo, string $modulo, array $dados): Response
    {
        return Response::html($this->view->pagina($view, ['titulo' => t($titulo), 'activo' => $modulo] + $dados, 'admin'));
    }
}
