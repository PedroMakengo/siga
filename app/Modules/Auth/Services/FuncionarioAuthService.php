<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Contexto;
use App\Core\Database;
use App\Core\Limitador;
use App\Core\Validator;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Auth\Repositories\SessaoRepository;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Senha;
use App\Shared\Totp;

/** Login do backoffice: senha e, nos perfis globais, código de autenticação (SDD 11 §11.1). */
final class FuncionarioAuthService
{
    public function __construct(
        private readonly Database $db,
        private readonly Contexto $contexto,
        private readonly Validator $validator,
        private readonly Limitador $limitador,
        private readonly FuncionarioRepository $funcionarios,
        private readonly SessaoRepository $sessoes,
        private readonly NotificacaoService $notificacoes,
        private readonly AuditoriaService $auditoria,
        private readonly BloqueioLogin $bloqueio,
    ) {
    }

    /**
     * Confere a senha. A sessão só pode começar se `dois_fatores` for falso.
     *
     * @return array{id: int, dois_fatores: bool}
     */
    public function conferirSenha(string $email, string $senha, string $ip): array
    {
        $this->limitador->contar('login', 'staff|' . $ip . '|' . mb_strtolower($email));
        $conta = $this->funcionarios->credenciais($email);
        if ($conta === null) {
            Senha::simular($senha);
            throw new ErroDominio('CREDENCIAIS_INVALIDAS', t('auth.credenciais'), 422);
        }

        $this->bloqueio->exigirLivre('funcionarios', (int) $conta['id']);
        if (!Senha::confere($senha, $conta['senha_hash'])) {
            $this->falhou($conta);
            throw new ErroDominio('CREDENCIAIS_INVALIDAS', t('auth.credenciais'), 422);
        }

        return [
            'id' => (int) $conta['id'],
            'dois_fatores' => $conta['ambito'] === 'GLOBAL' || $conta['dois_fatores_secret'] !== null,
        ];
    }

    /** @param string|null $novoSegredo quando o funcionário está a associar a aplicação pela primeira vez */
    public function conferirCodigo(int $id, string $codigo, ?string $novoSegredo): void
    {
        $conta = $this->funcionarios->credenciaisPorId($id)
            ?? throw new ErroDominio('NAO_AUTENTICADO', t('erro.401'), 401);
        $this->bloqueio->exigirLivre('funcionarios', $id);

        // O segredo já guardado ganha sempre: ninguém o substitui só com a senha.
        $guardado = $conta['dois_fatores_secret'];
        $segredo = $guardado ?? $novoSegredo;
        $passo = $segredo === null ? null : Totp::verificar($segredo, (string) preg_replace('/\s+/', '', $codigo));
        if ($passo !== null && $guardado === null) {
            $this->funcionarios->definirDoisFatores($id, $segredo);
            $this->auditoria->registar('funcionario.dois_fatores_activado', 'funcionarios', $id);
        }
        if ($passo === null || !$this->funcionarios->gastarPasso($id, $passo)) {
            $this->falhou($conta);
            throw new ErroValidacao(['codigo' => [t('auth.codigo_errado')]]);
        }
    }

    public function entrou(int $id): void
    {
        $this->bloqueio->entrou('funcionarios', $id);
        $this->contexto->actor('FUNCIONARIO', $id);
        $this->auditoria->registar('funcionario.login', 'funcionarios', $id);
    }

    /** @param array<string, mixed> $dados */
    public function mudarSenha(int $id, int $sessaoActual, array $dados): void
    {
        $limpos = $this->validator->validar($dados, [
            'senha_actual' => 'obrigatorio|texto',
            'senha_nova' => 'obrigatorio|texto|min:12|max:200|senha',
            'senha_confirmacao' => 'obrigatorio|igual:senha_nova',
        ]);
        $conta = $this->funcionarios->credenciaisPorId($id) ?? throw new ErroDominio('NAO_AUTENTICADO', t('erro.401'), 401);
        $this->bloqueio->exigirLivre('funcionarios', $id);
        if (!Senha::confere($limpos['senha_actual'], $conta['senha_hash'])) {
            $this->falhou($conta);
            throw new ErroValidacao(['senha_actual' => [t('perfil.senha_errada')]]);
        }
        if ($limpos['senha_nova'] === $limpos['senha_actual']) {
            throw new ErroValidacao(['senha_nova' => [t('auth.senha_igual')]]);
        }
        $this->db->transaccao(function () use ($id, $sessaoActual, $limpos): void {
            $this->funcionarios->definirSenha($id, Senha::hash($limpos['senha_nova']));
            $this->sessoes->terminarDaConta('FUNCIONARIO', $id, $sessaoActual);
            $this->auditoria->registar('funcionario.senha_alterada', 'funcionarios', $id);
        });
    }

    /** Para quem perdeu a senha ou o telemóvel. Devolve a senha provisória. */
    public function repor(string $email): string
    {
        $conta = $this->funcionarios->credenciais($email)
            ?? throw new ErroDominio('NAO_ENCONTRADO', "Não há nenhum funcionário activo com o email {$email}.", 404);
        $senha = bin2hex(random_bytes(8));
        $this->db->transaccao(function () use ($conta, $senha): void {
            $id = (int) $conta['id'];
            $this->funcionarios->definirSenha($id, Senha::hash($senha), true);
            $this->funcionarios->definirDoisFatores($id, null);
            $this->sessoes->terminarDaConta('FUNCIONARIO', $id);
            $this->auditoria->registar('funcionario.acesso_reposto', 'funcionarios', $id);
        });

        return $senha;
    }

    /** @param array<string, mixed> $conta */
    private function falhou(array $conta): void
    {
        if (!$this->bloqueio->falhou('funcionarios', (int) $conta['id'])) {
            return;
        }
        $this->auditoria->registar('funcionario.login_bloqueado', 'funcionarios', (int) $conta['id']);
        foreach ($this->funcionarios->administradores() as $admin) {
            $this->notificacoes->enfileirar('alerta_funcionario_bloqueado', 'EMAIL', $admin['email'], [
                'nome' => $admin['nome'],
                'funcionario' => "{$conta['nome']} ({$conta['email']})",
                'ip' => $this->contexto->ip,
            ]);
        }
    }
}
