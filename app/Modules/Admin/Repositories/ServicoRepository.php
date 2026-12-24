<?php

declare(strict_types=1);

namespace App\Modules\Admin\Repositories;

use App\Core\Database;
use App\Shared\Pagina;

final class ServicoRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @param array<string, mixed> $filtros q, tipo, categoria_id, estado, pagina */
    public function listar(array $filtros): Pagina
    {
        [$onde, $parametros] = self::filtrar($filtros);
        $onde .= match ($filtros['estado'] ?? '') {
            'activos' => ' AND s.activo = 1',
            'inactivos' => ' AND s.activo = 0',
            default => '',
        };

        return Pagina::ler(
            $this->db,
            's.id, s.codigo, s.letra_senha, s.nome, s.duracao_min, s.limite_semanal, s.activo, c.nome AS categoria, c.tipo,
             (SELECT COUNT(*) FROM posto_servicos ps WHERE ps.servico_id = s.id AND ps.activo = 1) AS postos',
            "FROM servicos s JOIN categorias_servico c ON c.id = s.categoria_id WHERE {$onde}",
            's.nome, s.id',
            $parametros,
            $filtros['pagina'] ?? 1,
        );
    }

    /** @param array<string, mixed> $filtros @return array<string, int> quantos há em cada estado; '' são todos */
    public function contas(array $filtros): array
    {
        [$onde, $parametros] = self::filtrar($filtros);
        $l = $this->db->linha("SELECT COUNT(*) AS todos, COALESCE(SUM(s.activo = 1), 0) AS activos FROM servicos s WHERE {$onde}", $parametros) ?? ['todos' => 0, 'activos' => 0];

        return ['' => (int) $l['todos'], 'activos' => (int) $l['activos'], 'inactivos' => (int) $l['todos'] - (int) $l['activos']];
    }

    /** Todos os filtros menos o estado. @param array<string, mixed> $filtros @return array{string, list<string|int>} */
    private static function filtrar(array $filtros): array
    {
        $onde = '1 = 1';
        $parametros = [];
        if (($q = texto_ou_nulo($filtros['q'] ?? null)) !== null) {
            $onde .= ' AND (s.nome LIKE ? OR s.codigo LIKE ?)';
            array_push($parametros, Database::contem($q), Database::contem($q));
        }
        if (($categoria = texto_ou_nulo($filtros['categoria_id'] ?? null)) !== null) {
            $onde .= ' AND s.categoria_id = ?';
            $parametros[] = (int) $categoria;
        }

        if (($tipo = texto_ou_nulo($filtros['tipo'] ?? null)) !== null) {
            $onde .= ' AND s.categoria_id IN (SELECT c.id FROM categorias_servico c WHERE c.tipo = ?)';
            $parametros[] = $tipo;
        }

        return [$onde, $parametros];
    }

    /** @return array<int, string> id => nome dos postos que prestam o serviço */
    public function postos(int $servico): array
    {
        return array_column($this->db->linhas(
            'SELECT p.id, p.nome FROM posto_servicos ps JOIN postos p ON p.id = ps.posto_id WHERE ps.servico_id = ? AND ps.activo = 1 ORDER BY p.nome',
            [$servico],
        ), 'nome', 'id');
    }

    /** @return array<string, mixed>|null com `documentos_necessarios` já em lista */
    public function porId(int $id): ?array
    {
        $servico = $this->db->linha('SELECT * FROM servicos WHERE id = ?', [$id]);
        if ($servico !== null) {
            $servico['documentos_necessarios'] = json_decode($servico['documentos_necessarios'] ?? '[]', true);
        }

        return $servico;
    }

    /** Nome de um posto que já tem outro serviço com esta letra, ou null. As senhas ficariam repetidas. */
    public function postoComLetraRepetida(int $servico, string $letra): ?string
    {
        $nome = $this->db->valor(
            'SELECT p.nome FROM posto_servicos meu
               JOIN posto_servicos outro ON outro.posto_id = meu.posto_id AND outro.servico_id <> meu.servico_id AND outro.activo = 1
               JOIN servicos s ON s.id = outro.servico_id AND s.letra_senha = ? AND s.activo = 1
               JOIN postos p ON p.id = meu.posto_id
              WHERE meu.servico_id = ? AND meu.activo = 1 LIMIT 1',
            [$letra, $servico],
        );

        return $nome === false ? null : (string) $nome;
    }

    public function temMarcacoesFuturas(int $servico): bool
    {
        return $this->db->valor(
            "SELECT 1 FROM marcacoes WHERE servico_id = ? AND data >= CURDATE()
                AND estado IN ('RESERVADA','CONFIRMADA','EM_FILA','EM_ATENDIMENTO') LIMIT 1",
            [$servico],
        ) !== false;
    }
}
