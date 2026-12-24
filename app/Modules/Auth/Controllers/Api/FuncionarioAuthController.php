<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Auth\Services\FuncionarioAuthService;
use App\Modules\Auth\Services\LoginPendente;
use App\Shared\Exceptions\ErroDominio;

final class FuncionarioAuthController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly FuncionarioAuthService $servico,
        private readonly LoginPendente $pendente,
        private readonly Validator $validator,
    ) {
    }

    public function login(Request $pedido): Response
    {
        $dados = $this->validator->validar($pedido->corpo, [
            'email' => 'obrigatorio|email',
            'senha' => 'obrigatorio|texto|max:200',
        ]);
        $conta = $this->servico->conferirSenha($dados['email'], $dados['senha'], $pedido->ip);

        if ($conta['dois_fatores']) {
            $this->pendente->guardar($conta['id']);

            return Response::sucesso(['seguinte' => url('admin/codigo')]);
        }

        return $this->iniciar($conta['id']);
    }

    public function codigo(Request $pedido): Response
    {
        $id = $this->pendente->funcionario() ?? throw new ErroDominio('NAO_AUTENTICADO', t('erro.401'), 401);
        $dados = $this->validator->validar($pedido->corpo, ['codigo' => 'obrigatorio|texto|max:10']);
        $this->servico->conferirCodigo($id, $dados['codigo'], $this->pendente->segredo());

        return $this->iniciar($id);
    }

    public function mudarSenha(Request $pedido): Response
    {
        $this->servico->mudarSenha((int) ($this->auth->funcionario()['id'] ?? 0), (int) $this->auth->sessaoId(), $pedido->corpo);

        return Response::sucesso(null);
    }

    private function iniciar(int $id): Response
    {
        $this->servico->entrou($id);
        $this->auth->entrar('FUNCIONARIO', $id);

        return Response::sucesso(null);
    }
}
