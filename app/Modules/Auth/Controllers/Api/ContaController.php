<?php

declare(strict_types=1);

namespace App\Modules\Auth\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Auth\Services\ContaService;

final class ContaController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly ContaService $contas,
        private readonly Validator $validator,
    ) {
    }

    public function registo(Request $pedido): Response
    {
        $this->contas->registar($pedido->corpo, $pedido->ip);

        return Response::sucesso(null, 201);
    }

    /** Confirma os campos de uma etapa do registo, sem criar nada. */
    public function etapaRegisto(Request $pedido): Response
    {
        $this->contas->validarEtapa($pedido->corpo, $pedido->ip);

        return Response::sucesso(null);
    }

    public function verificarEmail(Request $pedido): Response
    {
        $dados = $this->validator->validar($pedido->corpo, ['token' => 'obrigatorio|texto']);
        $this->contas->verificarEmail($dados['token']);

        return Response::sucesso(null);
    }

    public function reenviarVerificacao(Request $pedido): Response
    {
        $this->contas->reenviarVerificacao($this->email($pedido));

        return Response::sucesso(null);
    }

    public function login(Request $pedido): Response
    {
        $dados = $this->validator->validar($pedido->corpo, [
            'email' => 'obrigatorio|email',
            'senha' => 'obrigatorio|texto|max:200',
        ]);
        $id = $this->contas->autenticar($dados['email'], $dados['senha'], $pedido->ip);
        $this->auth->entrar('UTENTE', $id, filter_var($pedido->corpo['lembrar'] ?? false, FILTER_VALIDATE_BOOL));

        return Response::sucesso(null);
    }

    public function logout(Request $pedido): Response
    {
        $this->auth->utente();
        $this->auth->sair();

        return Response::sucesso(null);
    }

    public function recuperarSenha(Request $pedido): Response
    {
        $this->contas->pedirNovaSenha($this->email($pedido), $pedido->ip);

        return Response::sucesso(null);
    }

    public function redefinirSenha(Request $pedido): Response
    {
        $this->contas->redefinirSenha($pedido->corpo);

        return Response::sucesso(null);
    }

    public function perfil(Request $pedido): Response
    {
        return Response::sucesso(array_diff_key($this->utente(), ['sessao_id' => 1, 'estado' => 1]));
    }

    public function actualizarPerfil(Request $pedido): Response
    {
        $this->contas->actualizarPerfil($this->utente(), $pedido->corpo);

        return Response::sucesso(null);
    }

    public function mudarSenha(Request $pedido): Response
    {
        $this->contas->mudarSenha((int) $this->utente()['id'], (int) $this->auth->sessaoId(), $pedido->corpo);

        return Response::sucesso(null);
    }

    public function eliminar(Request $pedido): Response
    {
        $this->contas->eliminar((int) $this->utente()['id'], $pedido->corpo);
        $this->auth->sair();

        return Response::sucesso(['seguinte' => url()]);
    }

    public function enviarOtp(Request $pedido): Response
    {
        $this->contas->enviarOtp($this->utente());

        return Response::sucesso(null);
    }

    public function validarOtp(Request $pedido): Response
    {
        $dados = $this->validator->validar($pedido->corpo, ['codigo' => 'obrigatorio|texto|max:10']);
        $this->contas->validarOtp((int) $this->utente()['id'], $dados['codigo']);

        return Response::sucesso(null);
    }

    public function terminarSessao(Request $pedido, string $id): Response
    {
        $this->contas->terminarSessao((int) $this->utente()['id'], (int) $id);

        return Response::sucesso(null);
    }

    private function email(Request $pedido): string
    {
        return $this->validator->validar($pedido->corpo, ['email' => 'obrigatorio|email'])['email'];
    }

    /** @return array<string, mixed> a rota passa sempre por ExigirUtente */
    private function utente(): array
    {
        return $this->auth->utente() ?? [];
    }
}
