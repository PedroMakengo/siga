<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Limitador;
use App\Core\Validator;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auth\Repositories\SessaoRepository;
use App\Modules\Auth\Repositories\TokenRepository;
use App\Modules\Auth\Repositories\UtenteRepository;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Formatos;
use App\Shared\Repetidos;
use App\Shared\Senha;

/** Contas de utente: registo, verificação, login, senha e perfil (RF-01 a RF-06). */
final class ContaService
{
    private const REGRAS_CONTACTO = [
        'nome_completo' => 'obrigatorio|texto|min:5|max:150',
        'telemovel' => 'obrigatorio|telemovel',
    ];
    private const REGRAS_IDENTIFICACAO = self::REGRAS_CONTACTO + [
        'tipo_documento_id' => 'obrigatorio|inteiro',
        'numero_documento' => 'obrigatorio|texto|max:30',
        'data_nascimento' => 'obrigatorio|data|passado',
        'nif' => 'texto|max:20',
    ];
    private const REGRA_EMAIL = 'obrigatorio|email|max:150';
    private const REGRA_SENHA = 'obrigatorio|texto|min:8|max:200|senha';

    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly Validator $validator,
        private readonly Limitador $limitador,
        private readonly UtenteRepository $utentes,
        private readonly TokenRepository $tokens,
        private readonly SessaoRepository $sessoes,
        private readonly NotificacaoService $notificacoes,
        private readonly AuditoriaService $auditoria,
        private readonly BloqueioLogin $bloqueio,
        private readonly AnonimizacaoService $anonimizacao,
    ) {
    }

    /**
     * Só o essencial: o documento junta-se ao confirmar a primeira marcação.
     *
     * @param array<string, mixed> $dados
     */
    public function registar(array $dados, string $ip): int
    {
        $limpos = $this->validator->validar($this->normalizar($dados), self::REGRAS_CONTACTO + [
            'email' => self::REGRA_EMAIL,
            'senha' => self::REGRA_SENHA,
            'aceita_termos' => 'aceite',
        ]);
        // Só conta depois de validado, para um engano no formulário não gastar o limite.
        $this->limitador->contar('registo', $ip);

        $limpos['senha_hash'] = Senha::hash($limpos['senha']);

        return $this->semRepetidos(fn (): int => $this->db->transaccao(function () use ($limpos): int {
            $id = $this->utentes->criar($limpos);
            $this->auditoria->registar('conta.criada', 'utentes', $id);
            $this->enviarVerificacao($id, $limpos['nome_completo'], $limpos['email']);

            return $id;
        }));
    }

    /**
     * Conta criada por um funcionário (RF-62). O email é opcional; se houver, a pessoa define a senha pelo link que recebe.
     *
     * @param array<string, mixed> $dados
     */
    public function criarNoPosto(array $dados): int
    {
        $limpos = $this->validator->validar($this->normalizar($dados), self::REGRAS_IDENTIFICACAO + ['email' => 'email|max:150', 'aceita_termos' => 'aceite']);
        $this->validarDocumento($limpos);
        $limpos['senha_hash'] = Senha::hash(bin2hex(random_bytes(32))); // ninguém a sabe

        return $this->semRepetidos(fn (): int => $this->db->transaccao(function () use ($limpos): int {
            $id = $this->utentes->criar($limpos);
            $this->auditoria->registar('conta.criada_no_posto', 'utentes', $id);
            if ($limpos['email'] !== null) {
                $this->convidar($id, $limpos['nome_completo'], $limpos['email']);
            }

            return $id;
        }), true);
    }

    /** Dá acesso ao portal a quem só tinha marcado pelo posto. @param array<string, mixed> $dados `email` */
    public function acrescentarEmail(int $id, array $dados): void
    {
        $email = $this->validator->validar($dados, ['email' => 'obrigatorio|email|max:150'])['email'];
        $this->semRepetidos(fn () => $this->db->transaccao(function () use ($id, $email): void {
            if (!$this->utentes->acrescentarEmail($id, $email)) {
                throw new ErroDominio('ESTADO_INVALIDO', t('nova.ja_tem_email'));
            }
            $this->auditoria->registar('utente.email_acrescentado', 'utentes', $id);
            $this->convidar($id, (string) ($this->utentes->activo($id)['nome_completo'] ?? ''), $email);
        }), true);
    }

    /** @param array<string, mixed> $dados tipo_documento_id, numero_documento @return array{id: int, estado: string}|null */
    public function porDocumento(array $dados): ?array
    {
        $limpos = $this->documento($dados);

        return $this->utentes->porDocumento((int) $limpos['tipo_documento_id'], $limpos['numero_documento']);
    }

    /** Resposta igual exista ou não a conta. */
    public function reenviarVerificacao(string $email): void
    {
        $this->limitador->contar('reenviar-verificacao', mb_strtolower($email));
        $utente = $this->utentes->porEmail($email);
        if ($utente !== null && $utente['estado'] === 'ACTIVO' && $utente['email_verificado_em'] === null) {
            $this->db->transaccao(fn () => $this->enviarVerificacao((int) $utente['id'], $utente['nome_completo'], $utente['email']));
        }
    }

    public function verificarEmail(string $token): void
    {
        $this->db->transaccao(function () use ($token): void {
            $id = $this->tokens->gastar($token, 'VERIFICAR_EMAIL') ?? throw self::tokenInvalido();
            $this->utentes->marcarEmailVerificado($id);
            $this->auditoria->registar('conta.email_verificado', 'utentes', $id);
        });
    }

    /** Confere as credenciais e devolve o id. Quem chama inicia a sessão. */
    public function autenticar(string $email, string $senha, string $ip): int
    {
        $this->limitador->contar('login', $ip . '|' . mb_strtolower($email));
        $conta = $this->utentes->credenciais($email);
        if ($conta === null) {
            Senha::simular($senha);
            throw self::credenciaisInvalidas();
        }

        $id = (int) $conta['id'];
        $this->bloqueio->exigirLivre('utentes', $id);
        if (!Senha::confere($senha, $conta['senha_hash'])) {
            if ($this->bloqueio->falhou('utentes', $id)) {
                $this->auditoria->registar('conta.login_bloqueado', 'utentes', $id);
            }
            throw self::credenciaisInvalidas();
        }
        if ($conta['estado'] !== 'ACTIVO') {
            throw new ErroDominio('CONTA_BLOQUEADA', t('auth.conta_bloqueada'), 403);
        }
        $this->bloqueio->entrou('utentes', $id);
        $this->auditoria->registar('conta.login', 'utentes', $id);

        return $id;
    }

    /** Resposta igual exista ou não a conta. */
    public function pedirNovaSenha(string $email, string $ip): void
    {
        $this->limitador->contar('recuperar-senha', $ip);
        $utente = $this->utentes->porEmail($email);
        if ($utente === null || $utente['estado'] !== 'ACTIVO') {
            return;
        }
        $this->db->transaccao(function () use ($utente): void {
            $token = $this->tokens->criar((int) $utente['id'], 'RESET_SENHA', 60);
            $this->notificacoes->enfileirar('conta_recuperar_senha', 'EMAIL', $utente['email'], [
                'nome' => $utente['nome_completo'],
                'link' => $this->config->get('app.url') . "/redefinir-senha/{$token}",
            ], (int) $utente['id']);
        });
    }

    /** @param array<string, mixed> $dados */
    public function redefinirSenha(array $dados): void
    {
        $limpos = $this->validator->validar($dados, [
            'token' => 'obrigatorio|texto',
            'senha' => self::REGRA_SENHA,
            'senha_confirmacao' => 'obrigatorio|igual:senha',
        ]);
        $this->db->transaccao(function () use ($limpos): void {
            $id = $this->tokens->gastar($limpos['token'], 'RESET_SENHA') ?? throw self::tokenInvalido();
            $this->utentes->definirSenha($id, Senha::hash($limpos['senha']));
            // Quem abriu o link provou que o email é seu.
            $this->utentes->marcarEmailVerificado($id);
            $this->sessoes->terminarDaConta('UTENTE', $id);
            $this->auditoria->registar('conta.senha_redefinida', 'utentes', $id);
        });
    }

    /** @param array<string, mixed> $dados */
    public function mudarSenha(int $id, int $sessaoActual, array $dados): void
    {
        $limpos = $this->validator->validar($dados, [
            'senha_actual' => 'obrigatorio|texto',
            'senha_nova' => self::REGRA_SENHA,
            'senha_confirmacao' => 'obrigatorio|igual:senha_nova',
        ]);
        $this->exigirSenha($id, $limpos['senha_actual']);
        $this->db->transaccao(function () use ($id, $sessaoActual, $limpos): void {
            $this->utentes->definirSenha($id, Senha::hash($limpos['senha_nova']));
            $this->sessoes->terminarDaConta('UTENTE', $id, $sessaoActual);
            $this->auditoria->registar('conta.senha_alterada', 'utentes', $id);
        });
    }

    /**
     * Mudar o documento exige a senha (RF-06); juntá-lo pela primeira vez, não. O email não se muda aqui.
     * O que a conta ainda não tem pode continuar vazio.
     *
     * @param array<string, mixed> $utente
     * @param array<string, mixed> $dados
     */
    public function actualizarPerfil(array $utente, array $dados): void
    {
        $regras = self::REGRAS_IDENTIFICACAO;
        foreach (['numero_documento', 'data_nascimento'] as $campo) {
            if ($utente[$campo] === null) {
                $regras[$campo] = str_replace('obrigatorio|', '', $regras[$campo]);
            }
        }
        $limpos = $this->validator->validar($this->normalizar($dados), $regras);
        if ($limpos['numero_documento'] === null) {
            $limpos['tipo_documento_id'] = null;
        } else {
            $this->validarDocumento($limpos);
        }

        $id = (int) $utente['id'];
        $mudouDocumento = $utente['numero_documento'] !== null && ((int) $limpos['tipo_documento_id'] !== (int) $utente['tipo_documento_id']
            || $limpos['numero_documento'] !== $utente['numero_documento']);
        if ($mudouDocumento) {
            $senha = $dados['senha_actual'] ?? null;
            if (!is_string($senha) || $senha === '') {
                throw new ErroValidacao(['senha_actual' => [t('perfil.senha_para_documento')]]);
            }
            $this->exigirSenha($id, $senha);
        }

        $this->semRepetidos(fn () => $this->db->transaccao(function () use ($id, $utente, $limpos): void {
            $this->utentes->actualizar($id, $limpos);
            if ($limpos['telemovel'] !== $utente['telemovel']) {
                $this->tokens->anular($id, 'OTP_SMS'); // o código foi para o número antigo
            }
            $this->auditoria->registarDiferencas('conta.perfil_alterado', 'utentes', $id, $utente, $limpos);
        }));
    }

    /** @param array<string, mixed> $utente */
    public function enviarOtp(array $utente): void
    {
        if ($utente['telemovel_verificado_em'] !== null) {
            throw new ErroDominio('JA_VERIFICADO', t('perfil.telemovel_ja_verificado'));
        }
        $id = (int) $utente['id'];
        $this->limitador->contar('otp', (string) $id);
        $this->db->transaccao(function () use ($id, $utente): void {
            $codigo = $this->tokens->criar($id, 'OTP_SMS', 10);
            $this->notificacoes->enfileirar('conta_otp', 'SMS', $utente['telemovel'], ['codigo' => $codigo], $id);
        });
    }

    public function validarOtp(int $id, string $codigo): void
    {
        if (!$this->tokens->gastarOtp($id, $codigo)) {
            throw new ErroValidacao(['codigo' => [t('perfil.codigo_errado')]]);
        }
        $this->utentes->marcarTelemovelVerificado($id);
        $this->auditoria->registar('conta.telemovel_verificado', 'utentes', $id);
    }

    public function terminarSessao(int $utente, int $sessao): void
    {
        if (!$this->sessoes->terminarUmaDoUtente($sessao, $utente)) {
            throw new NaoEncontrado();
        }
        $this->auditoria->registar('conta.sessao_terminada', 'sessoes', $sessao);
    }

    /**
     * O que falta à conta para confirmar uma marcação. O limite impede que se descubra que documentos já têm conta.
     *
     * @param array<string, mixed> $dados tipo_documento_id, numero_documento
     * @return array{tipo_documento_id: string, numero_documento: string}
     */
    public function documentoNovo(array $dados, string $ip): array
    {
        $limpos = $this->documento($dados);
        $this->limitador->contar('documento', $ip);

        return $limpos;
    }

    /** Só o documento, com o formato confirmado. @param array<string, mixed> $dados @return array{tipo_documento_id: string, numero_documento: string} */
    public function documento(array $dados): array
    {
        $limpos = $this->validator->validar($this->normalizar($dados), [
            'tipo_documento_id' => 'obrigatorio|inteiro',
            'numero_documento' => 'obrigatorio|texto|max:30',
        ]);
        $this->validarDocumento($limpos);

        return $limpos;
    }

    /** Quem abre o link prova que o email é seu e define a senha. */
    private function convidar(int $id, string $nome, string $email): void
    {
        $token = $this->tokens->criar($id, 'RESET_SENHA', 24 * 60);
        $this->notificacoes->enfileirar('conta_criada_posto', 'EMAIL', $email, [
            'nome' => $nome,
            'link' => $this->config->get('app.url') . "/redefinir-senha/{$token}",
        ], $id);
    }

    private function enviarVerificacao(int $id, string $nome, string $email): void
    {
        $token = $this->tokens->criar($id, 'VERIFICAR_EMAIL', 24 * 60);
        $this->notificacoes->enfileirar('conta_verificar_email', 'EMAIL', $email, [
            'nome' => $nome,
            'link' => $this->config->get('app.url') . "/verificar-email/{$token}",
        ], $id);
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function normalizar(array $dados): array
    {
        if (is_string($dados['telemovel'] ?? null)) {
            $dados['telemovel'] = Formatos::telemovel($dados['telemovel']);
        }
        if (is_string($dados['numero_documento'] ?? null)) {
            $dados['numero_documento'] = Formatos::documento($dados['numero_documento']);
        }

        return $dados;
    }

    /** @param array<string, mixed> $dados */
    private function validarDocumento(array $dados): void
    {
        foreach ($this->utentes->tiposDocumento() as $tipo) {
            if ((int) $tipo['id'] !== (int) $dados['tipo_documento_id']) {
                continue;
            }
            $regex = $tipo['regex_validacao'];
            if ($regex !== null && preg_match('~' . str_replace('~', '\~', $regex) . '~D', $dados['numero_documento']) !== 1) {
                throw new ErroValidacao(['numero_documento' => [t('registo.documento_formato', ['tipo' => $tipo['nome']])]]);
            }

            return;
        }
        throw new ErroValidacao(['tipo_documento_id' => [t('validacao.em')]]);
    }

    /**
     * Traduz os índices únicos da base (RN-10) em erros nos campos.
     *
     * @template T
     * @param callable(): T $accao
     * @param bool $noPosto as mensagens são para o funcionário
     * @return T
     */
    private function semRepetidos(callable $accao, bool $noPosto = false): mixed
    {
        return Repetidos::traduzir([
            'uq_utentes_email' => ['email', $noPosto ? 'nova.email_repetido' : 'registo.email_repetido'],
            'uq_utentes_telemovel' => ['telemovel', $noPosto ? 'nova.telemovel_repetido' : 'registo.telemovel_repetido'],
            'uq_utentes_documento' => ['numero_documento', $noPosto ? 'nova.documento_repetido' : 'registo.documento_repetido'],
        ], $accao);
    }

    /** RF-81: à parte dos termos. Também se dá ao marcar pela primeira vez numa clínica. @param array<string, mixed> $dados `consente_saude` */
    public function consentir(int $id, array $dados): void
    {
        $this->validator->validar($dados, ['consente_saude' => 'aceite']);
        $this->db->transaccao(function () use ($id): void {
            if ($this->utentes->consentir($id)) {
                $this->auditoria->registar('conta.consentimento_dado', 'utentes', $id);
            }
        });
    }

    /** Sem consentimento não se marca numa clínica. O que já aconteceu fica até ao fim do prazo de conservação ou à eliminação da conta. */
    public function retirarConsentimento(int $id): void
    {
        $this->db->transaccao(function () use ($id): void {
            $this->db->linha('SELECT id FROM utentes WHERE id = ? FOR UPDATE', [$id]);
            $tipos = array_column($this->db->linhas("SELECT DISTINCT p.tipo FROM marcacoes m JOIN postos p ON p.id = m.posto_id WHERE m.utente_id = ? AND m.estado IN ('CONFIRMADA', 'EM_FILA', 'EM_ATENDIMENTO')", [$id]), 'tipo');
            if (array_filter($tipos, de_saude(...)) !== []) {
                throw new ErroDominio('TEM_MARCACOES', t('saude.tem_marcacoes'));
            }
            if ($this->db->executar('UPDATE utentes SET consentiu_saude_em = NULL WHERE id = ? AND consentiu_saude_em IS NOT NULL', [$id])->rowCount() === 1) {
                $this->auditoria->registar('conta.consentimento_retirado', 'utentes', $id);
            }
        });
    }

    /** @param array<string, mixed> $dados `senha_actual` */
    public function eliminar(int $id, array $dados): void
    {
        $this->exigirSenha($id, (string) $this->validator->validar($dados, ['senha_actual' => 'obrigatorio|texto'])['senha_actual']);
        $this->anonimizacao->eliminar($id);
    }

    /** As falhas contam para o bloqueio: uma sessão esquecida aberta não serve para adivinhar a senha. */
    private function exigirSenha(int $id, string $senha): void
    {
        $this->bloqueio->exigirLivre('utentes', $id);
        if (!Senha::confere($senha, $this->utentes->senhaHash($id))) {
            $this->bloqueio->falhou('utentes', $id);
            throw new ErroValidacao(['senha_actual' => [t('perfil.senha_errada')]]);
        }
    }

    private static function credenciaisInvalidas(): ErroDominio
    {
        return new ErroDominio('CREDENCIAIS_INVALIDAS', t('auth.credenciais'), 422);
    }

    private static function tokenInvalido(): ErroDominio
    {
        return new ErroDominio('TOKEN_INVALIDO', t('auth.token_invalido'), 422);
    }
}
