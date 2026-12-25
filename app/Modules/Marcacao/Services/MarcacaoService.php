<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Services;

use App\Core\Database;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Formatos;
use App\Shared\Repetidos;
use App\Shared\SemanaIso;
use DateTimeImmutable;
use DateTimeZone;
use PDOException;

/**
 * Reservar, confirmar, cancelar e reagendar (RF-10 a RF-16).
 *
 * Tudo o que um utente faz começa por trancar a sua linha, por isso dois pedidos simultâneos da mesma pessoa correm
 * um de cada vez. O índice único `uq_limite_semanal` é a última garantia da RN-01.
 */
final class MarcacaoService
{
    /** Sem letras nem números que se confundam (0/O, 1/I/L). */
    private const LETRAS = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
    private const TENTATIVAS = 3;

    public function __construct(
        private readonly Database $db,
        private readonly MarcacaoRepository $marcacoes,
        private readonly ExpirarReservas $reservas,
        private readonly DisponibilidadeService $disponibilidade,
        private readonly ParametroService $parametros,
        private readonly AuditoriaService $auditoria,
        private readonly AvisosMarcacao $avisos,
    ) {
    }

    /**
     * RN-07: fica com a vaga durante alguns minutos. Uma reserva nova substitui a anterior.
     *
     * @param bool $primeiro RN-24: serve qualquer médico a essa hora. Se um ficar ocupado entretanto, tenta o seguinte
     */
    public function reservar(int $utente, int $vaga, bool $primeiro = false): int
    {
        $vagas = $primeiro ? $this->disponibilidade->mesmaHora($vaga) : [];
        foreach ($vagas as $uma) {
            try {
                return $this->reservarVaga($utente, $uma);
            } catch (ErroDominio $erro) {
                if ($erro->codigo !== 'VAGA_ESGOTADA') {
                    throw $erro;
                }
            }
        }

        return $vagas === [] ? $this->reservarVaga($utente, $vaga) : throw $this->esgotada();
    }

    private function reservarVaga(int $utente, int $vaga): int
    {
        $escolhida = $this->marcacoes->vaga($vaga) ?? throw $this->esgotada();
        [$posto, $servico] = [(int) $escolhida['posto_id'], (int) $escolhida['servico_id']];
        $this->reservas->expirar($posto, $servico);

        return $this->gravar(function () use ($utente, $vaga, $posto, $servico): int {
            $conta = $this->trancarConta($utente);
            $this->marcacoes->trancarConfiguracao($servico, $posto);
            $contexto = $this->disponibilidade->contexto($posto, $servico);
            $destino = $this->ocupar($contexto, $utente, $vaga, 0);

            $id = $this->marcacoes->inserirReserva([
                'codigo' => $this->codigo((string) $contexto['posto_codigo'], $destino['data']),
                'utente_id' => $utente,
                'posto_id' => $posto,
                'servico_id' => $servico,
                'nome_snapshot' => $conta['nome_completo'],
                'documento_snapshot' => $conta['numero_documento'] ?? '', // pode juntar-se ao confirmar
            ] + $destino, $this->parametros->inteiro('reserva_temporaria_min'));
            $this->marcacoes->historico($id, null, EstadoMarcacao::Reservada);

            return $id;
        });
    }

    /**
     * RF-62: marcação feita por um funcionário, já confirmada. A janela e a RN-01 mantêm-se. A verificação do email e a
     * suspensão por faltas só limitam quem marca online: aqui foi o funcionário que identificou a pessoa.
     *
     * @param 'BALCAO'|'TELEFONE' $origem
     * @param string $chave Idempotency-Key: o mesmo pedido repetido devolve a mesma marcação
     * @param int|null $dependente pessoa a cargo do utente (RF-82)
     * @param bool $consente a pessoa consentiu agora no tratamento dos dados de saúde (RF-81)
     */
    public function marcarNoPosto(int $utente, int $vaga, int $funcionario, string $origem, ?string $observacoes, string $chave, ?int $dependente = null, bool $consente = false): int
    {
        $escolhida = $this->marcacoes->vaga($vaga) ?? throw $this->esgotada();
        [$posto, $servico] = [(int) $escolhida['posto_id'], (int) $escolhida['servico_id']];
        $this->reservas->expirar($posto, $servico);

        return $this->gravar(function () use ($utente, $vaga, $funcionario, $origem, $observacoes, $chave, $posto, $servico, $dependente, $consente): int {
            $conta = $this->marcacoes->trancarUtente($utente);
            if ($conta === null || $conta['estado'] !== 'ACTIVO') {
                throw new NaoEncontrado();
            }
            $repetida = $this->marcacoes->porChave($utente, $chave);
            if ($repetida !== null) {
                return $repetida;
            }
            $this->marcacoes->trancarConfiguracao($servico, $posto);
            $contexto = $this->disponibilidade->contexto($posto, $servico);
            $destino = $this->ocupar($contexto, $utente, $vaga, 0);

            $id = $this->marcacoes->inserirConfirmada([
                'codigo' => $this->codigo((string) $contexto['posto_codigo'], $destino['data']),
                'utente_id' => $utente,
                'posto_id' => $posto,
                'servico_id' => $servico,
                'origem' => $origem,
                'criado_por_funcionario_id' => $funcionario,
                'observacoes' => $observacoes,
                'idempotency_key' => $chave,
            ] + $this->paciente($conta, $posto, $servico, $destino['data'], $dependente, $consente) + $destino);
            $this->marcacoes->historico($id, null, EstadoMarcacao::Confirmada);
            $marcacao = $this->obter($utente, $id);
            $this->auditoria->registar('marcacao.feita_no_posto', 'marcacoes', $id, null, self::resumo($marcacao) + ['origem' => $origem]);
            $this->avisos->enviar('marcacao_confirmada', $conta, $marcacao, sms: true);

            return $id;
        });
    }

    /**
     * @param string $chave Idempotency-Key: o mesmo pedido repetido não dá erro nem envia dois avisos
     * @param int|null $dependente pessoa a cargo do utente (RF-82)
     * @param bool $consente consentiu agora no tratamento dos dados de saúde (RF-81)
     * @param array<string, string|null> $identificacao tipo_documento_id, numero_documento e data_nascimento já validados, para a conta que ainda não os tem
     */
    public function confirmar(int $utente, int $id, ?string $observacoes, string $chave, ?int $dependente = null, bool $consente = false, array $identificacao = []): void
    {
        $this->gravar(function () use ($utente, $id, $observacoes, $chave, $dependente, $consente, $identificacao): void {
            $conta = $this->trancarConta($utente);
            $marcacao = $this->obter($utente, $id);
            if ($marcacao['profissional_id'] !== null) {
                // Uma reserva que acaba neste instante já não conta para quem espera pelo mesmo médico: volta a ler depois de o trancar.
                $this->marcacoes->trancarMedico((int) $marcacao['profissional_id']);
                $marcacao = $this->obter($utente, $id);
            }
            $estado = EstadoMarcacao::from($marcacao['estado']);
            if ($estado === EstadoMarcacao::Confirmada && $marcacao['idempotency_key'] === $chave) {
                return;
            }
            if ($estado === EstadoMarcacao::Expirada || ($estado === EstadoMarcacao::Reservada && (int) $marcacao['segundos'] === 0)) {
                throw new ErroDominio('RESERVA_EXPIRADA', t('marcacao.reserva_expirada'));
            }
            $this->exigirEstado($estado, EstadoMarcacao::Reservada);

            $conta = $this->identificar($conta, $identificacao);
            // O perfil pode ter mudado desde a reserva: a cópia (RN-12) é a do momento da confirmação.
            $paciente = $this->paciente($conta, (int) $marcacao['posto_id'], (int) $marcacao['servico_id'], (string) $marcacao['data'], $dependente, $consente);
            $this->marcacoes->actualizar($id, [
                'estado' => EstadoMarcacao::Confirmada->value,
                'expira_em' => null,
                'observacoes' => $observacoes,
                'idempotency_key' => $chave,
                'confirmada_em' => date('Y-m-d H:i:s'),
            ] + $paciente);
            $this->marcacoes->historico($id, EstadoMarcacao::Reservada, EstadoMarcacao::Confirmada);
            $this->auditoria->registar('marcacao.confirmada', 'marcacoes', $id, null, self::resumo($marcacao));
            $this->avisos->enviar('marcacao_confirmada', $conta, $paciente + $marcacao, sms: true);
        });
    }

    /**
     * O registo não pede o documento: junta-se à conta na primeira marcação. O que a conta já tem não se muda aqui.
     *
     * @param array<string, mixed> $conta trancada
     * @param array<string, string|null> $identificacao
     * @return array<string, mixed> a conta com o que se juntou
     */
    private function identificar(array $conta, array $identificacao): array
    {
        $novos = $conta['numero_documento'] !== null || !isset($identificacao['numero_documento']) ? []
            : ['tipo_documento_id' => (int) ($identificacao['tipo_documento_id'] ?? 0), 'numero_documento' => $identificacao['numero_documento']];
        if ($conta['data_nascimento'] === null && isset($identificacao['data_nascimento'])) {
            $novos['data_nascimento'] = $identificacao['data_nascimento'];
        }
        if ($novos !== []) {
            Repetidos::traduzir(['uq_utentes_documento' => ['numero_documento', 'registo.documento_repetido']],
                fn () => $this->db->actualizar('utentes', (int) $conta['id'], $novos));
            $this->auditoria->registarDiferencas('conta.perfil_alterado', 'utentes', (int) $conta['id'], $conta, $novos);
        }
        $conta = $novos + $conta;

        return $conta['numero_documento'] !== null ? $conta : throw new ErroValidacao(['numero_documento' => [t('validacao.obrigatorio')]]);
    }

    /**
     * Para quem é a marcação. Numa clínica exige o consentimento para os dados de saúde e a idade mínima da consulta.
     * Uma pessoa a cargo sem documento fica com o do responsável, que é quem se identifica na recepção.
     *
     * @param array<string, mixed> $conta trancada
     * @return array{nome_snapshot: string, documento_snapshot: string, dependente_id?: int|null}
     */
    private function paciente(array $conta, int $posto, int $servico, string $data, ?int $dependente, bool $consente): array
    {
        $proprio = ['nome_snapshot' => $conta['nome_completo'], 'documento_snapshot' => $conta['numero_documento']];
        if (!de_saude($this->marcacoes->tipoDoPosto($posto))) {
            return $proprio;
        }
        $pessoa = $dependente === null ? $conta : $this->marcacoes->dependente($dependente, (int) $conta['id'])
            ?? throw new ErroValidacao(['dependente_id' => [t('dependentes.desconhecido')]]);
        $minima = $this->marcacoes->idadeMinima($servico);
        if ($minima > 0 && $pessoa['data_nascimento'] === null) {
            throw new ErroValidacao(['data_nascimento' => [t('confirmar.falta_nascimento', ['n' => $minima])]]);
        }
        if ($minima > 0 && (new DateTimeImmutable($pessoa['data_nascimento']))->diff(new DateTimeImmutable($data))->y < $minima) {
            throw new ErroValidacao(['dependente_id' => [t('dependentes.idade', ['n' => $minima])]]);
        }
        if ($conta['consentiu_saude_em'] === null) {
            if (!$consente) {
                throw new ErroValidacao(['consente_saude' => [t('saude.falta')]]);
            }
            $this->db->actualizar('utentes', (int) $conta['id'], ['consentiu_saude_em' => date('Y-m-d H:i:s')]);
            $this->auditoria->registar('conta.consentimento_dado', 'utentes', (int) $conta['id']);
        }

        return $dependente === null ? $proprio + ['dependente_id' => null]
            : ['nome_snapshot' => $pessoa['nome_completo'], 'documento_snapshot' => $pessoa['numero_documento'] ?? $conta['numero_documento'], 'dependente_id' => $dependente];
    }

    /** Desiste da reserva temporária. Se já não existir, não faz nada. */
    public function libertarReserva(int $utente, int $id): void
    {
        $this->gravar(function () use ($utente, $id): void {
            $this->marcacoes->trancarUtente($utente);
            $marcacao = $this->obter($utente, $id);
            if ($marcacao['estado'] === EstadoMarcacao::Reservada->value) {
                $this->reservas->libertar($marcacao);
            }
        });
    }

    /** RN-02 e RN-03. Liberta logo a vaga e a semana. */
    public function cancelar(int $utente, int $id, ?string $motivo): void
    {
        $this->gravar(function () use ($utente, $id, $motivo): void {
            $conta = $this->marcacoes->trancarUtente($utente) ?? throw new NaoEncontrado();
            $marcacao = $this->obter($utente, $id);
            $this->exigirEstado(EstadoMarcacao::from($marcacao['estado']), EstadoMarcacao::Confirmada);
            $this->exigirPrazo($marcacao);

            $this->marcacoes->actualizar($id, ['estado' => EstadoMarcacao::Cancelada->value, 'ordem_semanal' => null, 'cancelada_por' => 'UTENTE',
                'motivo_cancelamento' => $motivo, 'cancelada_em' => date('Y-m-d H:i:s')]);
            $this->marcacoes->libertarVaga((int) $marcacao['vaga_id']);
            $this->marcacoes->historico($id, EstadoMarcacao::Confirmada, EstadoMarcacao::Cancelada);
            $this->auditoria->registar('marcacao.cancelada', 'marcacoes', $id, self::resumo($marcacao), ['por' => 'UTENTE', 'motivo' => $motivo]);
            $this->avisos->enviar('marcacao_cancelada_utente', $conta, $marcacao);
        });
    }

    /**
     * Cancelamento feito por um funcionário, sem prazo. Nunca conta como falta. O aviso ao utente depende de quem o pediu.
     *
     * @param 'UTENTE'|'POSTO' $pedidoPor
     */
    public function cancelarNoPosto(int $id, string $pedidoPor, string $motivo): void
    {
        $this->gravar(function () use ($id, $pedidoPor, $motivo): void {
            $conta = $this->marcacoes->trancarUtente((int) ($this->marcacoes->porId($id)['utente_id'] ?? 0)) ?? throw new NaoEncontrado();
            $marcacao = $this->marcacoes->porId($id) ?? throw new NaoEncontrado();
            $this->exigirEstado(EstadoMarcacao::from($marcacao['estado']), EstadoMarcacao::Confirmada);

            $this->marcacoes->actualizar($id, ['estado' => EstadoMarcacao::Cancelada->value, 'ordem_semanal' => null, 'cancelada_por' => $pedidoPor,
                'motivo_cancelamento' => $motivo, 'cancelada_em' => date('Y-m-d H:i:s')]);
            $this->marcacoes->libertarVaga((int) $marcacao['vaga_id']);
            $this->marcacoes->historico($id, EstadoMarcacao::Confirmada, EstadoMarcacao::Cancelada);
            $this->auditoria->registar('marcacao.cancelada', 'marcacoes', $id, self::resumo($marcacao), ['por' => $pedidoPor, 'motivo' => $motivo]);
            $this->avisos->enviar($pedidoPor === 'POSTO' ? 'marcacao_cancelada_posto' : 'marcacao_cancelada_utente', $conta, $marcacao, sms: $pedidoPor === 'POSTO');
        });
    }

    /** Reagendamento feito por um funcionário, que também pode ser para outro médico (RN-25). Não olha ao prazo nem gasta os reagendamentos do utente; a RN-01 e a janela mantêm-se. */
    public function reagendarNoPosto(int $utente, int $id, int $vaga): void
    {
        $this->mudar($utente, $id, $vaga, true);
    }

    /** RN-04: muda a data e a hora na mesma transacção. Mantém o código, o posto e o serviço. */
    public function reagendar(int $utente, int $id, int $vaga): void
    {
        $this->mudar($utente, $id, $vaga, false);
    }

    private function mudar(int $utente, int $id, int $vaga, bool $noPosto): void
    {
        $actual = $this->obter($utente, $id);
        [$posto, $servico] = [(int) $actual['posto_id'], (int) $actual['servico_id']];
        $escolhida = $this->marcacoes->vaga($vaga) ?? throw $this->esgotada();
        if ((int) $escolhida['posto_id'] !== $posto || (int) $escolhida['servico_id'] !== $servico) {
            throw new NaoEncontrado();
        }
        // RN-25: só a clínica troca de médico.
        if (!$noPosto && $actual['profissional_id'] !== null && (int) $escolhida['profissional_id'] !== (int) $actual['profissional_id']) {
            throw new ErroDominio('OUTRO_MEDICO', t('medico.so_a_clinica'));
        }
        $this->reservas->expirar($posto, $servico);

        $this->gravar(function () use ($utente, $id, $vaga, $posto, $servico, $noPosto): void {
            $conta = $noPosto ? $this->marcacoes->trancarUtente($utente) ?? throw new NaoEncontrado() : $this->trancarConta($utente);
            $marcacao = $this->obter($utente, $id);
            $this->exigirEstado(EstadoMarcacao::from($marcacao['estado']), EstadoMarcacao::Confirmada);
            if (!$noPosto) {
                $this->exigirPrazo($marcacao);
            }
            if (!$noPosto && (int) $marcacao['reagendamentos'] >= $this->parametros->inteiro('max_reagendamentos')) {
                throw new ErroDominio('MAX_REAGENDAMENTOS', t('marcacao.max_reagendamentos'));
            }
            if ((int) $marcacao['vaga_id'] === $vaga) {
                throw new ErroDominio('MESMA_VAGA', t('marcacao.mesma_vaga'));
            }

            $this->marcacoes->trancarConfiguracao($servico, $posto);
            $destino = $this->ocupar($this->disponibilidade->contexto($posto, $servico), $utente, $vaga, $id, (int) $marcacao['vaga_id']);
            $this->marcacoes->libertarVaga((int) $marcacao['vaga_id']);
            $this->marcacoes->actualizar($id, $destino + ['reagendamentos' => (int) $marcacao['reagendamentos'] + ($noPosto ? 0 : 1)]);
            $this->marcacoes->historico($id, EstadoMarcacao::Confirmada, EstadoMarcacao::Confirmada, "{$marcacao['data']} {$marcacao['hora']}", "{$destino['data']} {$destino['hora']}");
            $this->auditoria->registar('marcacao.reagendada', 'marcacoes', $id, self::resumo($marcacao), self::resumo($destino));
            $this->avisos->enviar('marcacao_reagendada', $conta, $this->comMedico($destino) + $marcacao, sms: true);
        });
    }

    /**
     * RN-22: o posto deixa de poder atender. Não olha a prazos nem conta como reagendamento ou falta.
     *
     * @param bool $mover tenta a vaga livre mais próxima; se não houver, cancela
     * @return array<string, mixed>|null a marcação com `destino` (data e hora, ou null se foi cancelada); null se já não estava confirmada
     */
    public function retirarPeloPosto(int $id, bool $mover): ?array
    {
        return $this->db->transaccao(function () use ($id, $mover): ?array {
            $conta = $this->marcacoes->trancarUtente((int) ($this->marcacoes->porId($id)['utente_id'] ?? 0));
            $marcacao = $this->marcacoes->porId($id);
            if ($conta === null || $marcacao === null || $marcacao['estado'] !== EstadoMarcacao::Confirmada->value) {
                return null;
            }

            $this->marcacoes->libertarVaga((int) $marcacao['vaga_id']);
            $destino = $mover ? $this->vagaMaisProxima($marcacao) : null;
            if ($destino === null) {
                $this->marcacoes->actualizar($id, ['estado' => EstadoMarcacao::Cancelada->value, 'ordem_semanal' => null, 'cancelada_por' => 'POSTO', 'cancelada_em' => date('Y-m-d H:i:s')]);
                $this->marcacoes->historico($id, EstadoMarcacao::Confirmada, EstadoMarcacao::Cancelada);
                $this->auditoria->registar('marcacao.cancelada', 'marcacoes', $id, self::resumo($marcacao), ['por' => 'POSTO']);
                $this->avisos->enviar('marcacao_cancelada_posto', $conta, $marcacao, sms: true);
            } else {
                $this->marcacoes->actualizar($id, $destino);
                $this->marcacoes->historico($id, EstadoMarcacao::Confirmada, EstadoMarcacao::Confirmada, "{$marcacao['data']} {$marcacao['hora']}", "{$destino['data']} {$destino['hora']}");
                $this->auditoria->registar('marcacao.movida', 'marcacoes', $id, self::resumo($marcacao), self::resumo($destino));
                $this->avisos->enviar('marcacao_movida_posto', $conta, $this->comMedico($destino) + $marcacao,
                    ['data_anterior' => Formatos::dia($marcacao['data']), 'hora_anterior' => substr($marcacao['hora'], 0, 5)], sms: true);
            }

            return $marcacao + ['destino' => $destino === null ? null : ['data' => $destino['data'], 'hora' => $destino['hora']]];
        });
    }

    /**
     * Ocupa a vaga livre mais próxima da hora marcada, no mesmo posto e serviço, que respeite a RN-01. Pode ser de outro médico:
     * o aviso diz qual, e o utente ainda pode desmarcar.
     *
     * @param array<string, mixed> $marcacao
     * @return array{vaga_id: int, data: string, hora: string, ano_semana: int, ordem_semanal: ?int, profissional_id: ?int}|null
     */
    private function vagaMaisProxima(array $marcacao): ?array
    {
        try {
            $contexto = $this->disponibilidade->contexto((int) $marcacao['posto_id'], (int) $marcacao['servico_id']);
        } catch (NaoEncontrado) {
            return null; // o posto já não presta este serviço
        }
        $utente = (int) $marcacao['utente_id'];
        $ordens = []; // data => ordem na semana, ou false se esse dia não serve
        foreach ($this->disponibilidade->vagasProximas($contexto, "{$marcacao['data']} {$marcacao['hora']}", (int) $marcacao['profissional_id']) as $vaga) {
            $data = $vaga['data'];
            $semana = SemanaIso::chave(new DateTimeImmutable($data));
            if (!array_key_exists($data, $ordens)) {
                try {
                    $ordens[$data] = $this->disponibilidade->conflito($utente, $contexto, $data, (int) $marcacao['id']) === null
                        ? $this->ordem($utente, $contexto, $semana, (int) $marcacao['id'])
                        : false;
                } catch (ErroDominio) {
                    $ordens[$data] = false;
                }
            }
            if ((int) $vaga['id'] === (int) $marcacao['vaga_id'] || $ordens[$data] === false) {
                continue;
            }
            $medico = $this->reservarMedico((int) $vaga['profissional_id'], (int) $vaga['id'], (int) $marcacao['id']);
            if ($medico !== false && $this->marcacoes->ocuparVaga((int) $vaga['id'])) {
                return ['vaga_id' => (int) $vaga['id'], 'data' => $data, 'hora' => $vaga['hora'], 'ano_semana' => $semana, 'ordem_semanal' => $ordens[$data], 'profissional_id' => $medico];
            }
        }

        return null;
    }

    /** @return array<string, mixed> a marcação, se for deste utente, com o que ainda se pode fazer */
    public function ver(int $utente, int $id): array
    {
        return $this->comPrazos($this->obter($utente, $id));
    }

    /**
     * @param array<string, mixed> $marcacao linha do MarcacaoRepository
     * @return array<string, mixed>
     */
    public function comPrazos(array $marcacao): array
    {
        $aTempo = $marcacao['estado'] === EstadoMarcacao::Confirmada->value && $this->dentroDoPrazo($marcacao);

        return $marcacao + [
            'pode_cancelar' => $aTempo,
            'pode_reagendar' => $aTempo && (int) $marcacao['reagendamentos'] < $this->parametros->inteiro('max_reagendamentos'),
        ];
    }

    /**
     * RF-11: a marcação que impede outra do mesmo serviço. Sem data, a próxima que o utente já tem.
     *
     * @return array<string, mixed>|null
     */
    public function verificarLimite(int $utente, int $servico, ?string $data): ?array
    {
        foreach ($this->marcacoes->futuras($utente, $servico) as $marcacao) {
            if ($data === null || SemanaIso::chave(new DateTimeImmutable($data)) === (int) $marcacao['ano_semana']) {
                return $this->comPrazos($marcacao);
            }
        }

        return null;
    }

    /**
     * Verifica a janela e o limite semanal e ocupa a vaga. A reserva temporária que o utente tiver é libertada antes.
     *
     * @param array<string, mixed> $contexto
     * @param int $excepto a própria marcação, quando se reagenda
     * @return array{vaga_id: int, data: string, hora: string, ano_semana: int, ordem_semanal: ?int, profissional_id: ?int}
     */
    private function ocupar(array $contexto, int $utente, int $vaga, int $excepto, ?int $antiga = null): array
    {
        $medico = (int) ($this->marcacoes->vaga($vaga)['profissional_id'] ?? 0);
        if ($medico !== 0) {
            $this->marcacoes->trancarMedico($medico);
        }
        $anteriores = $this->marcacoes->reservas($utente);
        $trancadas = $this->marcacoes->trancarVagas([$vaga, ...array_map(static fn (array $r): int => (int) $r['vaga_id'], $anteriores), ...($antiga === null ? [] : [$antiga])]);
        foreach ($anteriores as $reserva) {
            $this->reservas->libertar($reserva);
        }
        $destino = $trancadas[$vaga] ?? throw $this->esgotada();

        if (!$this->disponibilidade->dentroDaJanela($contexto, $destino['data'], $destino['hora'])) {
            throw new ErroDominio('FORA_DA_JANELA', t('marcacao.fora_da_janela'));
        }
        $conflito = $this->disponibilidade->conflito($utente, $contexto, $destino['data'], $excepto);
        if ($conflito !== null) {
            throw $this->limiteAtingido($utente, (int) $conflito['id']);
        }
        if (($medico !== 0 && $this->marcacoes->medicoOcupado($medico, $vaga, $excepto)) || !$this->marcacoes->ocuparVaga($vaga)) {
            throw $this->esgotada();
        }

        $semana = SemanaIso::chave(new DateTimeImmutable($destino['data']));

        return ['vaga_id' => $vaga, 'data' => $destino['data'], 'hora' => $destino['hora'], 'ano_semana' => $semana,
            'ordem_semanal' => $this->ordem($utente, $contexto, $semana, $excepto), 'profissional_id' => $medico ?: null];
    }

    /** RN-23. Tranca o médico da vaga e diz se está livre. @return int|false|null null = a vaga não tem médico */
    private function reservarMedico(int $medico, int $vaga, int $excepto): int|false|null
    {
        if ($medico === 0) {
            return null;
        }
        $this->marcacoes->trancarMedico($medico);

        return $this->marcacoes->medicoOcupado($medico, $vaga, $excepto) ? false : $medico;
    }

    /** O nome do novo médico, para o aviso. @param array<string, mixed> $destino @return array<string, mixed> */
    private function comMedico(array $destino): array
    {
        return $destino + ['medico' => $destino['profissional_id'] === null ? null : $this->marcacoes->nomeDoMedico((int) $destino['profissional_id'])];
    }

    /** @param array<string, mixed> $contexto */
    private function ordem(int $utente, array $contexto, int $semana, int $excepto): ?int
    {
        $limite = (int) $contexto['limite_semanal'];
        if ($limite === 0) {
            return null;
        }
        $livres = array_diff(range(1, $limite), $this->marcacoes->ordensUsadas($utente, (int) $contexto['servico_id'], $semana, $excepto));

        return $livres === [] ? throw new ErroDominio('LIMITE_SEMANAL_ATINGIDO', t('marcacao.limite')) : min($livres);
    }

    private function limiteAtingido(int $utente, int $conflito): ErroDominio
    {
        $m = $this->ver($utente, $conflito);

        return new ErroDominio('LIMITE_SEMANAL_ATINGIDO', t('marcacao.limite_servico', ['servico' => $m['servico']]), 409, ['marcacao_conflito' => [
            'id' => (int) $m['id'], 'codigo' => $m['codigo'], 'data' => $m['data'], 'hora' => substr($m['hora'], 0, 5), 'posto' => $m['posto'],
            'pode_cancelar' => $m['pode_cancelar'], 'pode_reagendar' => $m['pode_reagendar'],
        ]]);
    }

    /** Também quando a vaga já não existe: a configuração do posto pode ter mudado depois de o utente abrir a página. */
    private function esgotada(): ErroDominio
    {
        return new ErroDominio('VAGA_ESGOTADA', t('marcacao.vaga_esgotada'));
    }

    /** @return array<string, mixed> RN-06 e RN-11 */
    private function trancarConta(int $utente): array
    {
        $conta = $this->marcacoes->trancarUtente($utente);
        if ($conta === null || $conta['estado'] !== 'ACTIVO') {
            throw new NaoEncontrado();
        }
        if ($conta['email_verificado_em'] === null) {
            throw new ErroDominio('CONTA_NAO_VERIFICADA', t('conta.email_por_verificar', ['email' => $conta['email']]), 403);
        }
        if ($conta['suspenso_ate'] !== null && new DateTimeImmutable($conta['suspenso_ate']) > new DateTimeImmutable()) {
            throw new ErroDominio('CONTA_SUSPENSA', t('conta.suspensa', ['data' => (new DateTimeImmutable($conta['suspenso_ate']))->format('d/m/Y')]), 403);
        }

        return $conta;
    }

    /** @return array<string, mixed> */
    private function obter(int $utente, int $id): array
    {
        return $this->marcacoes->doUtente($id, $utente) ?? throw new NaoEncontrado();
    }

    private function exigirEstado(EstadoMarcacao $actual, EstadoMarcacao $esperado): void
    {
        if ($actual !== $esperado) {
            throw new ErroDominio('ESTADO_INVALIDO', t('marcacao.estado_invalido'));
        }
    }

    /** @param array<string, mixed> $marcacao */
    private function exigirPrazo(array $marcacao): void
    {
        if (!$this->dentroDoPrazo($marcacao)) {
            throw new ErroDominio('PRAZO_CANCELAMENTO_ULTRAPASSADO', t('marcacao.fora_do_prazo', ['horas' => $this->parametros->inteiro('cancelamento_min_horas')]));
        }
    }

    /** @param array<string, mixed> $marcacao */
    private function dentroDoPrazo(array $marcacao): bool
    {
        $limite = (new DateTimeImmutable("{$marcacao['data']} {$marcacao['hora']}", new DateTimeZone($marcacao['fuso_horario'])))
            ->modify('-' . $this->parametros->inteiro('cancelamento_min_horas') . ' hours');

        return new DateTimeImmutable() <= $limite;
    }

    /** LDA01-2612-7F3K: posto, ano e mês da marcação, e quatro caracteres ao acaso. */
    private function codigo(string $posto, string $data): string
    {
        do {
            $fim = '';
            for ($i = 0; $i < 4; $i++) {
                $fim .= self::LETRAS[random_int(0, strlen(self::LETRAS) - 1)];
            }
            $codigo = $posto . '-' . substr($data, 2, 2) . substr($data, 5, 2) . "-{$fim}";
        } while ($this->marcacoes->codigoExiste($codigo));

        return $codigo;
    }

    /**
     * Repete se o MySQL desfizer a transacção por impasse ou se o código sair repetido, e traduz a falha do índice da RN-01.
     *
     * @template T
     * @param callable(): T $accao
     * @return T
     */
    private function gravar(callable $accao): mixed
    {
        for ($tentativa = 1;; $tentativa++) {
            try {
                return $this->db->transaccao($accao);
            } catch (PDOException $erro) {
                $codigo = $erro->errorInfo[1] ?? null;
                if ($codigo === 1062 && str_contains($erro->getMessage(), 'uq_limite_semanal')) {
                    throw new ErroDominio('LIMITE_SEMANAL_ATINGIDO', t('marcacao.limite'));
                }
                if ($codigo === 1062 && str_contains($erro->getMessage(), 'idempotency_key')) {
                    throw new ErroDominio('ESTADO_INVALIDO', t('marcacao.estado_invalido'));
                }
                if ($tentativa === self::TENTATIVAS || !in_array($codigo, [1062, 1213], true)) {
                    throw $erro;
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $marcacao
     * @return array<string, mixed>
     */
    private static function resumo(array $marcacao): array
    {
        return array_intersect_key($marcacao, array_flip(['codigo', 'posto_id', 'servico_id', 'data', 'hora']))
            + (isset($marcacao['profissional_id']) ? ['profissional_id' => $marcacao['profissional_id']] : []);
    }
}
