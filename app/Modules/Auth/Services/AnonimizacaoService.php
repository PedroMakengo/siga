<?php

declare(strict_types=1);

namespace App\Modules\Auth\Services;

use App\Core\Database;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\NaoEncontrado;

/** Protecção de dados (SDD 11 §11.4): dar os dados ao próprio, eliminar a conta e cumprir a retenção. As contagens das métricas mantêm-se. */
final class AnonimizacaoService
{
    private const ANOS_AUDITORIA = 5;
    private const LOTE = 2000;

    public function __construct(
        private readonly Database $db,
        private readonly ParametroService $parametros,
        private readonly AuditoriaService $auditoria,
    ) {
    }

    /** Não se pode anular. Com marcações por atender é preciso cancelá-las primeiro. */
    public function eliminar(int $id, ?string $motivo = null): void
    {
        $this->db->transaccao(function () use ($id, $motivo): void {
            // Trancar o utente impede que se marque ao mesmo tempo.
            $conta = $this->db->linha("SELECT id FROM utentes WHERE id = ? AND estado <> 'ELIMINADO' FOR UPDATE", [$id]) ?? throw new NaoEncontrado();
            if ($this->db->valor("SELECT 1 FROM marcacoes WHERE utente_id = ? AND estado IN ('RESERVADA', 'CONFIRMADA', 'EM_FILA', 'EM_ATENDIMENTO') LIMIT 1", [$conta['id']]) !== false) {
                throw new ErroDominio('TEM_MARCACOES', t('conta.eliminar_tem_marcacoes'));
            }
            // O endereço .invalid nunca existe, por isso nada pode voltar a ser enviado.
            $this->db->executar("UPDATE utentes SET nome_completo = ?, numero_documento = CONCAT('X', id), nif = NULL, data_nascimento = '1900-01-01', genero = NULL,
                    email = CONCAT('eliminado-', id, '@siga.invalid'), telemovel = CONCAT('X', id), senha_hash = '!', email_verificado_em = NULL, telemovel_verificado_em = NULL, prioritario = 0, consentiu_saude_em = NULL,
                    suspenso_ate = NULL, motivo_bloqueio = NULL, estado = 'ELIMINADO', anonimizado_em = NOW() WHERE id = ?", [t('conta.eliminada_nome'), $id]);
            $this->marcacoes('m.utente_id = ?', [$id]);
            $this->dependentes('utente_id = ?', $id);
            foreach (['tokens', 'sessoes', 'notificacoes'] as $tabela) {
                $this->db->executar("DELETE FROM {$tabela} WHERE utente_id = ?", [$id]);
            }
            // Fica o que se fez e quando, sem os valores.
            $this->db->executar("UPDATE auditoria SET dados_antes = NULL, dados_depois = NULL WHERE entidade = 'utentes' AND entidade_id = ?", [$id]);
            $this->db->executar("UPDATE auditoria SET ip = NULL, user_agent = NULL WHERE actor_tipo = 'UTENTE' AND actor_id = ?", [$id]);
            $this->auditoria->registar('utente.eliminado', 'utentes', $id, null, $motivo === null ? null : ['motivo' => $motivo]);
        }, 3);
    }

    /** @return array<string, mixed> tudo o que o sistema guarda sobre a pessoa */
    public function exportar(int $id): array
    {
        $conta = $this->db->linha('SELECT u.nome_completo, t.nome AS tipo_documento, u.numero_documento, u.nif, u.data_nascimento, u.email, u.telemovel, u.email_verificado_em, u.telemovel_verificado_em,
            u.aceitou_termos_em, u.suspenso_ate, u.criado_em FROM utentes u LEFT JOIN tipos_documento t ON t.id = u.tipo_documento_id WHERE u.id = ?', [$id]) ?? throw new NaoEncontrado();
        $this->auditoria->registar('conta.dados_exportados', 'utentes', $id);

        $saude = [
            'consentimento_saude_em' => $this->db->valor('SELECT consentiu_saude_em FROM utentes WHERE id = ?', [$id]),
            'pessoas_a_cargo' => $this->db->linhas('SELECT d.nome_completo, d.data_nascimento, d.parentesco, t.nome AS tipo_documento, d.numero_documento, d.consentiu_em, d.criado_em, d.removido_em
                FROM dependentes d LEFT JOIN tipos_documento t ON t.id = d.tipo_documento_id WHERE d.utente_id = ? ORDER BY d.id', [$id]),
        ];

        return [
            'exportado_em' => date('c'),
            'conta' => $conta,
            ...$saude,
            'marcacoes' => $this->db->linhas('SELECT m.codigo, m.nome_snapshot AS nome, s.nome AS servico, p.nome AS posto, m.data, m.hora, m.estado, m.observacoes, m.motivo_cancelamento, m.confirmada_em, m.checkin_em, m.cancelada_em, m.criado_em,
                    a.nota AS avaliacao, a.comentario AS avaliacao_comentario
                FROM marcacoes m JOIN servicos s ON s.id = m.servico_id JOIN postos p ON p.id = m.posto_id LEFT JOIN avaliacoes a ON a.marcacao_id = m.id WHERE m.utente_id = ? ORDER BY m.id', [$id]),
            'mensagens' => $this->db->linhas('SELECT canal, destino, assunto, estado, enviada_em, criado_em FROM notificacoes WHERE utente_id = ? ORDER BY id', [$id]),
            'sessoes' => $this->db->linhas('SELECT INET6_NTOA(ip) AS ip, user_agent, criada_em, ultima_actividade_em FROM sessoes WHERE utente_id = ? ORDER BY id', [$id]),
        ];
    }

    /** Retira os dados pessoais das marcações antigas. Corre todos os dias. @return int marcações anonimizadas */
    public function aplicarRetencao(): int
    {
        $limite = date('Y-m-d', (int) strtotime('-' . $this->parametros->inteiro('retencao_meses') . ' months'));
        $total = 0;
        do {
            $ids = array_column($this->db->linhas("SELECT id FROM marcacoes WHERE data < ? AND (documento_snapshot <> '' OR nome_snapshot <> ?) ORDER BY id LIMIT " . self::LOTE, [$limite, t('conta.eliminada_nome')]), 'id');
            if ($ids !== []) {
                $this->db->transaccao(fn () => $this->marcacoes('m.id IN (' . implode(',', array_map(intval(...), $ids)) . ')', []));
            }
            $total += count($ids);
        } while (count($ids) === self::LOTE);
        $this->dependentes('removido_em < ?', $limite);
        $this->db->executar('UPDATE senhas SET nome_walkin = NULL WHERE data < ? AND nome_walkin IS NOT NULL', [$limite]);
        $this->db->executar('DELETE FROM notificacoes WHERE criado_em < ?', [$limite]);
        $this->db->executar('DELETE FROM auditoria WHERE criado_em < NOW() - INTERVAL ' . self::ANOS_AUDITORIA . ' YEAR');

        return $total;
    }

    /** Os que ainda têm marcações ficam, sem se saber de quem são. */
    private function dependentes(string $onde, int|string $valor): void
    {
        $this->db->executar("DELETE FROM dependentes WHERE {$onde} AND NOT EXISTS (SELECT 1 FROM marcacoes m WHERE m.dependente_id = dependentes.id)", [$valor]);
        $this->db->executar("UPDATE dependentes SET nome_completo = ?, data_nascimento = '1900-01-01', parentesco = 'OUTRO', tipo_documento_id = NULL, numero_documento = NULL, removido_em = COALESCE(removido_em, NOW()) WHERE {$onde}", [t('conta.eliminada_nome'), $valor]);
    }

    /** @param list<mixed> $parametros */
    private function marcacoes(string $onde, array $parametros): void
    {
        // As senhas de antes de uma transferência também têm o nome.
        $this->db->executar("UPDATE senhas s JOIN senhas u ON u.id = s.id OR u.transferida_de = s.id JOIN marcacoes m ON m.id = u.marcacao_id SET s.nome_walkin = NULL WHERE {$onde}", $parametros);
        $this->db->executar("UPDATE avaliacoes a JOIN marcacoes m ON m.id = a.marcacao_id SET a.comentario = NULL WHERE {$onde}", $parametros);
        $this->db->executar("UPDATE marcacoes m SET m.nome_snapshot = ?, m.documento_snapshot = '', m.observacoes = NULL, m.motivo_cancelamento = NULL WHERE {$onde}", [t('conta.eliminada_nome'), ...$parametros]);
    }
}
