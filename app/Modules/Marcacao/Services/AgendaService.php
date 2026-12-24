<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Services;

use App\Core\Database;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Shared\Ambito;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Formatos;
use App\Shared\Pagina;
use DateTimeImmutable;
use DateTimeZone;

/** Agenda do posto (RF-61). `$actor` é o funcionário com sessão iniciada. */
final class AgendaService
{
    /** As reservas temporárias ainda não são marcações. */
    public const ESTADOS = ['CONFIRMADA', 'EM_FILA', 'EM_ATENDIMENTO', 'CONCLUIDA', 'INCOMPLETA', 'FALTOU', 'AUSENTE', 'CANCELADA'];
    private const MINIMO = 3;
    private const VISIVEIS = "m.estado NOT IN ('RESERVADA', 'EXPIRADA')";

    public function __construct(
        private readonly Database $db,
        private readonly FilaRepository $fila,
        private readonly MarcacaoRepository $marcacoes,
        private readonly FuncionarioRepository $funcionarios,
        private readonly AuditoriaService $auditoria,
    ) {
    }

    /**
     * Lê os filtros do endereço. Uma data inválida dá erro; um serviço ou estado desconhecido não.
     *
     * @param array<string, mixed> $dados posto_id, data, servico_id, medico_id, estado, q
     * @param array<string, mixed> $actor
     * @return array{posto: int, saude: bool, data: string, hoje: string, agora: string, servico: ?int, medico: ?int, estado: ?string, q: ?string}
     */
    public function filtros(array $dados, array $actor): array
    {
        $posto = texto_ou_nulo($dados['posto_id'] ?? null) ?? '';
        $posto = ctype_digit($posto) && Ambito::de($actor)->permite((int) $posto) ? $this->fila->posto((int) $posto) : null;
        if ($posto === null) {
            throw new NaoEncontrado();
        }
        $hoje = FilaRepository::hoje($posto);
        $data = texto_ou_nulo($dados['data'] ?? null) ?? $hoje;
        $lida = DateTimeImmutable::createFromFormat('!Y-m-d', $data);
        if ($lida === false || $lida->format('Y-m-d') !== $data) {
            throw new ErroValidacao(['data' => [t('validacao.data')]]);
        }
        $servico = texto_ou_nulo($dados['servico_id'] ?? null) ?? '';
        $medico = texto_ou_nulo($dados['medico_id'] ?? null) ?? '';
        $estado = texto_ou_nulo($dados['estado'] ?? null);
        $q = texto_ou_nulo($dados['q'] ?? null);

        return ['posto' => (int) $posto['id'], 'saude' => de_saude($posto['tipo']), 'data' => $data, 'hoje' => $hoje, 'agora' => (new DateTimeImmutable('now', new DateTimeZone($posto['fuso_horario'])))->format('H:i'), 'servico' => ctype_digit($servico) ? (int) $servico : null, 'medico' => ctype_digit($medico) ? (int) $medico : null,
            'estado' => in_array($estado, self::ESTADOS, true) ? $estado : null, 'q' => $q === null || mb_strlen($q) < self::MINIMO ? null : $q];
    }

    /**
     * As marcações do dia. Com pesquisa, procura em todos os dias: quem telefona nem sempre sabe para quando marcou.
     *
     * @param array{posto: int, saude: bool, data: string, hoje: string, servico: ?int, medico: ?int, estado: ?string, q: ?string} $f
     * @param array<string, mixed> $actor
     */
    public function dia(array $f, array $actor, mixed $pagina = 1): Pagina
    {
        $onde = 'm.posto_id = ? AND ' . self::VISIVEIS . $this->soOsSeusServicos($actor);
        $parametros = [$f['posto']];
        if ($f['q'] === null) {
            $onde .= ' AND m.data = ?';
            $parametros[] = $f['data'];
        } else {
            $documento = Formatos::documento($f['q']);
            $onde .= ' AND (m.codigo LIKE ? OR m.nome_snapshot LIKE ? OR m.documento_snapshot LIKE ?)';
            array_push($parametros, Database::contem($f['q']), Database::contem($f['q']), Database::contem($documento === '' ? $f['q'] : $documento));
        }
        foreach (['servico' => 'm.servico_id', 'medico' => 'm.profissional_id', 'estado' => 'm.estado'] as $filtro => $coluna) {
            if ($f[$filtro] !== null) {
                $onde .= " AND {$coluna} = ?";
                $parametros[] = $f[$filtro];
            }
        }
        // A data já foi validada: as próximas primeiro, e depois as mais recentes.
        $ordem = $f['q'] === null ? 'm.hora, s.nome, m.id' : "m.data < '{$f['hoje']}', ABS(DATEDIFF(m.data, '{$f['hoje']}')), m.hora, m.id";

        return Pagina::ler($this->db, 'm.id, m.codigo, m.data, m.hora, m.estado, m.servico_id, s.nome AS servico, pr.nome AS medico, m.nome_snapshot AS nome, m.documento_snapshot AS documento' . ($f['saude'] ? '' : ', m.observacoes'),
            "FROM marcacoes m JOIN servicos s ON s.id = m.servico_id LEFT JOIN profissionais pr ON pr.id = m.profissional_id WHERE {$onde}", $ordem, $parametros, $pagina);
    }

    /**
     * @param array{posto: int, data: string, servico: ?int, medico: ?int} $f
     * @param array<string, mixed> $actor
     * @return array<string, int> estado => quantas nesse dia
     */
    public function resumo(array $f, array $actor): array
    {
        $contas = array_column($this->db->linhas('SELECT m.estado, COUNT(*) AS total FROM marcacoes m WHERE m.posto_id = ? AND m.data = ? AND (? IS NULL OR m.servico_id = ?) AND (? IS NULL OR m.profissional_id = ?) AND '
            . self::VISIVEIS . $this->soOsSeusServicos($actor) . ' GROUP BY m.estado', [$f['posto'], $f['data'], $f['servico'], $f['servico'], $f['medico'], $f['medico']]), 'total', 'estado');

        return array_map(intval(...), array_filter(array_replace(array_fill_keys(self::ESTADOS, 0), $contas)));
    }

    /**
     * Quantas marcações tem cada dia da semana escolhida, sem as canceladas.
     *
     * @param array{posto: int, data: string, servico: ?int, medico: ?int} $f
     * @param array<string, mixed> $actor
     * @return array<string, int> dia => quantas, de segunda a domingo
     */
    public function porDia(array $f, array $actor): array
    {
        $dias = self::dias($f['data']);
        $contas = array_column($this->db->linhas('SELECT m.data, COUNT(*) AS total FROM marcacoes m WHERE m.posto_id = ? AND m.data BETWEEN ? AND ? AND (? IS NULL OR m.servico_id = ?) AND (? IS NULL OR m.profissional_id = ?) AND '
            . self::VISIVEIS . " AND m.estado <> 'CANCELADA'" . $this->soOsSeusServicos($actor) . ' GROUP BY m.data', [$f['posto'], $dias[0], $dias[6], $f['servico'], $f['servico'], $f['medico'], $f['medico']]), 'total', 'data');

        return array_map(intval(...), array_replace(array_fill_keys($dias, 0), $contas));
    }

    /** @return list<string> de segunda a domingo */
    private static function dias(string $data): array
    {
        $segunda = new DateTimeImmutable($data . ' monday this week');

        return array_map(static fn (int $n): string => $segunda->modify("+{$n} days")->format('Y-m-d'), range(0, 6));
    }

    /**
     * Ocupação de segunda a domingo. As vagas bloqueadas só contam se já lá houver alguém.
     *
     * @param array{posto: int, data: string, servico: ?int, medico: ?int} $f
     * @param array<string, mixed> $actor
     * @return array{dias: list<string>, horas: array<int, array<string, array{ocupadas: int, lugares: int}>>} horas => dia => ocupação
     */
    public function semana(array $f, array $actor): array
    {
        $dias = self::dias($f['data']);
        $horas = [];
        // Um médico que faz vários serviços à mesma hora só tem os lugares de um deles: não se somam.
        foreach ($this->db->linhas(
            'SELECT data, hora, SUM(ocupadas) AS ocupadas, SUM(lugares) AS lugares FROM (
             SELECT data, hora, SUM(ocupadas) AS ocupadas, IF(medico = 0, SUM(lugares), GREATEST(MAX(lugares), SUM(ocupadas))) AS lugares FROM (
             SELECT m.data, HOUR(m.hora_inicio) AS hora, m.profissional_id AS medico, SUM(m.ocupadas) AS ocupadas, SUM(IF(m.bloqueada = 1, m.ocupadas, m.capacidade)) AS lugares FROM vagas m
              WHERE m.posto_id = ? AND m.data BETWEEN ? AND ? AND (? IS NULL OR m.servico_id = ?) AND (? IS NULL OR m.profissional_id = ?)' . $this->soOsSeusServicos($actor) . ' GROUP BY m.data, hora, medico, m.servico_id) s
              GROUP BY data, hora, medico) d GROUP BY data, hora HAVING lugares > 0 ORDER BY hora, data',
            [$f['posto'], $dias[0], $dias[6], $f['servico'], $f['servico'], $f['medico'], $f['medico']],
        ) as $l) {
            $horas[(int) $l['hora']][$l['data']] = ['ocupadas' => (int) $l['ocupadas'], 'lugares' => (int) $l['lugares']];
        }

        return ['dias' => $dias, 'horas' => $horas];
    }

    /** @param array<string, mixed> $actor @return array<string, mixed> linha do MarcacaoRepository */
    public function obter(int $id, array $actor): array
    {
        $m = $this->marcacoes->porId($id);
        $servicos = $this->servicos($actor);
        if ($m === null || in_array($m['estado'], ['RESERVADA', 'EXPIRADA'], true) || !Ambito::de($actor)->permite((int) $m['posto_id'])
            || (($medico = $this->soMedico($actor)) !== null ? (int) $m['profissional_id'] !== $medico['id'] : ($servicos !== null && !in_array((int) $m['servico_id'], $servicos, true)))) {
            throw new NaoEncontrado();
        }

        return $m;
    }

    /** Para o ecrã de detalhe. Fica na auditoria, porque mostra os dados da pessoa. @param array<string, mixed> $actor @return array<string, mixed> */
    public function detalhe(int $id, array $actor): array
    {
        $m = $this->obter($id, $actor);
        $m['historico'] = $this->db->linhas(
            "SELECT h.estado_de, h.estado_para, h.data_hora_de, h.data_hora_para, h.criado_em, h.actor_tipo, f.nome AS funcionario
               FROM marcacao_historico h LEFT JOIN funcionarios f ON h.actor_tipo = 'FUNCIONARIO' AND f.id = h.actor_id WHERE h.marcacao_id = ? ORDER BY h.id",
            [$id],
        );
        $m['utente'] = in_array('utentes.ver', $actor['permissoes'], true)
            ? $this->db->linha("SELECT id, email, telemovel FROM utentes WHERE id = ? AND estado <> 'ELIMINADO'", [$m['utente_id']])
            : null;
        // RF-80: numa clínica vêem-se num pedido à parte, que fica registado.
        $m['observacoes_reservadas'] = null;
        if (de_saude($m['posto_tipo']) && $m['observacoes'] !== null) {
            $m['observacoes_reservadas'] = $this->podeVerObservacoes($m, $actor) ? 'ver' : 'vedadas';
            $m['observacoes'] = null;
        }
        $this->auditoria->registar('marcacao.vista', 'marcacoes', $id);

        return $m;
    }

    /** RF-80: só a recepção da clínica e o médico da marcação. Quem as abre fica na auditoria. @param array<string, mixed> $actor */
    public function observacoes(int $id, array $actor): ?string
    {
        $m = $this->obter($id, $actor);
        if (!$this->podeVerObservacoes($m, $actor)) {
            throw new ErroDominio('SEM_PERMISSAO', t('agenda.observacoes_vedadas'), 403);
        }
        $this->auditoria->registar('marcacao.observacoes_vistas', 'marcacoes', $id);

        return $m['observacoes'];
    }

    /** Quem gere todas as clínicas não é da recepção de nenhuma. @param array<string, mixed> $m @param array<string, mixed> $actor */
    private function podeVerObservacoes(array $m, array $actor): bool
    {
        return !de_saude($m['posto_tipo']) || (!Ambito::de($actor)->global() && in_array('fila.checkin', $actor['permissoes'], true)) || $this->marcacoes->atende((int) $m['id'], (int) $actor['id']);
    }

    /** @param array<string, mixed> $m @param array<string, mixed> $actor @return array{checkin: bool, mudar: bool, comprovativo: bool} */
    public static function accoes(array $m, string $hoje, array $actor): array
    {
        $confirmada = $m['estado'] === EstadoMarcacao::Confirmada->value;

        return ['checkin' => $confirmada && $m['data'] === $hoje && in_array('fila.checkin', $actor['permissoes'], true),
            'mudar' => $confirmada && in_array('marcacoes.cancelar', $actor['permissoes'], true), 'comprovativo' => $confirmada];
    }

    /**
     * SDD 08 §8.1: um atendente só vê os serviços que atende. São os dos seus balcões, se lhe tiverem sido dados alguns.
     * A recepção e a gestão precisam de ver tudo.
     *
     * @param array<string, mixed> $actor
     * @return list<int>|null null = todos
     */
    public function servicos(array $actor): ?array
    {
        if (self::veTudo($actor)) {
            return null;
        }
        if (($medico = $this->soMedico($actor)) !== null) {
            return $medico['servicos'];
        }
        $balcoes = $this->funcionarios->balcoes((int) $actor['id']);

        return $balcoes === [] ? null : array_map(intval(...), array_column($this->db->linhas('SELECT DISTINCT servico_id FROM balcao_servicos WHERE balcao_id IN (' . implode(',', $balcoes) . ')'), 'servico_id'));
    }

    /** Para o filtro (RF-75). Um médico não escolhe: só vê a sua agenda. @param array<string, mixed> $actor @return array<int, string> id => nome */
    public function medicos(int $posto, array $actor): array
    {
        return $this->soMedico($actor) !== null ? [] : array_column($this->db->linhas(
            'SELECT p.id, p.nome FROM profissionais p WHERE EXISTS (SELECT 1 FROM horarios_profissional h WHERE h.profissional_id = p.id AND h.posto_id = ?) ORDER BY p.nome, p.id',
            [$posto],
        ), 'nome', 'id');
    }

    /** @param array<string, mixed> $actor */
    private static function veTudo(array $actor): bool
    {
        return array_intersect(['fila.checkin', 'marcacoes.cancelar', 'utentes.ver'], $actor['permissoes']) !== [];
    }

    /** O médico que só vê os seus pacientes; null para as outras pessoas. @param array<string, mixed> $actor @return array{id: int, funcionario: int, servicos: list<int>}|null */
    private function soMedico(array $actor): ?array
    {
        return self::veTudo($actor) ? null : $this->funcionarios->medico((int) $actor['id']);
    }

    /** Condição para uma tabela `m` com `servico_id` e `profissional_id`. @param array<string, mixed> $actor */
    private function soOsSeusServicos(array $actor): string
    {
        if (($medico = $this->soMedico($actor)) !== null) {
            return " AND m.profissional_id = {$medico['id']}";
        }
        $servicos = $this->servicos($actor);

        return match ($servicos) {
            null => '',
            [] => ' AND 1 = 0',
            default => ' AND m.servico_id IN (' . implode(',', $servicos) . ')',
        };
    }
}
