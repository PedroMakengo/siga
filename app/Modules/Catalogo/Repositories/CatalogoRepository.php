<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Repositories;

use App\Core\Database;
use App\Shared\Horario;

/** O que o público vê (RF-07): só entidades, postos e serviços activos. */
final class CatalogoRepository
{
    private const POSTOS = 'FROM postos p JOIN entidades e ON e.id = p.entidade_id WHERE p.activo = 1 AND e.activo = 1';
    private const SERVICOS = 'FROM servicos s JOIN categorias_servico c ON c.id = s.categoria_id WHERE s.activo = 1';
    private const PRESTA = 'EXISTS (SELECT 1 FROM posto_servicos ps WHERE ps.activo = 1 AND ps.posto_id = %s AND ps.servico_id = %s)';

    public function __construct(private readonly Database $db)
    {
    }

    /** @return array<string, int> tipo => quantos estabelecimentos, só dos tipos que há */
    public function tipos(): array
    {
        $contas = array_column($this->db->linhas('SELECT p.tipo, COUNT(*) AS total ' . self::POSTOS . ' GROUP BY p.tipo'), 'total', 'tipo');

        return array_map(intval(...), array_filter(array_replace(array_fill_keys(tipos(), 0), $contas)));
    }

    /**
     * Os primeiros de cada tipo, à vez: numa lista curta aparecem serviços públicos, clínicas e os outros.
     *
     * @param list<array<string, mixed>> $linhas com `tipo`
     * @return list<array<string, mixed>>
     */
    public static function variados(array $linhas, int $quantos): array
    {
        $porTipo = [];
        foreach ($linhas as $linha) {
            $porTipo[$linha['tipo']][] = $linha;
        }
        $lugares = array_fill_keys(array_keys($porTipo), 0);
        for ($n = 0; $n < min($quantos, count($linhas));) {
            foreach ($porTipo as $tipo => $lista) {
                if ($n < $quantos && $lugares[$tipo] < count($lista)) {
                    $lugares[$tipo]++;
                    $n++;
                }
            }
        }

        return array_merge(...array_map(static fn (string $tipo): array => array_slice($porTipo[$tipo], 0, $lugares[$tipo]), array_keys($porTipo)));
    }

    /** @return list<string> */
    public function provincias(): array
    {
        return array_column($this->db->linhas('SELECT DISTINCT p.provincia ' . self::POSTOS . ' ORDER BY p.provincia'), 'provincia');
    }

    /**
     * @param array<string, mixed> $filtros tipo, provincia, municipio, servico_id, q
     * @return list<array<string, mixed>>
     */
    public function postos(array $filtros = []): array
    {
        $onde = '';
        $parametros = [date('N')];
        foreach (['tipo', 'provincia', 'municipio'] as $campo) {
            if (($valor = texto_ou_nulo($filtros[$campo] ?? null)) !== null) {
                $onde .= " AND p.{$campo} = ?";
                $parametros[] = $valor;
            }
        }
        if (($servico = texto_ou_nulo($filtros['servico_id'] ?? null)) !== null) {
            $onde .= ' AND ' . sprintf(self::PRESTA, 'p.id', '?');
            $parametros[] = (int) $servico;
        }
        if (($q = texto_ou_nulo($filtros['q'] ?? null)) !== null) {
            $onde .= ' AND (p.nome LIKE ? OR p.municipio LIKE ? OR p.morada LIKE ?)';
            array_push($parametros, ...array_fill(0, 3, Database::contem($q)));
        }

        $postos = $this->db->linhas(
            "SELECT p.id, p.codigo, p.nome, p.tipo, p.provincia, p.municipio, p.morada, p.latitude, p.longitude, p.telefone, p.email,
                    p.fuso_horario, e.nome AS entidade,
                    (SELECT GROUP_CONCAT(CONCAT(TIME_FORMAT(h.hora_inicio, '%H:%i'), '–', TIME_FORMAT(h.hora_fim, '%H:%i')) ORDER BY h.hora_inicio SEPARATOR ', ')
                       FROM horarios_posto h WHERE h.posto_id = p.id AND h.dia_semana = ?) AS horario_hoje,
                    (SELECT MAX(f.nome) FROM feriados f WHERE f.data = CURDATE() AND (f.provincia IS NULL OR f.provincia = p.provincia)) AS feriado_hoje
               " . self::POSTOS . "{$onde} ORDER BY " . self::porTipo('p.tipo') . ', p.provincia, p.nome',
            $parametros,
        );
        foreach ($postos as &$posto) {
            $posto = self::coordenadas($posto);
            if ($posto['feriado_hoje'] !== null) {
                $posto['horario_hoje'] = null;
            }
        }

        return $postos;
    }

    /** @return array<string, mixed>|null com `horario` e `servicos` */
    public function posto(string $campo, string|int $valor): ?array
    {
        $coluna = ['id' => 'p.id', 'codigo' => 'p.codigo'][$campo];
        $posto = $this->db->linha(
            'SELECT p.id, p.codigo, p.nome, p.tipo, p.provincia, p.municipio, p.morada, p.latitude, p.longitude, p.telefone, p.email,
                    e.nome AS entidade ' . self::POSTOS . " AND {$coluna} = ?",
            [$valor],
        );
        if ($posto === null) {
            return null;
        }
        $posto = self::coordenadas($posto);
        $posto['horario'] = Horario::deLinhas($this->db->linhas(
            'SELECT dia_semana, hora_inicio, hora_fim FROM horarios_posto WHERE posto_id = ? ORDER BY dia_semana, hora_inicio',
            [$posto['id']],
        ));
        $posto['servicos'] = $this->servicos(['posto_id' => (string) $posto['id']]);

        return $posto;
    }

    /**
     * @param array<string, mixed> $filtros tipo, categoria_id, posto_id, q
     * @return list<array<string, mixed>>
     */
    public function servicos(array $filtros = []): array
    {
        $onde = '';
        $parametros = [];
        if (($categoria = texto_ou_nulo($filtros['categoria_id'] ?? null)) !== null) {
            $onde .= ' AND s.categoria_id = ?';
            $parametros[] = (int) $categoria;
        }
        if (($tipo = texto_ou_nulo($filtros['tipo'] ?? null)) !== null) {
            $onde .= ' AND c.tipo = ?';
            $parametros[] = $tipo;
        }
        if (($posto = texto_ou_nulo($filtros['posto_id'] ?? null)) !== null) {
            $onde .= ' AND ' . sprintf(self::PRESTA, '?', 's.id');
            $parametros[] = (int) $posto;
        }
        if (($q = texto_ou_nulo($filtros['q'] ?? null)) !== null) {
            $onde .= ' AND (s.nome LIKE ? OR s.descricao LIKE ? OR c.nome LIKE ?)';
            array_push($parametros, ...array_fill(0, 3, Database::contem($q)));
        }

        return array_map(self::servicoPublico(...), $this->db->linhas(
            'SELECT s.*, c.nome AS categoria, c.tipo ' . self::SERVICOS . "{$onde} ORDER BY " . self::porTipo('c.tipo') . ', c.ordem, c.nome, s.nome',
            $parametros,
        ));
    }

    /** @return array<string, string> ícone de cada categoria, só os que existem */
    public function icones(): array
    {
        $icones = array_column($this->db->linhas('SELECT nome, icone FROM categorias_servico WHERE icone IS NOT NULL'), 'icone', 'nome');

        return array_filter($icones, static fn (string $i): bool => preg_match('/^[a-z0-9-]+$/', $i) === 1 && is_file(dirname(__DIR__, 3) . "/Views/icones/{$i}.svg"));
    }

    /** @return array<string, mixed>|null */
    public function servico(string $campo, string|int $valor): ?array
    {
        $coluna = ['id' => 's.id', 'codigo' => 's.codigo'][$campo];
        $servico = $this->db->linha('SELECT s.*, c.nome AS categoria, c.tipo ' . self::SERVICOS . " AND {$coluna} = ?", [$valor]);

        return $servico === null ? null : self::servicoPublico($servico);
    }

    /** Pela ordem de config/tipos.php. */
    private static function porTipo(string $coluna): string
    {
        return "FIELD({$coluna}, '" . implode("', '", tipos()) . "')";
    }

    /**
     * @param array<string, mixed> $posto
     * @return array<string, mixed>
     */
    private static function coordenadas(array $posto): array
    {
        foreach (['latitude', 'longitude'] as $campo) {
            $posto[$campo] = $posto[$campo] === null ? null : (float) $posto[$campo];
        }

        return $posto;
    }

    /**
     * @param array<string, mixed> $s
     * @return array<string, mixed>
     */
    private static function servicoPublico(array $s): array
    {
        return [
            'id' => (int) $s['id'],
            'slug' => mb_strtolower($s['codigo']),
            'nome' => $s['nome'],
            'tipo' => $s['tipo'],
            'categoria' => $s['categoria'],
            'descricao' => $s['descricao'],
            'documentos_necessarios' => json_decode($s['documentos_necessarios'] ?? '[]', true),
            'duracao_min' => (int) $s['duracao_min'],
            'custo_indicativo' => $s['custo_indicativo'],
            'idade_minima' => $s['idade_minima'],
            'limite_semanal' => (int) $s['limite_semanal'],
            'permite_walkin' => (int) $s['permite_walkin'] === 1,
        ];
    }
}
