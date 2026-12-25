<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Repositories;

use App\Core\Contexto;
use App\Core\Database;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Pagina;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Quem muda marcações tranca sempre pela mesma ordem, para não haver impasses:
 * utente, serviço, posto, médico e só depois as vagas, por id. O gerador de vagas também tranca o posto antes das vagas.
 */
final class MarcacaoRepository
{
    private const COLUNAS = 'm.*, p.nome AS posto, p.codigo AS posto_codigo, p.tipo AS posto_tipo, p.morada, p.municipio, p.provincia, p.latitude, p.longitude,
        p.telefone AS posto_telefone, p.fuso_horario, e.nome AS entidade, s.nome AS servico, s.duracao_min, s.documentos_necessarios, s.custo_indicativo,
        pr.nome AS medico, pr.especialidade, IF(m.dependente_id IS NULL, NULL, (SELECT ur.nome_completo FROM utentes ur WHERE ur.id = m.utente_id)) AS responsavel';
    private const DE = 'FROM marcacoes m JOIN postos p ON p.id = m.posto_id JOIN entidades e ON e.id = p.entidade_id JOIN servicos s ON s.id = m.servico_id
        LEFT JOIN profissionais pr ON pr.id = m.profissional_id';
    private const PROXIMAS = "(m.estado IN ('EM_FILA', 'EM_ATENDIMENTO') OR (m.estado = 'CONFIRMADA' AND m.data >= CURDATE())
        OR (m.estado = 'RESERVADA' AND m.expira_em > NOW()))";

    public function __construct(private readonly Database $db, private readonly Contexto $contexto)
    {
    }

    /** @return array<string, mixed>|null */
    public function trancarUtente(int $id): ?array
    {
        return $this->db->linha(
            'SELECT id, nome_completo, tipo_documento_id, numero_documento, data_nascimento, email, telemovel, email_verificado_em, suspenso_ate, estado, consentiu_saude_em FROM utentes WHERE id = ? FOR UPDATE',
            [$id],
        );
    }

    /** @return array<string, mixed>|null uma pessoa a cargo deste utente */
    public function dependente(int $id, int $utente): ?array
    {
        return $this->db->linha('SELECT id, nome_completo, numero_documento, data_nascimento FROM dependentes WHERE id = ? AND utente_id = ? AND removido_em IS NULL', [$id, $utente]);
    }

    public function tipoDoPosto(int $posto): string
    {
        return (string) $this->db->valor('SELECT tipo FROM postos WHERE id = ?', [$posto]);
    }

    public function idadeMinima(int $servico): int
    {
        return (int) $this->db->valor('SELECT idade_minima FROM servicos WHERE id = ?', [$servico]);
    }

    /**
     * RF-80: se este funcionário é o médico da marcação. Quando ela não tem médico, ou ele não usa o SIGA, vale quem a está a atender.
     */
    public function atende(int $marcacao, int $funcionario): bool
    {
        return $this->db->valor("SELECT 1 FROM marcacoes m LEFT JOIN profissionais pr ON pr.id = m.profissional_id LEFT JOIN funcionarios f ON f.id = pr.funcionario_id AND f.activo = 1
              WHERE m.id = ? AND (f.id = ? OR (f.id IS NULL AND EXISTS (SELECT 1 FROM senhas s WHERE s.marcacao_id = m.id AND s.funcionario_id = ? AND s.estado IN ('CHAMADA', 'EM_ATENDIMENTO'))))", [$marcacao, $funcionario, $funcionario]) !== false;
    }

    /** Impede que o serviço ou o posto sejam desactivados enquanto se marca. */
    public function trancarConfiguracao(int $servico, int $posto): void
    {
        $this->db->linha('SELECT id FROM servicos WHERE id = ? FOR SHARE', [$servico]);
        $this->db->linha('SELECT id FROM postos WHERE id = ? FOR SHARE', [$posto]);
    }

    /** @return array<string, mixed>|null */
    public function vaga(int $id): ?array
    {
        return $this->db->linha('SELECT id, posto_id, servico_id, profissional_id FROM vagas WHERE id = ?', [$id]);
    }

    /** RN-23: duas marcações para o mesmo médico esperam uma pela outra. */
    public function trancarMedico(int $id): void
    {
        $this->db->linha('SELECT id FROM profissionais WHERE id = ? FOR UPDATE', [$id]);
    }

    /** RN-23: o médico já tem alguém que se sobrepõe a esta vaga, em qualquer serviço ou posto. Só é certo com o médico trancado. */
    public function medicoOcupado(int $medico, int $vaga, int $excepto): bool
    {
        return $this->db->valor(
            "SELECT 1 FROM vagas v JOIN marcacoes m ON m.profissional_id = ? AND m.data = v.data AND m.hora < v.hora_fim AND m.id <> ? JOIN vagas o ON o.id = m.vaga_id AND o.hora_fim > v.hora_inicio
              WHERE v.id = ? AND (m.estado IN ('CONFIRMADA', 'EM_FILA', 'EM_ATENDIMENTO') OR (m.estado = 'RESERVADA' AND m.expira_em > NOW())) LIMIT 1",
            [$medico, $excepto, $vaga],
        ) !== false;
    }

    public function nomeDoMedico(int $id): string
    {
        return (string) $this->db->valor('SELECT nome FROM profissionais WHERE id = ?', [$id]);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<string, mixed>> por id
     */
    public function trancarVagas(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        $lugares = implode(', ', array_fill(0, count($ids), '?'));

        return array_column($this->db->linhas(
            "SELECT id, posto_id, servico_id, data, TIME_FORMAT(hora_inicio, '%H:%i') AS hora FROM vagas WHERE id IN ({$lugares}) ORDER BY id FOR UPDATE",
            $ids,
        ), null, 'id');
    }

    /** RN-08. Devolve false se a vaga estiver esgotada ou bloqueada. */
    public function ocuparVaga(int $id): bool
    {
        return $this->db->executar('UPDATE vagas SET ocupadas = ocupadas + 1 WHERE id = ? AND bloqueada = 0 AND ocupadas < capacidade', [$id])->rowCount() === 1;
    }

    public function libertarVaga(int $id): void
    {
        // O MySQL avalia da esquerda para a direita: a capacidade já vê o novo valor de `ocupadas`.
        $this->db->executar(
            'UPDATE vagas SET ocupadas = ocupadas - 1, capacidade = GREATEST(COALESCE(capacidade_prevista, capacidade), ocupadas) WHERE id = ? AND ocupadas > 0',
            [$id],
        );
    }

    /** @return list<array<string, mixed>> reservas do utente, mesmo as que já expiraram */
    public function reservas(int $utente): array
    {
        return $this->db->linhas("SELECT id, vaga_id, data, hora FROM marcacoes WHERE utente_id = ? AND estado = 'RESERVADA'", [$utente]);
    }

    /** @return list<array<string, mixed>> */
    public function reservasExpiradas(?int $posto, ?int $servico): array
    {
        return $this->db->linhas(
            "SELECT id, utente_id FROM marcacoes WHERE estado = 'RESERVADA' AND expira_em <= NOW()
                AND (? IS NULL OR posto_id = ?) AND (? IS NULL OR servico_id = ?) ORDER BY expira_em LIMIT 200",
            [$posto, $posto, $servico, $servico],
        );
    }

    /** @return list<int> ordens já usadas pelo utente nesse serviço e semana (RN-01) */
    public function ordensUsadas(int $utente, int $servico, int $semana, int $excepto): array
    {
        return array_map(intval(...), array_column($this->db->linhas(
            'SELECT ordem_semanal FROM marcacoes WHERE utente_id = ? AND servico_id = ? AND ano_semana = ? AND ordem_semanal IS NOT NULL AND id <> ?',
            [$utente, $servico, $semana, $excepto],
        ), 'ordem_semanal'));
    }

    public function codigoExiste(string $codigo): bool
    {
        return $this->db->valor('SELECT 1 FROM marcacoes WHERE codigo = ?', [$codigo]) !== false;
    }

    /** @param array<string, mixed> $dados */
    public function inserirReserva(array $dados, int $minutos): int
    {
        $id = $this->db->inserir('marcacoes', $dados + ['estado' => EstadoMarcacao::Reservada->value]);
        $this->db->executar('UPDATE marcacoes SET expira_em = NOW() + INTERVAL ? MINUTE WHERE id = ?', [$minutos, $id]);

        return $id;
    }

    /** @param array<string, mixed> $dados */
    public function inserirConfirmada(array $dados): int
    {
        return $this->db->inserir('marcacoes', $dados + ['estado' => EstadoMarcacao::Confirmada->value, 'confirmada_em' => date('Y-m-d H:i:s')]);
    }

    /** @return int|null a marcação que este pedido já criou */
    public function porChave(int $utente, string $chave): ?int
    {
        $id = $this->db->valor('SELECT id FROM marcacoes WHERE utente_id = ? AND idempotency_key = ?', [$utente, $chave]);

        return $id === false ? null : (int) $id;
    }

    /** @param array<string, mixed> $dados */
    public function actualizar(int $id, array $dados): void
    {
        $this->db->actualizar('marcacoes', $id, $dados);
    }

    public function historico(int $marcacao, ?EstadoMarcacao $de, EstadoMarcacao $para, ?string $quandoDe = null, ?string $quandoPara = null, bool $sistema = false): void
    {
        $this->db->inserir('marcacao_historico', ['marcacao_id' => $marcacao, 'estado_de' => $de?->value, 'estado_para' => $para->value,
            'data_hora_de' => $quandoDe, 'data_hora_para' => $quandoPara, 
            'actor_tipo' => $sistema ? 'SISTEMA' : $this->contexto->actorTipo, 'actor_id' => $sistema ? null : $this->contexto->actorId]);
    }

    /** @return list<array<string, mixed>> */
    public function linhaDoTempo(int $marcacao): array
    {
        return $this->db->linhas(
            'SELECT estado_de, estado_para, data_hora_de, data_hora_para, criado_em FROM marcacao_historico WHERE marcacao_id = ? ORDER BY id',
            [$marcacao],
        );
    }

    /** @return array<string, mixed>|null só se for deste utente */
    public function doUtente(int $id, int $utente): ?array
    {
        return $this->db->linha(
            'SELECT ' . self::COLUNAS . ', GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), m.expira_em)) AS segundos ' . self::DE . ' WHERE m.id = ? AND m.utente_id = ?',
            [$id, $utente],
        );
    }

    /** @return array<string, mixed>|null de qualquer utente: só para tarefas do sistema e do backoffice */
    public function porId(int $id): ?array
    {
        return $this->db->linha('SELECT ' . self::COLUNAS . ' ' . self::DE . ' WHERE m.id = ?', [$id]);
    }

    /** @return array<string, mixed>|null de qualquer utente: para a recepção */
    public function porCodigo(string $codigo): ?array
    {
        return $this->db->linha('SELECT ' . self::COLUNAS . ' ' . self::DE . ' WHERE m.codigo = ?', [$codigo]);
    }

    /** Muda o estado, se ainda for o esperado, e regista-o no histórico. @param array<string, mixed> $mais */
    public function passar(int $id, EstadoMarcacao $de, EstadoMarcacao $para, array $mais = [], bool $sistema = false): bool
    {
        $dados = ['estado' => $para->value] + $mais;
        $campos = implode(', ', array_map(static fn (string $c): string => "{$c} = ?", array_keys($dados)));
        if ($this->db->executar("UPDATE marcacoes SET {$campos} WHERE id = ? AND estado = ?", [...array_values($dados), $id, $de->value])->rowCount() !== 1) {
            return false;
        }
        $this->historico($id, $de, $para, sistema: $sistema);

        return true;
    }

    /** Tranca, antes do posto, quem lá tem marcações nesses dias. */
    public function trancarUtentesDoPosto(int $posto, string $de, string $ate): void
    {
        $this->db->linhas(
            "SELECT id FROM utentes WHERE id IN (SELECT utente_id FROM marcacoes WHERE posto_id = ? AND data BETWEEN ? AND ? AND estado IN ('RESERVADA', 'CONFIRMADA'))
              ORDER BY id FOR UPDATE",
            [$posto, $de, $ate],
        );
    }

    /**
     * As que perdem o lugar: primeiro as reservas por confirmar, depois as últimas a ser marcadas.
     *
     * @param array<int, int> $semLugar vaga => quantas a mais
     * @return list<array<string, mixed>> por data e hora
     */
    public function semLugar(array $semLugar): array
    {
        $linhas = [];
        foreach ($semLugar as $vaga => $quantas) {
            array_push($linhas, ...$this->db->linhas(
                "SELECT m.id, m.utente_id, m.vaga_id, m.servico_id, m.profissional_id, m.estado, m.data, m.hora, v.hora_fim FROM marcacoes m JOIN vagas v ON v.id = m.vaga_id
                  WHERE m.vaga_id = ? AND m.estado IN ('RESERVADA', 'CONFIRMADA') ORDER BY m.estado = 'CONFIRMADA', m.id DESC LIMIT " . $quantas,
                [$vaga],
            ));
        }
        usort($linhas, static fn (array $a, array $b): int => [$a['data'], $a['hora'], $a['id']] <=> [$b['data'], $b['hora'], $b['id']]);

        return $linhas;
    }

    /** @return list<int> confirmadas que começam nas próximas horas, à hora do posto, e que ainda não têm lembrete para essa data */
    public function porLembrar(int $horas): array
    {
        $ids = [];
        foreach ($this->horasLocais() as $fuso => $agora) {
            array_push($ids, ...array_column($this->db->linhas(
                "SELECT m.id FROM marcacoes m JOIN postos p ON p.id = m.posto_id
                  WHERE m.estado = 'CONFIRMADA' AND p.fuso_horario = ? AND m.data BETWEEN DATE(?) AND DATE(? + INTERVAL ? HOUR)
                    AND TIMESTAMP(m.data, m.hora) > ? AND TIMESTAMP(m.data, m.hora) <= ? + INTERVAL ? HOUR
                    AND NOT EXISTS (SELECT 1 FROM notificacoes n WHERE n.marcacao_id = m.id AND n.modelo_chave = 'marcacao_lembrete'
                        AND n.chave_unica LIKE CONCAT('lembrete:', m.id, ':', m.data, ' ', m.hora, ':%'))
                  ORDER BY m.data, m.hora, m.id LIMIT 500",
                [$fuso, $agora, $agora, $horas, $agora, $agora, $horas],
            ), 'id'));
        }

        return array_map(intval(...), $ids);
    }

    /** @return list<array<string, mixed>> confirmadas cuja tolerância já passou, com a do posto se a tiver */
    public function vencidas(): array
    {
        $linhas = [];
        foreach ($this->horasLocais() as $fuso => $agora) {
            array_push($linhas, ...$this->db->linhas(
                "SELECT m.id, m.utente_id, m.data, m.hora FROM marcacoes m JOIN postos p ON p.id = m.posto_id
                   JOIN parametros g ON g.chave = 'tolerancia_atraso_min' AND g.posto_id = 0
                   LEFT JOIN parametros l ON l.chave = 'tolerancia_atraso_min' AND l.posto_id = p.id
                  WHERE m.estado = 'CONFIRMADA' AND p.fuso_horario = ? AND m.data <= DATE(?)
                    AND TIMESTAMP(m.data, m.hora) + INTERVAL COALESCE(l.valor, g.valor) MINUTE < ?
                  ORDER BY m.data, m.hora, m.id LIMIT 500",
                [$fuso, $agora, $agora],
            ));
        }

        return $linhas;
    }

    public function marcarFalta(int $id, string $data, string $hora): bool
    {
        return $this->db->executar("UPDATE marcacoes SET estado = 'FALTOU' WHERE id = ? AND estado = 'CONFIRMADA' AND data = ? AND hora = ?", [$id, $data, $hora])->rowCount() === 1;
    }

    /** Faltas dentro da janela e depois da última suspensão. */
    public function contarFaltas(int $utente, int $dias): int
    {
        return (int) $this->db->valor(
            "SELECT COUNT(*) FROM marcacoes m JOIN utentes u ON u.id = m.utente_id
              WHERE m.utente_id = ? AND m.estado IN ('FALTOU', 'AUSENTE') AND m.data >= CURDATE() - INTERVAL ? DAY
                AND (u.faltas_desde IS NULL OR TIMESTAMP(m.data, m.hora) > u.faltas_desde)",
            [$utente, $dias],
        );
    }

    /** @return array<string, string> fuso => data e hora actuais nos postos que o usam */
    private function horasLocais(): array
    {
        $horas = [];
        foreach (array_column($this->db->linhas('SELECT DISTINCT fuso_horario FROM postos'), 'fuso_horario') as $fuso) {
            $horas[$fuso] = (new DateTimeImmutable('now', new DateTimeZone($fuso)))->format('Y-m-d H:i:s');
        }

        return $horas;
    }

    public function listar(int $utente, bool $proximas, ?string $estado, mixed $pagina): Pagina
    {
        return Pagina::ler(
            $this->db,
            self::COLUNAS,
            self::DE . ' WHERE m.utente_id = ? AND ' . ($proximas ? self::PROXIMAS : 'NOT ' . self::PROXIMAS . " AND m.estado NOT IN ('RESERVADA', 'EXPIRADA')")
                . ' AND (? IS NULL OR m.estado = ?)',
            $proximas ? 'm.data, m.hora, m.id' : 'm.data DESC, m.hora DESC, m.id DESC',
            [$utente, $estado, $estado],
            $pagina,
        );
    }

    /** @return list<array<string, mixed>> marcações confirmadas do serviço, de hoje em diante */
    public function futuras(int $utente, int $servico): array
    {
        return $this->db->linhas(
            'SELECT ' . self::COLUNAS . ' ' . self::DE . " WHERE m.utente_id = ? AND m.servico_id = ? AND m.estado = 'CONFIRMADA' AND m.data >= CURDATE() ORDER BY m.data, m.hora",
            [$utente, $servico],
        );
    }
}
