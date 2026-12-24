<?php

declare(strict_types=1);

namespace App\Modules\Disponibilidade\Controllers\Api;

use App\Core\Auth;
use App\Core\Limitador;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Metricas\Services\ProcuraService;

final class DisponibilidadeController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Limitador $limitador,
        private readonly Validator $validator,
        private readonly DisponibilidadeService $disponibilidade,
        private readonly Session $sessao,
        private readonly ProcuraService $procura,
    ) {
    }

    public function dias(Request $pedido): Response
    {
        $dados = $this->validar($pedido, ['mes' => 'obrigatorio|mes', 'marcacao_id' => 'inteiro', 'medico_id' => 'inteiro']);

        [$posto, $servico] = [(int) $dados['posto_id'], (int) $dados['servico_id']];
        $medico = $dados['medico_id'] === null ? null : (int) $dados['medico_id'];
        $resposta = $this->disponibilidade->dias((int) ($this->auth->utente()['id'] ?? 0), $posto, $servico, $dados['mes'], (int) $dados['marcacao_id'], $medico);
        if ($medico === null) { // outro médico ainda pode ter lugar
            $this->contarProcura($posto, $servico, array_column($resposta['dias'], 'estado'));
        }

        return Response::sucesso($resposta);
    }

    /** K14: não havia nenhum dia livre no mês. Uma vez por sessão e por dia, para quem volta a abrir o calendário não contar a dobrar. @param list<string> $estados */
    private function contarProcura(int $posto, int $servico, array $estados): void
    {
        $chave = date('Y-m-d') . "|{$posto}|{$servico}";
        $vistas = (array) $this->sessao->get('_sem_vagas', []);
        if (in_array('esgotado', $estados, true) && !in_array('disponivel', $estados, true) && !in_array($chave, $vistas, true)) {
            $this->sessao->definir('_sem_vagas', [...array_slice($vistas, -20), $chave]);
            $this->procura->semVagas($posto, $servico);
        }
    }

    public function horas(Request $pedido): Response
    {
        $dados = $this->validar($pedido, ['data' => 'obrigatorio|data', 'medico_id' => 'inteiro']);

        return Response::sucesso(['horas' => $this->disponibilidade->horas((int) $dados['posto_id'], (int) $dados['servico_id'], $dados['data'], $dados['medico_id'] === null ? null : (int) $dados['medico_id'])]);
    }

    /**
     * @param array<string, string> $regras
     * @return array<string, mixed>
     */
    private function validar(Request $pedido, array $regras): array
    {
        $this->limitador->contar('disponibilidade', session_id() ?: $pedido->ip);

        return $this->validator->validar($pedido->query, ['posto_id' => 'obrigatorio|inteiro', 'servico_id' => 'obrigatorio|inteiro'] + $regras);
    }
}
