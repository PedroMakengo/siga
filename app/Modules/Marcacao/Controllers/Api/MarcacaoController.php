<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Controllers\Api;

use App\Core\Auth;
use App\Core\Limitador;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Modules\Auth\Services\ContaService;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Modules\Marcacao\Services\AvaliacaoService;
use App\Modules\Marcacao\Services\ComprovativoService;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Exceptions\ErroValidacao;

/** Marcações do utente com sessão iniciada (SDD 06 §6.4). */
final class MarcacaoController
{
    public function __construct(
        private readonly Auth $auth,
        private readonly Validator $validator,
        private readonly Limitador $limitador,
        private readonly MarcacaoService $servico,
        private readonly MarcacaoRepository $marcacoes,
        private readonly ComprovativoService $comprovativo,
        private readonly AvaliacaoService $avaliacoes,
        private readonly ContaService $contas,
    ) {
    }

    public function listar(Request $pedido): Response
    {
        $pagina = $this->marcacoes->listar(
            $this->utente(),
            ($pedido->query['estado'] ?? 'proximas') !== 'anteriores',
            null,
            $pedido->query['pagina'] ?? 1,
        );

        return Response::sucesso(array_map(fn (array $m): array => self::publica($this->servico->comPrazos($m)), $pagina->linhas), 200, $pagina->meta());
    }

    public function ver(Request $pedido, string $id): Response
    {
        $marcacao = $this->servico->ver($this->utente(), (int) $id);

        return Response::sucesso(self::publica($marcacao) + ['historico' => $this->marcacoes->linhaDoTempo((int) $id)]);
    }

    public function verificarLimite(Request $pedido): Response
    {
        $dados = $this->validator->validar($pedido->query, ['servico_id' => 'obrigatorio|inteiro', 'data' => 'data']);
        $conflito = $this->servico->verificarLimite($this->utente(), (int) $dados['servico_id'], $dados['data']);

        return Response::sucesso(['marcacao' => $conflito === null ? null : self::publica($conflito)]);
    }

    public function reservar(Request $pedido): Response
    {
        $id = $this->servico->reservar($this->utente(), $this->vaga($pedido), marcado($pedido->corpo['primeiro'] ?? null));
        $marcacao = $this->servico->ver($this->utente(), $id);

        return Response::sucesso(['marcacao_id' => $id, 'expira_em' => $marcacao['expira_em'], 'segundos' => (int) $marcacao['segundos']], 201);
    }

    public function confirmar(Request $pedido, string $id): Response
    {
        $identificacao = $erros = [];
        if (($this->auth->utente()['numero_documento'] ?? null) === null) {
            try {
                $identificacao = $this->contas->documentoNovo($pedido->corpo, $pedido->ip);
            } catch (ErroValidacao $erro) {
                $erros = $erro->campos;
            }
        }
        if (!marcado($pedido->corpo['leu_documentos'] ?? null)) {
            $erros['leu_documentos'] = [t('confirmar.leu_obrigatorio')];
        }
        if ($erros !== []) {
            throw new ErroValidacao($erros);
        }
        $dados = $this->validator->validar($pedido->corpo, ['observacoes' => 'texto|max:500', 'dependente_id' => 'inteiro', 'data_nascimento' => 'data|passado']);
        if ($dados['dependente_id'] === null) {
            $identificacao['data_nascimento'] = $dados['data_nascimento'];
        }
        $this->servico->confirmar($this->utente(), (int) $id, $dados['observacoes'], $pedido->chaveIdempotente(),
            $dados['dependente_id'] === null ? null : (int) $dados['dependente_id'], marcado($pedido->corpo['consente_saude'] ?? null), $identificacao);
        $marcacao = $this->servico->ver($this->utente(), (int) $id);

        return Response::sucesso(self::publica($marcacao) + [
            'comprovativo' => url("marcacoes/{$id}/comprovativo.pdf"),
            'qr' => $this->comprovativo->conteudoQr($marcacao['codigo']),
            'seguinte' => url("conta/marcacoes/{$id}") . '?feito=confirmada',
        ]);
    }

    public function libertarReserva(Request $pedido, string $id): Response
    {
        $this->servico->libertarReserva($this->utente(), (int) $id);

        return Response::sucesso(null);
    }

    public function cancelar(Request $pedido, string $id): Response
    {
        $dados = $this->validator->validar($pedido->corpo, ['motivo' => 'texto|max:255']);
        $this->servico->cancelar($this->utente(), (int) $id, $dados['motivo']);

        return Response::sucesso(null);
    }

    public function reagendar(Request $pedido, string $id): Response
    {
        $this->servico->reagendar($this->utente(), (int) $id, $this->vaga($pedido));

        return Response::sucesso(['seguinte' => url("conta/marcacoes/{$id}") . '?feito=reagendada']);
    }

    public function avaliar(Request $pedido, string $id): Response
    {
        $this->avaliacoes->avaliar($this->utente(), (int) $id, $pedido->corpo);

        return Response::sucesso(null, 201);
    }

    private function vaga(Request $pedido): int
    {
        $this->limitador->contar('reservar', 'utente-' . $this->utente());

        return (int) $this->validator->validar($pedido->corpo, ['vaga_id' => 'obrigatorio|inteiro'])['vaga_id'];
    }

    private function utente(): int
    {
        return (int) ($this->auth->utente()['id'] ?? 0);
    }

    /**
     * @param array<string, mixed> $m
     * @return array<string, mixed>
     */
    private static function publica(array $m): array
    {
        return [
            'id' => (int) $m['id'],
            'codigo' => $m['codigo'],
            'estado' => EstadoMarcacao::from($m['estado'])->value,
            'data' => $m['data'],
            'hora' => substr($m['hora'], 0, 5),
            'duracao_min' => (int) $m['duracao_min'],
            'servico' => ['id' => (int) $m['servico_id'], 'nome' => $m['servico'], 'documentos_necessarios' => json_decode($m['documentos_necessarios'] ?? '[]', true)],
            'posto' => ['id' => (int) $m['posto_id'], 'nome' => $m['posto'], 'morada' => $m['morada'], 'municipio' => $m['municipio'], 'provincia' => $m['provincia']],
            'observacoes' => $m['observacoes'],
            'reagendamentos' => (int) $m['reagendamentos'],
            'para' => $m['nome_snapshot'],
            'dependente_id' => $m['dependente_id'] === null ? null : (int) $m['dependente_id'],
            'pode_cancelar' => $m['pode_cancelar'],
            'pode_reagendar' => $m['pode_reagendar'],
        ];
    }
}
