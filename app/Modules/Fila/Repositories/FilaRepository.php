<?php

declare(strict_types=1);

namespace App\Modules\Fila\Repositories;

use App\Core\Database;
use App\Modules\Fila\Services\OrdemFila;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Senhas e sessões de balcão. Todas as horas ficam no fuso do servidor; só `data` é o dia do posto.
 * Quem precisa do utente tranca-o primeiro; depois a sessão do balcão e só então a senha.
 */
final class FilaRepository
{
    private const COLUNAS = 's.*, sv.nome AS servico, sv.duracao_min, sv.documentos_necessarios, b.numero AS balcao, p.nome AS posto, p.codigo AS posto_codigo, p.tipo AS posto_tipo, p.fuso_horario,
        COALESCE(m.nome_snapshot, s.nome_walkin) AS nome, m.codigo, m.data AS data_marcada, TIME_FORMAT(m.hora, \'%H:%i\') AS hora_marcada, m.utente_id, m.observacoes,
        pr.id AS profissional_id, pr.nome AS medico';
    private const DE = 'FROM senhas s JOIN servicos sv ON sv.id = s.servico_id JOIN postos p ON p.id = s.posto_id
        LEFT JOIN balcoes b ON b.id = s.balcao_id LEFT JOIN marcacoes m ON m.id = s.marcacao_id
        LEFT JOIN profissionais pr ON pr.id = m.profissional_id AND m.servico_id = s.servico_id'; // depois de transferida, a senha já não é do médico da marcação

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, mixed>|null posto activo */
    public function posto(int $id): ?array
    {
        return $this->db->linha('SELECT id, codigo, nome, tipo, fuso_horario, racio_walkin FROM postos WHERE id = ? AND activo = 1', [$id]);
    }

    /** @param array<string, mixed> $posto */
    public static function hoje(array $posto): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($posto['fuso_horario'])))->format('Y-m-d');
    }

    /** @return array<string, mixed>|null */
    public function senha(int $id): ?array
    {
        return $this->db->linha('SELECT ' . self::COLUNAS . ' ' . self::DE . ' WHERE s.id = ?', [$id]);
    }

    /** @return array<string, mixed>|null */
    public function porToken(string $token): ?array
    {
        return $this->db->linha('SELECT ' . self::COLUNAS . ' ' . self::DE . ' WHERE s.token = ?', [$token]);
    }

    /** @return array<string, mixed>|null */
    public function daMarcacao(int $marcacao): ?array
    {
        return $this->db->linha('SELECT ' . self::COLUNAS . ' ' . self::DE . ' WHERE s.marcacao_id = ?', [$marcacao]);
    }

    /** Próximo número da letra. A linha fica trancada até ao fim da transacção, por isso não há repetidos. */
    public function proximoNumero(int $posto, string $data, string $letra): int
    {
        $this->db->executar('INSERT INTO sequencias_senha (posto_id, data, letra, ultimo) VALUES (?, ?, ?, 1) ON DUPLICATE KEY UPDATE ultimo = ultimo + 1', [$posto, $data, $letra]);

        return (int) $this->db->valor('SELECT ultimo FROM sequencias_senha WHERE posto_id = ? AND data = ? AND letra = ?', [$posto, $data, $letra]);
    }

    /** Senhas sem marcação já dadas hoje. As de quem chegou atrasado a uma marcação e as transferidas não gastam a quota. @return array<int, int> */
    public function presenciaisDadas(int $posto, string $data): array
    {
        return array_map(intval(...), array_column($this->db->linhas(
            "SELECT servico_id, COUNT(*) AS n FROM senhas
              WHERE posto_id = ? AND data = ? AND tipo = 'WALKIN' AND marcacao_id IS NULL AND transferida_de IS NULL GROUP BY servico_id",
            [$posto, $data],
        ), 'n', 'servico_id'));
    }

    /**
     * Quem está à espera, pela ordem em que vai ser chamado (RN-20).
     *
     * @param array<string, mixed> $posto
     * @param list<int> $servicos
     * @param array{id: int, funcionario: int, servicos: list<int>}|null $medico quem está a chamar (RF-76)
     * @param bool $todas também as que só o médico da marcação pode chamar, para quem vê a fila sem chamar
     * @return list<array<string, mixed>>
     */
    public function espera(array $posto, array $servicos, ?array $medico = null, bool $todas = true): array
    {
        if ($medico !== null) {
            $servicos = array_intersect($servicos, $medico['servicos']);
        }
        if ($servicos === [] && $medico === null) {
            return [];
        }
        $em = implode(',', array_map(intval(...), $servicos)) ?: '0';
        $quem = match (true) {
            // Os seus pacientes, em qualquer consultório, e as senhas sem médico das consultas que faz.
            $medico !== null => "(pr.id = {$medico['id']} OR (pr.id IS NULL AND s.servico_id IN ({$em})))",
            $todas => "s.servico_id IN ({$em})",
            // Um médico que não entra no SIGA precisa de quem chame por ele.
            default => "s.servico_id IN ({$em}) AND (pr.id IS NULL OR NOT EXISTS (SELECT 1 FROM funcionarios fm WHERE fm.id = pr.funcionario_id AND fm.activo = 1))",
        };
        $dia = [$posto['id'], self::hoje($posto)];
        $chamadas = $this->db->linhas(
            "SELECT tipo, prioritario FROM senhas WHERE posto_id = ? AND data = ? AND " . ($medico === null ? "servico_id IN ({$em})" : "funcionario_id = {$medico['funcionario']}") . " AND chamada_em IS NOT NULL
              ORDER BY chamada_em DESC, id DESC LIMIT " . (int) $posto['racio_walkin'],
            $dia,
        );

        return OrdemFila::ordenar(
            $this->db->linhas('SELECT ' . self::COLUNAS . ' ' . self::DE . " WHERE s.posto_id = ? AND s.data = ? AND s.estado = 'EM_ESPERA' AND {$quem}", $dia),
            OrdemFila::seguidos($chamadas),
            (int) $posto['racio_walkin'],
            date('Y-m-d H:i:s'),
        );
    }

    /** Marcações de hoje ainda sem senha, pela hora. As faltas também: quem chega tarde pode receber uma senha. @return list<array<string, mixed>> */
    public function porChegar(int $posto, string $data): array
    {
        return $this->db->linhas(
            "SELECT m.codigo, m.nome_snapshot AS nome, m.documento_snapshot AS documento, sv.nome AS servico, pr.nome AS medico, TIME_FORMAT(m.hora, '%H:%i') AS hora, m.estado
               FROM marcacoes m JOIN servicos sv ON sv.id = m.servico_id LEFT JOIN profissionais pr ON pr.id = m.profissional_id LEFT JOIN senhas s ON s.marcacao_id = m.id
              WHERE m.posto_id = ? AND m.data = ? AND m.estado IN ('CONFIRMADA', 'FALTOU') AND s.id IS NULL ORDER BY m.hora, m.id",
            [$posto, $data],
        );
    }

    /** @return list<int> serviços que alguém pode ter em fila no posto */
    public function servicosDoPosto(int $posto): array
    {
        return array_map(intval(...), array_column($this->db->linhas('SELECT servico_id FROM posto_servicos WHERE posto_id = ?', [$posto]), 'servico_id'));
    }

    /** @return list<int> */
    public function servicosDoBalcao(int $balcao): array
    {
        return array_map(intval(...), array_column($this->db->linhas('SELECT servico_id FROM balcao_servicos WHERE balcao_id = ? ORDER BY servico_id', [$balcao]), 'servico_id'));
    }

    /** Quantos podem chamar este serviço agora. Um médico só conta para as consultas que faz. */
    public function balcoesAbertos(int $posto, int $servico): int
    {
        return (int) $this->db->valor(
            "SELECT COUNT(*) FROM sessoes_balcao sb JOIN balcoes b ON b.id = sb.balcao_id JOIN balcao_servicos bs ON bs.balcao_id = b.id AND bs.servico_id = ?
              WHERE b.posto_id = ? AND sb.fim IS NULL AND sb.estado = 'DISPONIVEL'
                AND NOT EXISTS (SELECT 1 FROM profissionais pr WHERE pr.funcionario_id = sb.funcionario_id AND pr.activo = 1
                    AND NOT EXISTS (SELECT 1 FROM profissional_servicos ps WHERE ps.profissional_id = pr.id AND ps.servico_id = bs.servico_id))",
            [$servico, $posto],
        );
    }

    /** Se o médico tem um consultório aberto no posto; null se ele não entra no SIGA e outra pessoa chama por ele. */
    public function medicoAberto(int $medico, int $posto): ?bool
    {
        $conta = $this->db->valor('SELECT p.funcionario_id FROM profissionais p JOIN funcionarios f ON f.id = p.funcionario_id AND f.activo = 1 WHERE p.id = ?', [$medico]);

        return $conta === false ? null : $this->db->valor(
            "SELECT 1 FROM sessoes_balcao sb JOIN balcoes b ON b.id = sb.balcao_id WHERE sb.funcionario_id = ? AND b.posto_id = ? AND sb.fim IS NULL AND sb.estado = 'DISPONIVEL'",
            [$conta, $posto],
        ) !== false;
    }

    /** Muda a senha só se ainda estiver neste estado. @param array<string, mixed> $dados */
    public function passar(int $id, string $de, array $dados): bool
    {
        $campos = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($dados)));

        return $this->db->executar("UPDATE senhas SET {$campos} WHERE id = ? AND estado = ?", [...array_values($dados), $id, $de])->rowCount() === 1;
    }

    /** @return array<string, mixed>|null a sessão por fechar do funcionário */
    public function sessao(int $funcionario, bool $trancar = false): ?array
    {
        return $this->db->linha(
            'SELECT sb.id, sb.balcao_id, sb.estado, sb.motivo_pausa, sb.inicio, b.numero AS balcao, b.posto_id, p.nome AS posto, p.fuso_horario, p.racio_walkin
               FROM sessoes_balcao sb JOIN balcoes b ON b.id = sb.balcao_id JOIN postos p ON p.id = b.posto_id
              WHERE sb.funcionario_id = ? AND sb.fim IS NULL' . ($trancar ? ' FOR UPDATE OF sb' : ''),
            [$funcionario],
        );
    }

    /** @return array<int, string> quem tem hoje cada balcão aberto, sem contar com o próprio */
    public function ocupados(int $excepto): array
    {
        return array_column($this->db->linhas('SELECT sb.balcao_id, f.nome FROM sessoes_balcao sb JOIN funcionarios f ON f.id = sb.funcionario_id
            WHERE sb.fim IS NULL AND sb.inicio >= CURDATE() AND sb.funcionario_id <> ?', [$excepto]), 'nome', 'balcao_id');
    }

    /** @return array<string, mixed>|null a senha que está a ser chamada ou atendida no balcão */
    public function actual(int $balcao): ?array
    {
        return $this->db->linha('SELECT ' . self::COLUNAS . ' ' . self::DE . " WHERE s.balcao_id = ? AND s.estado IN ('CHAMADA', 'EM_ATENDIMENTO') ORDER BY s.id DESC LIMIT 1", [$balcao]);
    }

    /**
     * Fecha o que ficou aberto em dias anteriores. A sessão acaba na última actividade, para não contar a noite como trabalho.
     */
    public function fecharSessoesAntigas(): int
    {
        return $this->db->executar(
            "UPDATE sessoes_balcao sb SET sb.fim = GREATEST(sb.inicio, COALESCE((
                SELECT MAX(COALESCE(s.fim_atendimento_em, s.ultima_chamada_em)) FROM senhas s
                 WHERE s.balcao_id = sb.balcao_id AND s.funcionario_id = sb.funcionario_id AND s.ultima_chamada_em BETWEEN sb.inicio AND DATE(sb.inicio) + INTERVAL 1 DAY), sb.inicio))
              WHERE sb.fim IS NULL AND sb.inicio < CURDATE()",
        )->rowCount();
    }
}
