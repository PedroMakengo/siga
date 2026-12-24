<?php

declare(strict_types=1);

namespace App\Modules\Admin\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Admin\Services\BloqueioService;
use App\Modules\Admin\Services\PostoService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroValidacao;
use DateTimeImmutable;

/** Bloqueios e geração de vagas à mão. */
final class BloqueioController
{
    private const MAXIMO_DIAS = 92;

    public function __construct(
        private readonly Auth $auth,
        private readonly Validator $validator,
        private readonly BloqueioService $bloqueios,
        private readonly PostoService $postos,
        private readonly GeradorVagas $gerador,
    ) {
    }

    public function listar(Request $pedido): Response
    {
        return Response::sucesso($this->bloqueios->listar($this->ambito()));
    }

    public function criar(Request $pedido): Response
    {
        $feito = $this->bloqueios->criar($pedido->corpo, $this->ambito(), $this->autor());
        $aviso = $feito['canceladas'] + $feito['movidas'] === 0 ? [] : ['aviso' => t('bloqueio.feito', $feito)];

        return Response::sucesso($feito + $aviso, 201);
    }

    /** Pré-visualização: não grava nada. */
    public function impacto(Request $pedido): Response
    {
        return Response::sucesso($this->bloqueios->impacto($pedido->query, $this->ambito(), $this->autor()));
    }

    public function apagar(Request $pedido, string $id): Response
    {
        $this->bloqueios->apagar((int) $id, $this->ambito());

        return Response::sucesso(null);
    }

    /** Com `simular`, só conta o que ia mudar. */
    public function gerarVagas(Request $pedido): Response
    {
        $dados = $this->validator->validar($pedido->corpo, [
            'posto_id' => 'obrigatorio|inteiro', 'de' => 'obrigatorio|data', 'ate' => 'obrigatorio|data',
        ]);
        $posto = $this->postos->obter((int) $dados['posto_id'], $this->ambito());
        if ($dados['de'] < $this->gerador->hoje((int) $posto['id'])->format('Y-m-d')) {
            throw new ErroValidacao(['de' => [t('vagas.passado')]]);
        }
        $dias = (new DateTimeImmutable($dados['de']))->diff(new DateTimeImmutable($dados['ate']));
        if ($dias->invert === 1 || $dias->days >= self::MAXIMO_DIAS) {
            throw new ErroValidacao(['ate' => [t('vagas.periodo', ['maximo' => self::MAXIMO_DIAS])]]);
        }

        return Response::sucesso($this->gerador->gerar((int) $posto['id'], $dados['de'], $dados['ate'], null, marcado($pedido->corpo['simular'] ?? null)));
    }

    private function autor(): int
    {
        return (int) ($this->auth->funcionario()['id'] ?? 0);
    }

    private function ambito(): Ambito
    {
        return Ambito::de($this->auth->funcionario());
    }
}
