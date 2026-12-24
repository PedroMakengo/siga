<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Core\Config;
use App\Core\Database;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Shared\Exceptions\ErroValidacao;

/** Parâmetros globais, com valor próprio por posto nos que o permitem (RF-66, SDD 03 §3.3). */
final class ParametroService
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly AuditoriaService $auditoria,
    ) {
    }

    /** Valor em vigor: o do posto, se existir, ou o global. */
    public function inteiro(string $chave, int $posto = 0): int
    {
        return (int) $this->db->valor(
            'SELECT valor FROM parametros WHERE chave = ? AND posto_id IN (0, ?) ORDER BY posto_id DESC LIMIT 1',
            [$chave, $posto],
        );
    }

    /** @return list<array{chave: string, descricao: string, global: string, valor: ?string, minimo: int, maximo: int, omissao: int}> */
    public function listar(int $posto = 0): array
    {
        $globais = $this->valores(0);
        $proprios = $posto === 0 ? $globais : $this->valores($posto);
        $lista = [];
        foreach ($this->definicoes($posto) as $chave => [$minimo, $maximo, , $omissao]) {
            $lista[] = [
                'chave' => $chave,
                'descricao' => t("parametro.{$chave}"),
                'global' => $globais[$chave] ?? '',
                'valor' => $proprios[$chave] ?? null,
                'minimo' => $minimo,
                'maximo' => $maximo,
                'omissao' => $omissao,
            ];
        }

        return $lista;
    }

    /** @return array<string, list<array{posto_id: int, nome: string, valor: string}>> chave => postos com outro valor */
    public function proprios(): array
    {
        $proprios = [];
        foreach ($this->db->linhas('SELECT l.chave, l.valor, l.posto_id, p.nome FROM parametros l JOIN postos p ON p.id = l.posto_id
            JOIN parametros g ON g.chave = l.chave AND g.posto_id = 0 WHERE l.valor <> g.valor ORDER BY p.nome') as $l) {
            $proprios[$l['chave']][] = ['posto_id' => (int) $l['posto_id'], 'nome' => $l['nome'], 'valor' => $l['valor']];
        }

        return $proprios;
    }

    /**
     * Num posto, um campo vazio volta a usar o valor global.
     *
     * @param array<string, mixed> $dados
     */
    public function guardar(array $dados, int $posto = 0): void
    {
        $novos = [];
        $erros = [];
        foreach ($this->definicoes($posto) as $chave => [$minimo, $maximo]) {
            $texto = is_scalar($dados[$chave] ?? null) ? trim((string) $dados[$chave]) : '';
            if ($texto === '' && $posto !== 0) {
                $novos[$chave] = null;
                continue;
            }
            $valor = filter_var($texto, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimo, 'max_range' => $maximo]]);
            if ($valor === false) {
                $erros[$chave] = [t('validacao.entre', ['arg' => "{$minimo} e {$maximo}"])];
            } else {
                $novos[$chave] = (string) $valor;
            }
        }

        // Com a antecedência mínima maior do que a máxima, nunca haveria dias para marcar.
        $emVigor = static fn (string $chave, array $globais): int => (int) ($novos[$chave] ?? $globais[$chave] ?? 0);
        if ($erros === []) {
            $globais = $this->valores(0);
            if ($emVigor('antecedencia_min_horas', $globais) >= 24 * $emVigor('antecedencia_max_dias', $globais)) {
                $erros['antecedencia_min_horas'] = [t('parametro.janela_vazia')];
            }
        }
        if ($erros !== []) {
            throw new ErroValidacao($erros);
        }

        $this->db->transaccao(function () use ($novos, $posto): void {
            $antes = $this->valores($posto);
            foreach ($novos as $chave => $valor) {
                if ($valor === null) {
                    $this->db->executar('DELETE FROM parametros WHERE chave = ? AND posto_id = ?', [$chave, $posto]);
                } else {
                    $this->db->executar(
                        'INSERT INTO parametros (chave, posto_id, valor) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)',
                        [$chave, $posto, $valor],
                    );
                }
            }
            $this->auditoria->registarDiferencas('parametros.alterados', 'parametros', $posto, $antes, $novos);
        });
    }

    /** @return array<string, array{int, int, bool, int}> */
    private function definicoes(int $posto): array
    {
        return array_filter($this->config->get('parametros'), static fn (array $d): bool => $posto === 0 || $d[2]);
    }

    /** @return array<string, string> */
    private function valores(int $posto): array
    {
        return array_column($this->db->linhas('SELECT chave, valor FROM parametros WHERE posto_id = ?', [$posto]), 'valor', 'chave');
    }
}
