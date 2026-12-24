<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Metricas\Services\Filtro;
use App\Modules\Metricas\Services\Indicadores;
use App\Modules\Metricas\Services\MetricasService;
use App\Modules\Metricas\Services\TempoRealService;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;

/** Métricas do backoffice (SDD 06 §6.7). */
final class MetricasController
{
    public function __construct(private readonly Auth $auth, private readonly MetricasService $metricas, private readonly TempoRealService $tempoReal, private readonly PostoRepository $postos)
    {
    }

    public function resumo(Request $pedido): Response
    {
        $filtro = $this->filtro($pedido);

        return Response::sucesso(['de' => $filtro->de, 'ate' => $filtro->ate, 'indicadores' => $this->metricas->resumo($filtro)]);
    }

    public function series(Request $pedido): Response
    {
        $indicador = $pedido->query['indicador'] ?? null;
        if (!is_string($indicador) || !isset(Indicadores::LISTA[$indicador])) {
            throw new ErroValidacao(['indicador' => [t('validacao.em')]]);
        }
        $agrupar = $pedido->query['agrupar'] ?? 'dia';
        $pontos = [];
        foreach ($this->metricas->series($this->filtro($pedido), is_string($agrupar) ? $agrupar : '') as $data => $linha) {
            $pontos[] = ['data' => $data, 'valor' => $linha['kpi'][$indicador]];
        }

        return Response::sucesso($pontos);
    }

    public function ranking(Request $pedido): Response
    {
        $por = $pedido->query['por'] ?? 'posto';
        if (!in_array($por, ['funcionario', 'medico'], true)) {
            return Response::sucesso($this->metricas->ranking($this->filtro($pedido), is_string($por) ? $por : ''));
        }
        if (!in_array('funcionarios.gerir', $this->auth->funcionario()['permissoes'] ?? [], true)) {
            throw new ErroDominio('SEM_PERMISSAO', t('erro.403'), 403);
        }

        return Response::sucesso($por === 'medico' ? $this->metricas->medicos($this->filtro($pedido)) : $this->metricas->funcionarios($this->filtro($pedido)));
    }

    public function tempoReal(Request $pedido): Response
    {
        $postos = $this->postos->activos($this->ambito());
        $escolhido = texto_ou_nulo($pedido->query['posto_id'] ?? null);
        if ($escolhido !== null) {
            $postos = isset($postos[$escolhido]) ? [(int) $escolhido => $postos[$escolhido]] : throw new NaoEncontrado();
        }

        return Response::seMudou($pedido, $this->tempoReal->hoje($postos));
    }

    private function filtro(Request $pedido): Filtro
    {
        return Filtro::ler($pedido->query, $this->ambito());
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }
}
