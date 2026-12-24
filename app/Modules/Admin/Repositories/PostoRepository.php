<?php

declare(strict_types=1);

namespace App\Modules\Admin\Repositories;

use App\Core\Database;
use App\Shared\Ambito;
use App\Shared\Horario;
use App\Shared\Pagina;

final class PostoRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $filtros q, tipo, provincia, estado, pagina */
    public function listar(Ambito $ambito, array $filtros): Pagina
    {
        [$onde, $parametros] = self::filtrar($ambito, $filtros);
        $onde .= match ($filtros['estado'] ?? '') {
            'activos' => ' AND p.activo = 1',
            'inactivos' => ' AND p.activo = 0',
            default => '',
        };

        return Pagina::ler(
            $this->db,
            'p.id, p.codigo, p.nome, p.tipo, p.provincia, p.municipio, p.activo, e.nome AS entidade,
             (SELECT COUNT(*) FROM balcoes b WHERE b.posto_id = p.id AND b.activo = 1) AS balcoes,
             (SELECT COUNT(*) FROM posto_servicos ps WHERE ps.posto_id = p.id AND ps.activo = 1) AS servicos',
            "FROM postos p JOIN entidades e ON e.id = p.entidade_id WHERE {$onde}",
            'p.nome, p.id',
            $parametros,
            $filtros['pagina'] ?? 1,
        );
    }

    /** @param array<string, mixed> $filtros @return array<string, int> quantos há em cada estado; '' são todos */
    public function contas(Ambito $ambito, array $filtros): array
    {
        [$onde, $parametros] = self::filtrar($ambito, $filtros);
        $l = $this->db->linha("SELECT COUNT(*) AS todos, COALESCE(SUM(p.activo = 1), 0) AS activos FROM postos p WHERE {$onde}", $parametros) ?? ['todos' => 0, 'activos' => 0];

        return ['' => (int) $l['todos'], 'activos' => (int) $l['activos'], 'inactivos' => (int) $l['todos'] - (int) $l['activos']];
    }

    /** Todos os filtros menos o estado. @param array<string, mixed> $filtros @return array{string, list<string>} */
    private static function filtrar(Ambito $ambito, array $filtros): array
    {
        $onde = $ambito->sql('p.id');
        $parametros = [];
        if (($q = texto_ou_nulo($filtros['q'] ?? null)) !== null) {
            $onde .= ' AND (p.nome LIKE ? OR p.codigo LIKE ? OR p.municipio LIKE ?)';
            array_push($parametros, ...array_fill(0, 3, Database::contem($q)));
        }
        foreach (['tipo', 'provincia'] as $campo) {
            if (($valor = texto_ou_nulo($filtros[$campo] ?? null)) !== null) {
                $onde .= " AND p.{$campo} = ?";
                $parametros[] = $valor;
            }
        }

        return [$onde, $parametros];
    }

    /** @param bool $saude só clínicas e hospitais: onde trabalham os médicos @return array<int, string> id => nome */
    public function activos(Ambito $ambito, bool $saude = false): array
    {
        $postos = $this->db->linhas('SELECT p.id, p.nome, p.tipo FROM postos p WHERE p.activo = 1 AND ' . $ambito->sql('p.id') . ' ORDER BY p.nome');

        return array_column($saude ? array_filter($postos, static fn (array $p): bool => de_saude($p['tipo'])) : $postos, 'nome', 'id');
    }

    /** @return array<int, string> id => nome, também dos que ainda não abriram */
    public function todos(Ambito $ambito): array
    {
        return array_column($this->db->linhas('SELECT p.id, p.nome FROM postos p WHERE ' . $ambito->sql('p.id') . ' ORDER BY p.nome'), 'nome', 'id');
    }

    /** @return array<string, mixed>|null */
    public function porId(int $id, Ambito $ambito): ?array
    {
        return $this->db->linha('SELECT p.* FROM postos p WHERE p.id = ? AND ' . $ambito->sql('p.id'), [$id]);
    }

    /** @return array<int, list<array{string, string}>> */
    public function horario(int $posto): array
    {
        return Horario::deLinhas($this->db->linhas(
            'SELECT dia_semana, hora_inicio, hora_fim FROM horarios_posto WHERE posto_id = ? ORDER BY dia_semana, hora_inicio',
            [$posto],
        ));
    }

    /** Médicos que atendem no posto. @return array<int, string> id => nome */
    public function medicos(int $posto): array
    {
        return array_column($this->db->linhas(
            'SELECT p.id, p.nome FROM profissionais p WHERE p.activo = 1 AND EXISTS (SELECT 1 FROM horarios_profissional h WHERE h.profissional_id = p.id AND h.posto_id = ?) ORDER BY p.nome, p.id',
            [$posto],
        ), 'nome', 'id');
    }

    /** @param array<int, list<array{string, string}>> $horario */
    public function definirHorario(int $posto, array $horario): void
    {
        $this->db->executar('DELETE FROM horarios_posto WHERE posto_id = ?', [$posto]);
        foreach ($horario as $dia => $intervalos) {
            foreach ($intervalos as [$inicio, $fim]) {
                $this->db->inserir('horarios_posto', [
                    'posto_id' => $posto, 'dia_semana' => $dia, 'hora_inicio' => $inicio, 'hora_fim' => $fim,
                ]);
            }
        }
    }

    /**
     * Os serviços activos do tipo do posto, com a ligação a ele se existir: uma clínica não tem serviços de um salão.
     *
     * @return list<array<string, mixed>>
     */
    public function servicosPossiveis(int $posto): array
    {
        return $this->db->linhas(
            'SELECT s.id, s.nome, s.codigo, s.letra_senha, c.nome AS categoria, COALESCE(ps.activo, 0) AS no_posto,
                    COALESCE(ps.quota_walkin_pct, 20) AS quota_walkin_pct, ps.capacidade_max_dia
               FROM servicos s JOIN categorias_servico c ON c.id = s.categoria_id
               LEFT JOIN posto_servicos ps ON ps.servico_id = s.id AND ps.posto_id = ?
              WHERE s.activo = 1 AND c.tipo = (SELECT p.tipo FROM postos p WHERE p.id = ?) ORDER BY c.ordem, c.nome, s.nome',
            [$posto, $posto],
        );
    }

    /** @param array<int, array{quota: int, maximo: ?int}> $servicos id do serviço => opções; os outros ficam inactivos */
    public function definirServicos(int $posto, array $servicos): void
    {
        $this->db->executar('UPDATE posto_servicos SET activo = 0 WHERE posto_id = ?', [$posto]);
        foreach ($servicos as $servico => $opcoes) {
            $this->db->executar(
                'INSERT INTO posto_servicos (posto_id, servico_id, quota_walkin_pct, capacidade_max_dia, activo) VALUES (?, ?, ?, ?, 1)
                 ON DUPLICATE KEY UPDATE quota_walkin_pct = VALUES(quota_walkin_pct), capacidade_max_dia = VALUES(capacidade_max_dia), activo = 1',
                [$posto, $servico, $opcoes['quota'], $opcoes['maximo']],
            );
        }
    }

    /** @return array<int, string> serviços que o posto presta: id => nome */
    public function servicosActivos(int $posto): array
    {
        return array_column($this->db->linhas(
            'SELECT s.id, s.nome FROM posto_servicos ps JOIN servicos s ON s.id = ps.servico_id
              WHERE ps.posto_id = ? AND ps.activo = 1 AND s.activo = 1 ORDER BY s.nome',
            [$posto],
        ), 'nome', 'id');
    }

    /** @return list<array<string, mixed>> cada um com a lista `servicos` (ids) */
    public function balcoes(int $posto): array
    {
        $balcoes = $this->db->linhas(
            "SELECT b.id, b.numero, b.activo,
                    (SELECT GROUP_CONCAT(bs.servico_id) FROM balcao_servicos bs
                       JOIN posto_servicos ps ON ps.servico_id = bs.servico_id AND ps.posto_id = b.posto_id AND ps.activo = 1
                       JOIN servicos s ON s.id = bs.servico_id AND s.activo = 1
                      WHERE bs.balcao_id = b.id) AS servicos
               FROM balcoes b WHERE b.posto_id = ? ORDER BY LENGTH(b.numero), b.numero",
            [$posto],
        );
        foreach ($balcoes as &$balcao) {
            $balcao['servicos'] = $balcao['servicos'] === null ? [] : array_map(intval(...), explode(',', $balcao['servicos']));
        }

        return $balcoes;
    }

    /** @param list<int> $servicos */
    public function definirServicosBalcao(int $balcao, array $servicos): void
    {
        $this->db->executar('DELETE FROM balcao_servicos WHERE balcao_id = ?', [$balcao]);
        foreach ($servicos as $servico) {
            $this->db->inserir('balcao_servicos', ['balcao_id' => $balcao, 'servico_id' => $servico]);
        }
    }

    /** O que um posto precisa para abrir. @return array<string, bool> separador => feito */
    public function pronto(int $posto): array
    {
        $servicos = $this->servicosActivos($posto);

        return [
            'horario' => array_filter($this->horario($posto)) !== [],
            'servicos' => $servicos !== [],
            'balcoes' => array_filter($this->balcoes($posto), static fn (array $b): bool => (int) $b['activo'] === 1 && $b['servicos'] !== []) !== [],
        ];
    }

    public function temMarcacoesFuturas(int $posto, ?int $servico = null): bool
    {
        return $this->db->valor(
            "SELECT 1 FROM marcacoes WHERE posto_id = ? AND (? IS NULL OR servico_id = ?) AND data >= CURDATE()
                AND estado IN ('RESERVADA','CONFIRMADA','EM_FILA','EM_ATENDIMENTO') LIMIT 1",
            [$posto, $servico, $servico],
        ) !== false;
    }
}
