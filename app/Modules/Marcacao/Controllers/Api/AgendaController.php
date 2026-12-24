<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Controllers\Api;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Marcacao\Services\AgendaService;
use App\Modules\Marcacao\Services\MarcacaoNoPostoService;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Formatos;

/** Agenda do posto (SDD 06 §6.5). */
final class AgendaController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Validator $validator,
        private readonly AgendaService $agenda,
        private readonly MarcacaoService $marcacoes,
        private readonly DisponibilidadeService $disponibilidade,
        private readonly MarcacaoNoPostoService $novas,
    ) {
    }

    public function dia(Request $pedido): Response
    {
        $pagina = $this->agenda->dia($this->agenda->filtros($pedido->query, $this->actor()), $this->actor(), $pedido->query['pagina'] ?? 1);

        return Response::sucesso(array_map(static fn (array $m): array => ['documento' => Formatos::documentoOculto($m['documento']), 'hora' => substr($m['hora'], 0, 5)] + $m, $pagina->linhas), 200, $pagina->meta());
    }

    public function semana(Request $pedido): Response
    {
        return Response::sucesso($this->agenda->semana($this->agenda->filtros($pedido->query, $this->actor()), $this->actor()));
    }

    public function cancelar(Request $pedido, string $id): Response
    {
        $this->agenda->obter((int) $id, $this->actor());
        $dados = $this->validator->validar($pedido->corpo, ['pedido_por' => 'obrigatorio|em:UTENTE,POSTO', 'motivo' => 'obrigatorio|texto|min:3|max:255']);
        $this->marcacoes->cancelarNoPosto((int) $id, $dados['pedido_por'], $dados['motivo']);

        return Response::sucesso(null);
    }

    public function dias(Request $pedido, string $id): Response
    {
        $m = $this->agenda->obter((int) $id, $this->actor());
        $dados = $this->validator->validar($pedido->query, ['mes' => 'obrigatorio|mes', 'medico_id' => 'inteiro']);

        return Response::sucesso($this->disponibilidade->dias((int) $m['utente_id'], (int) $m['posto_id'], (int) $m['servico_id'], $dados['mes'], (int) $id, self::medico($dados)));
    }

    public function horas(Request $pedido, string $id): Response
    {
        $m = $this->agenda->obter((int) $id, $this->actor());
        $dados = $this->validator->validar($pedido->query, ['data' => 'obrigatorio|data', 'medico_id' => 'inteiro']);

        return Response::sucesso(['horas' => $this->disponibilidade->horas((int) $m['posto_id'], (int) $m['servico_id'], $dados['data'], self::medico($dados))]);
    }

    public function reagendar(Request $pedido, string $id): Response
    {
        $m = $this->agenda->obter((int) $id, $this->actor());
        $vaga = (int) $this->validator->validar($pedido->corpo, ['vaga_id' => 'obrigatorio|inteiro'])['vaga_id'];
        $this->marcacoes->reagendarNoPosto((int) $m['utente_id'], (int) $id, $vaga);

        return Response::sucesso(['seguinte' => url("admin/agenda/{$id}") . '?feito=reagendada']);
    }

    /** Sem conta, `utente` vem a null e a página mostra o formulário para a criar. */
    public function identificar(Request $pedido): Response
    {
        $utente = $this->novas->identificar($pedido->corpo, $this->actor());

        return Response::sucesso(['utente' => $utente] + ($utente === null ? [] : ['seguinte' => self::nova($pedido, $utente)]));
    }

    public function criarConta(Request $pedido): Response
    {
        $utente = $this->novas->criarConta($pedido->corpo, $this->actor());

        return Response::sucesso(['utente' => $utente, 'seguinte' => self::nova($pedido, $utente, ['criada' => 1])], 201);
    }

    public function acrescentarEmail(Request $pedido): Response
    {
        $this->novas->acrescentarEmail(texto_ou_nulo($pedido->corpo['utente'] ?? null) ?? '', $pedido->corpo, $this->actor());

        return Response::sucesso(null);
    }

    public function criarDependente(Request $pedido): Response
    {
        return Response::sucesso(['id' => $this->novas->criarDependente(texto_ou_nulo($pedido->corpo['utente'] ?? null) ?? '', $pedido->corpo, $this->actor())], 201);
    }

    /** POST, porque cada leitura fica registada. */
    public function observacoes(Request $pedido, string $id): Response
    {
        return Response::sucesso(['observacoes' => $this->agenda->observacoes((int) $id, $this->actor())]);
    }

    public function diasNova(Request $pedido): Response
    {
        [$utente, $posto, $servico] = $this->pedidoNova($pedido);
        $dados = $this->validator->validar($pedido->query, ['mes' => 'obrigatorio|mes', 'medico_id' => 'inteiro']);

        return Response::sucesso($this->disponibilidade->dias($utente, $posto, $servico, $dados['mes'], 0, self::medico($dados)));
    }

    public function horasNova(Request $pedido): Response
    {
        [, $posto, $servico] = $this->pedidoNova($pedido);
        $dados = $this->validator->validar($pedido->query, ['data' => 'obrigatorio|data', 'medico_id' => 'inteiro']);

        return Response::sucesso(['horas' => $this->disponibilidade->horas($posto, $servico, $dados['data'], self::medico($dados))]);
    }

    public function marcar(Request $pedido): Response
    {
        $dados = $this->validator->validar($pedido->corpo, ['utente' => 'obrigatorio|texto', 'vaga_id' => 'obrigatorio|inteiro',
            'origem' => 'obrigatorio|em:' . implode(',', MarcacaoNoPostoService::ORIGENS), 'observacoes' => 'texto|max:500', 'dependente_id' => 'inteiro']);
        $id = $this->novas->marcar($dados['utente'], (int) $dados['vaga_id'], $dados['origem'], $dados['observacoes'], $pedido->chaveIdempotente(), $this->actor(),
            $dados['dependente_id'] === null ? null : (int) $dados['dependente_id'], marcado($pedido->corpo['consente_saude'] ?? null));

        return Response::sucesso(['id' => $id, 'seguinte' => url("admin/agenda/{$id}") . '?feito=marcada'], 201);
    }

    /** @param array<string, mixed> $dados @return int|null null = qualquer um */
    private static function medico(array $dados): ?int
    {
        return $dados['medico_id'] === null ? null : (int) $dados['medico_id'];
    }

    /** @return array{int, int, int} utente, posto e serviço */
    private function pedidoNova(Request $pedido): array
    {
        $dados = $this->validator->validar($pedido->query, ['utente' => 'obrigatorio|texto', 'posto_id' => 'obrigatorio|inteiro', 'servico_id' => 'obrigatorio|inteiro']);
        [$posto, $servico] = [(int) $dados['posto_id'], (int) $dados['servico_id']];
        $this->novas->exigirAcesso($posto, $servico, $this->actor());

        return [(int) $this->novas->utente($dados['utente'], $this->actor())['id'], $posto, $servico];
    }

    /** @param array<string, int> $mais */
    private static function nova(Request $pedido, string $utente, array $mais = []): string
    {
        return url('admin/agenda/nova') . '?' . http_build_query(['posto_id' => texto_ou_nulo($pedido->corpo['posto_id'] ?? null), 'utente' => $utente] + $mais);
    }

    /** @return array<string, mixed> */
    private function actor(): array
    {
        return $this->auth->funcionario() ?? [];
    }
}
