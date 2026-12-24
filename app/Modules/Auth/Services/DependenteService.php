<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;

/** Filhos e outras pessoas a cargo de quem tem conta (RF-82). Só nas clínicas. */
final class DependenteService
{
    public const PARENTESCOS = ['FILHO', 'MENOR', 'PAIS', 'CONJUGE', 'OUTRO'];
    private const MAXIMO = 15;

    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly ContaService $contas,
        private readonly AuditoriaService $auditoria,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function lista(int $utente): array
    {
        return $this->db->linhas('SELECT d.id, d.nome_completo, d.data_nascimento, d.parentesco, d.tipo_documento_id, d.numero_documento, t.nome AS tipo_documento, TIMESTAMPDIFF(YEAR, d.data_nascimento, CURDATE()) AS idade
            FROM dependentes d LEFT JOIN tipos_documento t ON t.id = d.tipo_documento_id WHERE d.utente_id = ? AND d.removido_em IS NULL ORDER BY d.nome_completo, d.id', [$utente]);
    }

    /** @param array<string, mixed> $dados com `consente_saude`: quem junta a pessoa responde por ela */
    public function criar(int $utente, array $dados): int
    {
        $limpos = $this->validar($dados, ['consente_saude' => 'aceite']);
        unset($limpos['consente_saude']);

        return $this->db->transaccao(function () use ($utente, $limpos): int {
            $this->trancar($utente);
            if ((int) $this->db->valor('SELECT COUNT(*) FROM dependentes WHERE utente_id = ? AND removido_em IS NULL', [$utente]) >= self::MAXIMO) {
                throw new ErroDominio('DEPENDENTES_A_MAIS', t('dependentes.maximo', ['n' => self::MAXIMO]));
            }
            if ($this->db->valor('SELECT 1 FROM dependentes WHERE utente_id = ? AND removido_em IS NULL AND nome_completo = ? AND data_nascimento = ?', [$utente, $limpos['nome_completo'], $limpos['data_nascimento']]) !== false) {
                throw new ErroValidacao(['nome_completo' => [t('dependentes.repetido')]]);
            }
            $id = $this->db->inserir('dependentes', ['utente_id' => $utente, 'consentiu_em' => date('Y-m-d H:i:s')] + $limpos);
            $this->auditoria->registar('conta.dependente_criado', 'utentes', $utente, null, $limpos);

            return $id;
        });
    }

    /** As marcações já feitas ficam com o nome que tinham, como nas outras (RN-12). @param array<string, mixed> $dados */
    public function actualizar(int $utente, int $id, array $dados): void
    {
        $limpos = $this->validar($dados);
        $this->db->transaccao(function () use ($utente, $id, $limpos): void {
            $antes = $this->obter($utente, $id);
            $this->db->actualizar('dependentes', $id, $limpos);
            $this->auditoria->registarDiferencas('conta.dependente_alterado', 'utentes', $utente, $antes, $limpos);
        });
    }

    public function remover(int $utente, int $id): void
    {
        $this->db->transaccao(function () use ($utente, $id): void {
            $antes = $this->obter($utente, $id);
            if ($this->db->valor("SELECT 1 FROM marcacoes WHERE dependente_id = ? AND estado IN ('CONFIRMADA', 'EM_FILA', 'EM_ATENDIMENTO') LIMIT 1", [$id]) !== false) {
                throw new ErroDominio('TEM_MARCACOES', t('dependentes.tem_marcacoes'));
            }
            // Sem marcações não há razão para guardar nada desta pessoa.
            $this->db->valor('SELECT 1 FROM marcacoes WHERE dependente_id = ? LIMIT 1', [$id]) === false
                ? $this->db->executar('DELETE FROM dependentes WHERE id = ?', [$id])
                : $this->db->actualizar('dependentes', $id, ['removido_em' => date('Y-m-d H:i:s')]);
            $this->auditoria->registar('conta.dependente_removido', 'utentes', $utente, ['nome_completo' => $antes['nome_completo']]);
        });
    }

    /**
     * @param array<string, mixed> $dados
     * @param array<string, string> $mais regras
     * @return array<string, mixed>
     */
    private function validar(array $dados, array $mais = []): array
    {
        $limpos = $this->validator->validar($dados, [
            'nome_completo' => 'obrigatorio|texto|min:5|max:150',
            'data_nascimento' => 'obrigatorio|data|passado',
            'parentesco' => 'obrigatorio|em:' . implode(',', self::PARENTESCOS),
        ] + $mais);
        // O documento é facultativo; se houver número, tem de estar certo.
        $documento = texto_ou_nulo($dados['numero_documento'] ?? null) === null ? ['tipo_documento_id' => null, 'numero_documento' => null] : $this->contas->documento($dados);

        return $limpos + $documento;
    }

    /** @return array<string, mixed> com a conta do responsável trancada, como em tudo o que mexe nas marcações dela */
    private function obter(int $utente, int $id): array
    {
        $this->trancar($utente);

        return $this->db->linha('SELECT nome_completo, data_nascimento, parentesco, tipo_documento_id, numero_documento FROM dependentes WHERE id = ? AND utente_id = ? AND removido_em IS NULL', [$id, $utente]) ?? throw new NaoEncontrado();
    }

    private function trancar(int $utente): void
    {
        $this->db->linha("SELECT id FROM utentes WHERE id = ? AND estado = 'ACTIVO' FOR UPDATE", [$utente]) ?? throw new NaoEncontrado();
    }
}
