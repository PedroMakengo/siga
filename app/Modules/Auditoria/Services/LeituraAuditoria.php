<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Services;

use App\Core\Database;

/** Põe os registos da auditoria em linguagem de pessoas: nomes em vez de números e só o que mudou. */
final class LeituraAuditoria
{
    /** entidade => tabela e coluna com o nome. As outras ficam só com o número. */
    private const NOMES = [
        'marcacoes' => ['marcacoes', 'codigo'], 'senhas' => ['senhas', 'numero'], 'utentes' => ['utentes', 'nome_completo'], 'funcionarios' => ['funcionarios', 'nome'], 'profissionais' => ['profissionais', 'nome'],
        'perfis' => ['perfis', 'nome'], 'postos' => ['postos', 'nome'], 'balcoes' => ['balcoes', 'numero'], 'entidades' => ['entidades', 'nome'],
        'servicos' => ['servicos', 'nome'], 'categorias_servico' => ['categorias_servico', 'nome'], 'bloqueios' => ['bloqueios', 'motivo'], 'feriados' => ['feriados', 'nome'],
        'parametros' => ['postos', 'nome'], 'modelos_notificacao' => ['modelos_notificacao', 'chave'],
    ];
    /** Campos dos dados que guardam o número de outro registo. */
    private const REFERENCIAS = ['posto_id' => 'postos', 'servico_id' => 'servicos', 'perfil_id' => 'perfis', 'categoria_id' => 'categorias_servico', 'entidade_id' => 'entidades', 'balcao_id' => 'balcoes',
        'profissional_id' => 'profissionais', 'funcionario_id' => 'funcionarios'];
    /** entidade => página do registo e permissão para a abrir. */
    private const PAGINAS = [
        'marcacoes' => ['agenda/', 'agenda.ver'], 'utentes' => ['utentes/', 'utentes.ver'], 'funcionarios' => ['funcionarios/', 'funcionarios.gerir'], 'profissionais' => ['medicos/', 'funcionarios.gerir'], 'perfis' => ['perfis?perfil=', 'perfis.gerir'],
        'postos' => ['postos/', 'postos.gerir'], 'servicos' => ['servicos/', 'servicos.gerir'], 'modelos_notificacao' => ['modelos/', 'modelos.gerir'],
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Junta a cada registo `nome` (do que foi mexido), `pagina` e `campos`.
     *
     * @param list<array<string, mixed>> $linhas de ConsultaAuditoria::listar
     * @param list<string> $permissoes de quem está a ver
     * @return list<array<string, mixed>>
     */
    public function preparar(array $linhas, array $permissoes): array
    {
        $ids = [];
        foreach ($linhas as &$l) {
            foreach (['antes', 'depois'] as $lado) {
                $l[$lado] = $l["dados_{$lado}"] === null ? null : (array) json_decode($l["dados_{$lado}"], true);
                foreach (self::referencias($l, $l[$lado] ?? []) as $campo => $tabela) {
                    $ids[$tabela][] = (int) $l[$lado][$campo];
                }
            }
            if ($l['entidade_id'] !== null) {
                $ids[$l['entidade']][] = (int) $l['entidade_id'];
            }
        }
        unset($l);
        $nomes = $this->nomes($ids);
        $descricoes = array_column($this->db->linhas('SELECT chave, descricao FROM permissoes'), 'descricao', 'chave');

        return array_map(static function (array $l) use ($nomes, $descricoes, $permissoes): array {
            [$pagina, $permissao] = self::PAGINAS[$l['entidade']] ?? ['', ''];
            $nome = $l['entidade_id'] === null ? '' : ($nomes[$l['entidade']][(int) $l['entidade_id']] ?? null);

            return $l + [
                'nome' => $nome ?? "n.º {$l['entidade_id']}",
                'pagina' => $nome !== null && $nome !== '' && in_array($permissao, $permissoes, true) ? "admin/{$pagina}{$l['entidade_id']}" : null,
                'campos' => self::campos($l, $nomes, $descricoes),
            ];
        }, $linhas);
    }

    /** Nome de um registo, para o filtro. */
    public function nome(string $entidade, int $id): string
    {
        return $this->nomes([$entidade => [$id]])[$entidade][$id] ?? "n.º {$id}";
    }

    /** @param array<string, list<int>> $ids @return array<string, array<int, string>> */
    private function nomes(array $ids): array
    {
        $nomes = [];
        foreach (array_intersect_key($ids, self::NOMES) as $entidade => $lista) {
            [$tabela, $coluna] = self::NOMES[$entidade];
            $lista = array_values(array_unique($lista));
            $nomes[$entidade] = array_column($this->db->linhas("SELECT id, {$coluna} AS nome FROM {$tabela} WHERE id IN (" . implode(',', array_fill(0, count($lista), '?')) . ')', $lista), 'nome', 'id');
        }
        if (isset($nomes['modelos_notificacao'])) {
            $nomes['modelos_notificacao'] = array_map(static fn (string $chave): string => t("modelo.{$chave}"), $nomes['modelos_notificacao']);
        }
        if (isset($ids['parametros'])) {
            $nomes['parametros'][0] = t('metricas.todos_postos');
        }

        return $nomes;
    }

    /**
     * @param array<string, mixed> $l
     * @param array<string, array<int, string>> $nomes
     * @param array<string, string> $descricoes das permissões
     * @return list<array{campo: string, antes: ?string, depois: ?string}> null = esse lado não existe
     */
    private static function campos(array $l, array $nomes, array $descricoes): array
    {
        $campos = [];
        $referencias = self::referencias($l, ($l['antes'] ?? []) + ($l['depois'] ?? []));
        foreach (array_keys(($l['antes'] ?? []) + ($l['depois'] ?? [])) as $campo) {
            $ler = static function (string $lado) use ($l, $campo, $nomes, $descricoes, $referencias): ?string {
                if (!array_key_exists($campo, $l[$lado] ?? [])) {
                    return null;
                }
                $valor = $l[$lado][$campo];

                return isset($referencias[$campo], $nomes[$referencias[$campo]][(int) $valor]) ? $nomes[$referencias[$campo]][(int) $valor] : self::valor((string) $campo, $valor, $descricoes);
            };
            [$antes, $depois] = [$ler('antes'), $ler('depois')];
            if (($antes ?? '–') !== '–' || ($depois ?? '–') !== '–') { // um campo que nunca teve valor não diz nada
                $campos[] = ['campo' => self::nomeDoCampo((string) $campo), 'antes' => $antes, 'depois' => $depois];
            }
        }

        return $campos;
    }

    /** @param array<string, mixed> $l @param array<string, mixed> $dados @return array<string, string> campo => entidade */
    private static function referencias(array $l, array $dados): array
    {
        // Nos dados de uma exportação, estes campos são os filtros usados.
        return $l['entidade'] === 'auditoria' ? [] : array_filter(array_intersect_key(self::REFERENCIAS, $dados), static fn (string $campo): bool => ctype_digit((string) (is_scalar($dados[$campo]) ? $dados[$campo] : '')), ARRAY_FILTER_USE_KEY);
    }

    /** O mesmo nome que o campo tem no formulário, se tiver. */
    private static function nomeDoCampo(string $campo): string
    {
        foreach (["auditoria.campo_{$campo}", "campo.{$campo}", "parametro.{$campo}_nome"] as $chave) {
            if (($texto = t($chave)) !== $chave) {
                return $texto;
            }
        }

        return ucfirst(str_replace('_', ' ', $campo));
    }

    /** @param array<string, string> $descricoes */
    private static function valor(string $campo, mixed $valor, array $descricoes): string
    {
        return match (true) {
            $valor === null, $valor === '', $valor === [] => '–',
            is_bool($valor), in_array($campo, ['activo', 'prioritario', 'aceita_walkin', 'com_profissional'], true) => t($valor ? 'perfis.sim' : 'perfis.nao'),
            $campo === 'ambito' && in_array($valor, ['POSTO', 'GLOBAL'], true) => t("perfis.ambito_{$valor}"),
            is_array($valor) && array_is_list($valor) && array_filter($valor, is_array(...)) === [] => implode(', ', array_map(static fn (mixed $v): string => $descricoes[$v] ?? (string) $v, $valor)),
            is_array($valor) => (string) json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            default => (string) $valor,
        };
    }
}
