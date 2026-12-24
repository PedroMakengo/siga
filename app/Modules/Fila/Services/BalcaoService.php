<?php

declare(strict_types=1);

namespace App\Modules\Fila\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Modules\Marcacao\Services\FaltaService;
use App\Shared\Ambito;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\NaoEncontrado;

/** Trabalho do atendente: abrir o balcão, chamar e atender (RF-33 a RF-36, SDD 09 §9.2). */
final class BalcaoService
{
    /** Só depois de tantas chamadas se pode dar alguém como ausente. */
    public const CHAMADAS = 3;
    private const LINHAS = 30;

    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly FilaRepository $fila,
        private readonly SenhaService $senhas,
        private readonly MarcacaoRepository $marcacoes,
        private readonly FaltaService $faltas,
        private readonly AuditoriaService $auditoria,
        private readonly FuncionarioRepository $funcionarios,
    ) {
    }

    /** @return array<string, mixed> tudo o que o ecrã do atendente mostra. As horas vão em segundos, para a resposta só mudar quando a fila muda */
    public function estado(int $funcionario): array
    {
        $sessao = $this->fila->sessao($funcionario);
        if ($sessao === null) {
            return ['sessao' => null, 'actual' => null, 'fila' => [], 'em_espera' => 0, 'hoje' => null, 'transferir' => []];
        }
        $posto = $this->postoDe($sessao);
        $servicos = $this->fila->servicosDoBalcao((int) $sessao['balcao_id']);
        if (($medico = $this->funcionarios->medico($funcionario)) !== null) {
            $servicos = array_values(array_intersect($servicos, $medico['servicos'])); // só estas é que ele chama aqui (RF-76)
        }
        $espera = $this->espera($posto, $sessao, $funcionario);
        $actual = $this->fila->actual((int) $sessao['balcao_id']);
        $hoje = $this->db->linha(
            "SELECT COUNT(*) AS atendidos, ROUND(AVG(TIMESTAMPDIFF(SECOND, inicio_atendimento_em, fim_atendimento_em)) / 60) AS media
               FROM senhas WHERE funcionario_id = ? AND posto_id = ? AND data = ? AND estado IN ('CONCLUIDA', 'INCOMPLETA')",
            [$funcionario, $posto['id'], FilaRepository::hoje($posto)],
        ) ?? [];

        return [
            'sessao' => ['balcao' => $sessao['balcao'], 'posto' => $sessao['posto'], 'estado' => $sessao['estado'], 'motivo' => $sessao['motivo_pausa'], 'desde' => strtotime($sessao['inicio']),
                'servicos' => $servicos === [] ? [] : array_column($this->db->linhas('SELECT nome FROM servicos WHERE id IN (' . implode(',', $servicos) . ') ORDER BY nome'), 'nome')],
            'actual' => $actual === null ? null : self::linha($actual) + ['estado' => $actual['estado'], 'chamadas' => (int) $actual['n_chamadas'], 'observacoes' => de_saude($actual['posto_tipo']) ? null : $actual['observacoes'],
                // RF-80: o texto só vem num pedido à parte, que fica registado.
                'observacoes_de' => de_saude($actual['posto_tipo']) && $actual['observacoes'] !== null && $this->marcacoes->atende((int) $actual['marcacao_id'], $funcionario) ? (int) $actual['marcacao_id'] : null,
                'duracao' => (int) $actual['duracao_min'], 'documentos' => json_decode((string) $actual['documentos_necessarios'], true) ?: [],
                'desde' => strtotime($actual['inicio_atendimento_em'] ?? $actual['ultima_chamada_em'])],
            'fila' => array_map(self::linha(...), array_slice($espera, 0, self::LINHAS)),
            'em_espera' => count($espera),
            'hoje' => ['atendidos' => (int) ($hoje['atendidos'] ?? 0), 'media' => isset($hoje['media']) ? (int) $hoje['media'] : null],
            'transferir' => $actual === null ? [] : $this->destinos((int) $posto['id'], (int) $actual['servico_id']),
        ];
    }

    /**
     * @param array<string, mixed> $senha
     * @return array<string, mixed>
     */
    public static function linha(array $senha): array
    {
        return ['id' => (int) $senha['id'], 'numero' => $senha['numero'], 'nome' => $senha['nome'], 'servico' => $senha['servico'], 'tipo' => $senha['tipo'],
            'prioritario' => (int) $senha['prioritario'] === 1, 'hora' => $senha['tipo'] === 'MARCACAO' ? $senha['hora_marcada'] : null, 'emitida' => strtotime($senha['emitida_em'])];
    }

    /** @param array<string, mixed> $dados `balcao_id` e `substituir`, para ocupar um balcão que outra pessoa se esqueceu de fechar */
    public function abrir(array $dados, int $funcionario, Ambito $ambito): void
    {
        $id = (int) $this->validator->validar($dados, ['balcao_id' => 'obrigatorio|inteiro'])['balcao_id'];
        $this->db->transaccao(function () use ($id, $funcionario, $ambito, $dados): void {
            $this->fila->fecharSessoesAntigas();
            // Trancar o balcão põe em fila duas pessoas a abri-lo ao mesmo tempo.
            $balcao = $this->db->linha('SELECT b.id, b.posto_id FROM balcoes b JOIN postos p ON p.id = b.posto_id WHERE b.id = ? AND b.activo = 1 AND p.activo = 1 FOR UPDATE OF b', [$id]);
            $permitidos = $this->funcionarios->balcoes($funcionario);
            if ($balcao === null || !$ambito->permite((int) $balcao['posto_id']) || ($permitidos !== [] && !in_array($id, $permitidos, true))) {
                throw new NaoEncontrado();
            }
            if ($this->fila->sessao($funcionario) !== null) {
                throw new ErroDominio('BALCAO_ABERTO', t('balcao.ja_tem_aberto'));
            }
            $outra = $this->db->linha('SELECT sb.id, f.nome FROM sessoes_balcao sb JOIN funcionarios f ON f.id = sb.funcionario_id WHERE sb.balcao_id = ? AND sb.fim IS NULL', [$id]);
            if ($outra !== null) {
                $aAtender = $this->fila->actual($id) !== null;
                if ($aAtender || !marcado($dados['substituir'] ?? null)) {
                    throw new ErroDominio('BALCAO_OCUPADO', t($aAtender ? 'balcao.ocupado_atender' : 'balcao.ocupado', ['nome' => $outra['nome']]), 409, ['pode_substituir' => !$aAtender]);
                }
                $this->fechar((int) $outra['id']);
                $this->auditoria->registar('balcao.substituido', 'balcoes', $id, ['funcionario' => $outra['nome']]);
            }
            $this->db->inserir('sessoes_balcao', ['funcionario_id' => $funcionario, 'balcao_id' => $id, 'inicio' => date('Y-m-d H:i:s')]);
        }, 3);
    }

    /** @param array<string, mixed> $dados */
    public function pausar(array $dados, int $funcionario): void
    {
        $motivo = $this->validator->validar($dados, ['motivo' => 'texto|max:100'])['motivo'];
        $this->trocar($funcionario, 'DISPONIVEL', ['estado' => 'EM_PAUSA', 'motivo_pausa' => $motivo]);
    }

    public function retomar(int $funcionario): void
    {
        $this->trocar($funcionario, 'EM_PAUSA', ['estado' => 'DISPONIVEL']);
    }

    public function encerrar(int $funcionario): void
    {
        $this->db->transaccao(function () use ($funcionario): void {
            $sessao = $this->sessao($funcionario);
            $this->exigirLivre($sessao);
            $this->fechar((int) $sessao['id']);
        });
    }

    /** RN-20. Se outro atendente ficar com a senha primeiro, tenta a seguinte. */
    public function chamarProxima(int $funcionario): void
    {
        $this->db->transaccao(function () use ($funcionario): void {
            $sessao = $this->sessao($funcionario);
            $this->exigirLivre($sessao);
            if ($sessao['estado'] !== 'DISPONIVEL') {
                throw new ErroDominio('EM_PAUSA', t('balcao.em_pausa'));
            }
            $agora = date('Y-m-d H:i:s');
            foreach ($this->espera($this->postoDe($sessao), $sessao, $funcionario) as $senha) {
                if ($this->fila->passar((int) $senha['id'], 'EM_ESPERA', ['estado' => 'CHAMADA', 'balcao_id' => $sessao['balcao_id'], 'funcionario_id' => $funcionario,
                    'n_chamadas' => 1, 'chamada_em' => $agora, 'ultima_chamada_em' => $agora])) {
                    return;
                }
            }
            throw new ErroDominio('FILA_VAZIA', t('balcao.fila_vazia'));
        }, 3);
    }

    public function rechamar(int $id, int $funcionario): void
    {
        $this->comSenha($id, $funcionario, 'CHAMADA', function (array $senha): array {
            if ((int) $senha['n_chamadas'] >= self::CHAMADAS) {
                throw new ErroDominio('CHAMADAS_ESGOTADAS', t('balcao.chamadas_esgotadas'));
            }

            return ['n_chamadas' => (int) $senha['n_chamadas'] + 1, 'ultima_chamada_em' => date('Y-m-d H:i:s')];
        });
    }

    public function iniciar(int $id, int $funcionario): void
    {
        $this->comSenha($id, $funcionario, 'CHAMADA', function (array $senha): array {
            $this->marcacao($senha, EstadoMarcacao::EmFila, EstadoMarcacao::EmAtendimento);

            return ['estado' => 'EM_ATENDIMENTO', 'inicio_atendimento_em' => date('Y-m-d H:i:s')];
        });
    }

    /** @param array<string, mixed> $dados `resultado` e `obs` */
    public function terminar(int $id, array $dados, int $funcionario): void
    {
        $limpos = $this->validator->validar($dados, ['resultado' => 'obrigatorio|em:CONCLUIDA,INCOMPLETA', 'obs' => 'texto|max:500']);
        $this->comSenha($id, $funcionario, 'EM_ATENDIMENTO', function (array $senha) use ($limpos): array {
            $this->marcacao($senha, EstadoMarcacao::EmAtendimento, EstadoMarcacao::from($limpos['resultado']));

            return ['estado' => $limpos['resultado'], 'resultado_obs' => $limpos['obs'], 'fim_atendimento_em' => date('Y-m-d H:i:s')];
        });
    }

    /** Conta como falta (RN-06), por isso só depois de três chamadas. */
    public function ausente(int $id, int $funcionario): void
    {
        $this->comSenha($id, $funcionario, 'CHAMADA', function (array $senha): array {
            if ((int) $senha['n_chamadas'] < self::CHAMADAS) {
                throw new ErroDominio('CHAMAR_MAIS', t('balcao.chamar_mais', ['n' => self::CHAMADAS]));
            }
            if ($this->marcacao($senha, EstadoMarcacao::EmFila, EstadoMarcacao::Ausente)) {
                $this->faltas->avaliarAusencia((int) $senha['utente_id'], (int) $senha['marcacao_id']);
            }

            return ['estado' => 'AUSENTE'];
        });
    }

    /**
     * Passa a pessoa para outro serviço do posto, com uma senha nova. Mantém o lugar que já tinha na fila.
     *
     * @param array<string, mixed> $dados `servico_id`
     * @return string a senha nova
     */
    public function transferir(int $id, array $dados, int $funcionario): string
    {
        $servico = (int) $this->validator->validar($dados, ['servico_id' => 'obrigatorio|inteiro'])['servico_id'];
        $estado = (string) ($this->fila->senha($id)['estado'] ?? '');
        if (!in_array($estado, ['CHAMADA', 'EM_ATENDIMENTO'], true)) {
            throw new ErroDominio('ESTADO_INVALIDO', t('fila.mudou'));
        }
        $nova = 0;
        $this->comSenha($id, $funcionario, $estado, function (array $senha) use ($servico, $estado): array {
            if (!in_array($servico, array_column($this->destinos((int) $senha['posto_id'], (int) $senha['servico_id']), 'id'), true)) {
                throw new ErroDominio('SEM_BALCAO', t('balcao.sem_destino'));
            }
            if ($estado === 'EM_ATENDIMENTO') {
                $this->marcacao($senha, EstadoMarcacao::EmAtendimento, EstadoMarcacao::EmFila);
            }

            // Cada marcação só pode estar ligada a uma senha: passa para a nova.
            return ['estado' => 'TRANSFERIDA', 'marcacao_id' => null, 'nome_walkin' => $senha['nome'], 'fim_atendimento_em' => $estado === 'EM_ATENDIMENTO' ? date('Y-m-d H:i:s') : null];
        }, function (array $senha) use ($servico, &$nova): void {
            $nova = $this->senhas->emitir($this->fila->posto((int) $senha['posto_id']) ?? throw new NaoEncontrado(), $servico, $senha['tipo'], (int) $senha['prioritario'] === 1, $senha['ordem_em'],
                ['transferida_de' => $senha['id'], 'prioridade_pedida' => (int) $senha['prioridade_pedida'], 'marcacao_id' => $senha['marcacao_id'], 'nome_walkin' => $senha['nome_walkin']]);
            $this->auditoria->registar('fila.transferida', 'senhas', (int) $senha['id'], null, ['para' => $nova]);
        });

        return (string) ($this->fila->senha($nova)['numero'] ?? '');
    }

    /**
     * Fim do dia: quem ficou na fila não foi atendido por culpa do posto. A marcação é cancelada, sem contar como falta.
     *
     * @return int senhas fechadas
     */
    public function fecharDiasAnteriores(): int
    {
        $this->fila->fecharSessoesAntigas();
        $total = 0;
        foreach ($this->db->linhas("SELECT s.id, s.estado, s.marcacao_id, m.utente_id, m.vaga_id FROM senhas s LEFT JOIN marcacoes m ON m.id = s.marcacao_id
            WHERE s.data < CURDATE() AND s.estado IN ('EM_ESPERA', 'CHAMADA', 'EM_ATENDIMENTO') ORDER BY s.id") as $s) {
            $total += $this->db->transaccao(function () use ($s): int {
                $id = (int) $s['marcacao_id'];
                if ($s['utente_id'] !== null) {
                    $this->marcacoes->trancarUtente((int) $s['utente_id']);
                }
                $atendido = $s['estado'] === 'EM_ATENDIMENTO'; // o atendente esqueceu-se de terminar
                if (!$this->fila->passar((int) $s['id'], $s['estado'], ['estado' => $atendido ? 'CONCLUIDA' : 'CANCELADA', 'resultado_obs' => t('fila.fechada_sistema')])) {
                    return 0;
                }
                if ($id !== 0 && $atendido) {
                    $this->marcacoes->passar($id, EstadoMarcacao::EmAtendimento, EstadoMarcacao::Concluida, sistema: true);
                } elseif ($id !== 0 && $this->marcacoes->passar($id, EstadoMarcacao::EmFila, EstadoMarcacao::Cancelada,
                    ['ordem_semanal' => null, 'cancelada_por' => 'POSTO', 'cancelada_em' => date('Y-m-d H:i:s')], true)) {
                    $this->marcacoes->libertarVaga((int) $s['vaga_id']);
                }

                return 1;
            }, 3);
        }

        return $total;
    }

    /**
     * Muda a senha que está neste balcão. Tranca pela ordem utente, sessão e senha.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $mudar devolve os campos a gravar
     * @param (callable(array<string, mixed>): void)|null $depois recebe a senha como estava
     */
    private function comSenha(int $id, int $funcionario, string $estado, callable $mudar, ?callable $depois = null): void
    {
        $utente = $this->fila->senha($id)['utente_id'] ?? null;
        $this->db->transaccao(function () use ($id, $funcionario, $estado, $mudar, $depois, $utente): void {
            if ($utente !== null) {
                $this->marcacoes->trancarUtente((int) $utente);
            }
            $sessao = $this->sessao($funcionario);
            $senha = $this->fila->senha($id);
            if ($senha === null || (int) $senha['balcao_id'] !== (int) $sessao['balcao_id']) {
                throw new NaoEncontrado();
            }
            if ($senha['estado'] !== $estado || !$this->fila->passar($id, $estado, $mudar($senha))) {
                throw new ErroDominio('ESTADO_INVALIDO', t('fila.mudou'));
            }
            if ($depois !== null) {
                $depois($senha);
            }
        }, 3);
    }

    /** Senhas de quem chegou atrasado têm uma marcação que já é uma falta: essa não muda. @param array<string, mixed> $senha */
    private function marcacao(array $senha, EstadoMarcacao $de, EstadoMarcacao $para): bool
    {
        return $senha['marcacao_id'] !== null && $senha['tipo'] === 'MARCACAO' && $this->marcacoes->passar((int) $senha['marcacao_id'], $de, $para);
    }

    /** @return list<array{id: int, nome: string}> outros serviços que algum balcão do posto atende */
    private function destinos(int $posto, int $excepto): array
    {
        return array_map(static fn (array $s): array => ['id' => (int) $s['id'], 'nome' => $s['nome']], $this->db->linhas(
            'SELECT s.id, s.nome FROM posto_servicos ps JOIN servicos s ON s.id = ps.servico_id
              WHERE ps.posto_id = ? AND ps.activo = 1 AND s.activo = 1 AND s.id <> ?
                AND EXISTS (SELECT 1 FROM balcao_servicos bs JOIN balcoes b ON b.id = bs.balcao_id WHERE bs.servico_id = s.id AND b.posto_id = ps.posto_id AND b.activo = 1)
              ORDER BY s.nome',
            [$posto, $excepto],
        ));
    }

    /** @param array<string, mixed> $dados do intervalo novo */
    private function trocar(int $funcionario, string $de, array $dados): void
    {
        $this->db->transaccao(function () use ($funcionario, $de, $dados): void {
            $sessao = $this->sessao($funcionario);
            $this->exigirLivre($sessao);
            if ($sessao['estado'] !== $de) {
                return; // duplo clique
            }
            $this->fechar((int) $sessao['id']);
            $this->db->inserir('sessoes_balcao', $dados + ['funcionario_id' => $funcionario, 'balcao_id' => $sessao['balcao_id'], 'inicio' => date('Y-m-d H:i:s')]);
        });
    }

    private function fechar(int $sessao): void
    {
        $this->db->executar('UPDATE sessoes_balcao SET fim = NOW() WHERE id = ? AND fim IS NULL', [$sessao]);
    }

    /** @return array<string, mixed> */
    private function sessao(int $funcionario): array
    {
        return $this->fila->sessao($funcionario, true) ?? throw new ErroDominio('SEM_BALCAO_ABERTO', t('balcao.sem_sessao'));
    }

    /** Só quem esta pessoa pode chamar: um médico não chama os pacientes de outro (RF-76). @param array<string, mixed> $posto @param array<string, mixed> $sessao @return list<array<string, mixed>> */
    private function espera(array $posto, array $sessao, int $funcionario): array
    {
        return $this->fila->espera($posto, $this->fila->servicosDoBalcao((int) $sessao['balcao_id']), $this->funcionarios->medico($funcionario), false);
    }

    /** @param array<string, mixed> $sessao */
    private function exigirLivre(array $sessao): void
    {
        if ($this->fila->actual((int) $sessao['balcao_id']) !== null) {
            throw new ErroDominio('SENHA_ACTIVA', t('balcao.senha_activa'));
        }
    }

    /**
     * @param array<string, mixed> $sessao
     * @return array<string, mixed>
     */
    private function postoDe(array $sessao): array
    {
        return ['id' => (int) $sessao['posto_id'], 'fuso_horario' => $sessao['fuso_horario'], 'racio_walkin' => $sessao['racio_walkin']];
    }
}
