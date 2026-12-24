<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Repetidos;

/** Tabelas pequenas, editadas numa janela: entidades, categorias e feriados. */
final class CadastroService
{
    /** tabela => [nome na auditoria, regras dos campos] */
    private const TABELAS = [
        'entidades' => ['entidade', ['nome' => 'obrigatorio|texto|min:2|max:150', 'sigla' => 'texto|max:20']],
        'categorias_servico' => ['categoria', ['nome' => 'obrigatorio|texto|min:2|max:80', 'ordem' => 'obrigatorio|inteiro|entre:0,999', 'tipo' => 'texto']],
        'feriados' => ['feriado', ['data' => 'obrigatorio|data', 'nome' => 'obrigatorio|texto|min:2|max:100', 'provincia' => 'provincia']],
    ];

    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly AuditoriaService $auditoria,
        private readonly GeradorVagas $gerador,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function entidades(): array
    {
        return $this->db->linhas('SELECT e.id, e.nome, e.sigla, e.activo,
            (SELECT COUNT(*) FROM postos p WHERE p.entidade_id = e.id) AS postos FROM entidades e ORDER BY e.nome');
    }

    /** @return list<array<string, mixed>> */
    public function categorias(): array
    {
        return $this->db->linhas('SELECT c.id, c.nome, c.tipo, c.ordem,
            (SELECT COUNT(*) FROM servicos s WHERE s.categoria_id = c.id) AS servicos FROM categorias_servico c ORDER BY c.ordem, c.nome');
    }

    /** Ano pedido num filtro, ou o actual se não fizer sentido. */
    public static function ano(mixed $valor): int
    {
        $ano = is_scalar($valor) ? (int) $valor : 0;

        return $ano >= 2000 && $ano <= 2100 ? $ano : (int) date('Y');
    }

    /** @return list<array<string, mixed>> */
    public function feriados(int $ano): array
    {
        return $this->db->linhas('SELECT id, data, nome, provincia FROM feriados WHERE data BETWEEN ? AND ? ORDER BY data', ["{$ano}-01-01", "{$ano}-12-31"]);
    }

    /**
     * @param 'entidades'|'categorias_servico'|'feriados' $tabela
     * @param array<string, mixed> $dados
     */
    public function guardar(string $tabela, ?int $id, array $dados): int
    {
        [$nome, $regras] = self::TABELAS[$tabela];
        $antes = $id === null ? null : $this->obter($tabela, $id);
        $limpos = $this->validator->validar($dados, $regras);
        if ($tabela === 'categorias_servico') {
            $limpos['tipo'] = $this->tipo($limpos['tipo'] ?? $antes['tipo'] ?? 'publico', $antes);
        }

        return Repetidos::traduzir(['uq_feriado' => ['data', 'feriado.repetido']], fn (): int => $this->db->transaccao(
            function () use ($tabela, $nome, $id, $antes, $limpos): int {
                if ($id === null) {
                    $id = $this->db->inserir($tabela, $limpos);
                    $this->auditoria->registar("{$nome}.criado", $tabela, $id, null, $limpos);
                } else {
                    $this->db->actualizar($tabela, $id, $limpos);
                    $this->auditoria->registarDiferencas("{$nome}.actualizado", $tabela, $id, $antes ?? [], $limpos);
                }
                if ($tabela === 'feriados') {
                    $this->actualizarVagas($antes, $limpos);
                }

                return $id;
            },
        ));
    }

    public function definirEntidadeActiva(int $id, bool $activa): void
    {
        $this->obter('entidades', $id);
        if (!$activa && $this->db->valor('SELECT 1 FROM postos WHERE entidade_id = ? AND activo = 1 LIMIT 1', [$id]) !== false) {
            throw new ErroDominio('TEM_POSTOS', t('entidade.tem_postos'));
        }
        $this->db->transaccao(function () use ($id, $activa): void {
            $this->db->actualizar('entidades', $id, ['activo' => (int) $activa]);
            $this->auditoria->registar($activa ? 'entidade.activado' : 'entidade.desactivado', 'entidades', $id);
        });
    }

    /**
     * Estas tabelas não têm estado activo/inactivo. A linha apagada fica guardada na auditoria.
     *
     * @param 'categorias_servico'|'feriados' $tabela
     */
    public function apagar(string $tabela, int $id): void
    {
        $antes = $this->obter($tabela, $id);
        if ($tabela === 'categorias_servico' && $this->db->valor('SELECT 1 FROM servicos WHERE categoria_id = ? LIMIT 1', [$id]) !== false) {
            throw new ErroDominio('TEM_SERVICOS', t('categoria.tem_servicos'));
        }
        $this->db->transaccao(function () use ($tabela, $id, $antes): void {
            $this->db->executar("DELETE FROM {$tabela} WHERE id = ?", [$id]);
            $this->auditoria->registar(self::TABELAS[$tabela][0] . '.apagado', $tabela, $id, $antes);
            if ($tabela === 'feriados') {
                $this->actualizarVagas($antes);
            }
        });
    }

    /** @param array<string, mixed>|null ...$feriados como estava e como ficou */
    private function actualizarVagas(?array ...$feriados): void
    {
        foreach (array_filter($feriados) as $feriado) {
            $this->gerador->actualizarDia($feriado['data'], $feriado['provincia']);
        }
    }

    /** Uma categoria só muda de tipo enquanto nenhum estabelecimento prestar os seus serviços. @param array<string, mixed>|null $antes */
    private function tipo(string $tipo, ?array $antes): string
    {
        if (!in_array($tipo, tipos(), true)) {
            throw new ErroValidacao(['tipo' => [t('validacao.em')]]);
        }
        if ($antes !== null && $antes['tipo'] !== $tipo
            && $this->db->valor('SELECT 1 FROM posto_servicos ps JOIN servicos s ON s.id = ps.servico_id WHERE s.categoria_id = ? AND ps.activo = 1 LIMIT 1', [$antes['id']]) !== false) {
            throw new ErroValidacao(['tipo' => [t('categoria.tipo_em_uso')]]);
        }

        return $tipo;
    }

    /** @return array<string, mixed> */
    private function obter(string $tabela, int $id): array
    {
        return $this->db->linha("SELECT * FROM {$tabela} WHERE id = ?", [$id]) ?? throw new NaoEncontrado();
    }
}
