<?php

declare(strict_types=1);

use App\Core\Database;

/** Os médicos entram à parte, para também chegarem a uma demonstração criada antes de os haver. @param array<string, mixed> $demo */
$medicos = static function (Database $db, array $demo): void {
    if (!isset($demo['medicos']) || $db->valor('SELECT 1 FROM profissionais LIMIT 1') !== false) {
        return;
    }
    foreach ($demo['com_medico'] as $codigo) {
        $db->executar('UPDATE servicos SET com_profissional = 1 WHERE codigo = ?', [$codigo]);
    }
    foreach ($demo['medicos'] as $n => [$nome, $especialidade, $servicos, $horario]) {
        $id = $db->inserir('profissionais', ['nome' => $nome, 'especialidade' => $especialidade, 'numero_ordem' => sprintf('DEMO-%03d', $n + 1),
            'funcionario_id' => $db->valor('SELECT id FROM funcionarios WHERE nome = ?', [preg_replace('/^\\S+ /', '', $nome)]) ?: null]);
        foreach ($servicos as $codigo) {
            $db->executar('INSERT INTO profissional_servicos (profissional_id, servico_id) SELECT ?, id FROM servicos WHERE codigo = ?', [$id, $codigo]);
        }
        foreach ($horario as [$posto, $dias, $inicio, $fim]) {
            foreach ($dias as $dia) {
                $db->executar('INSERT INTO horarios_profissional (profissional_id, posto_id, dia_semana, hora_inicio, hora_fim) SELECT ?, id, ?, ?, ? FROM postos WHERE codigo = ?', [$id, $dia, $inicio, $fim, $posto]);
            }
        }
    }
};

/**
 * Dados fictícios para desenvolvimento e demonstração (SDD 05 §5.3): estabelecimentos de vários tipos no mesmo SIGA.
 * Só junta os que faltarem, pelo código.
 */
return static function (Database $db) use ($medicos): void {
    foreach (['publico', 'clinica', 'salao', 'restaurante'] as $ficheiro) {
        $demo = require __DIR__ . "/demo/{$ficheiro}.php";
        $novos = array_filter($demo['postos'], static fn (array $p): bool => $db->valor('SELECT 1 FROM postos WHERE codigo = ?', [$p[0]]) === false);
        if ($novos === []) {
            $medicos($db, $demo);
            continue;
        }

        $entidade = $db->valor('SELECT id FROM entidades WHERE nome = ?', [$demo['entidade'][0]])
            ?: $db->inserir('entidades', array_combine(['nome', 'sigla'], $demo['entidade']));

        $categorias = [];
        foreach ($demo['categorias'] as $nome => $icone) {
            $categorias[$nome] = $db->valor('SELECT id FROM categorias_servico WHERE nome = ? AND tipo = ?', [$nome, $demo['tipo']])
                ?: $db->inserir('categorias_servico', ['nome' => $nome, 'tipo' => $demo['tipo'], 'icone' => $icone, 'ordem' => count($categorias)]);
        }

        $servicos = [];
        foreach ($demo['servicos'] as [$categoria, $codigo, $letra, $nome, $duracao, $limite, $documentos]) {
            $servicos[$codigo] = $db->valor('SELECT id FROM servicos WHERE codigo = ?', [$codigo]) ?: $db->inserir('servicos', [
                'categoria_id' => $categorias[$categoria], 'codigo' => $codigo, 'letra_senha' => $letra, 'nome' => $nome, 'duracao_min' => $duracao,
                'limite_semanal' => $limite, 'documentos_necessarios' => json_encode($documentos, JSON_UNESCAPED_UNICODE),
            ]);
        }

        [$dias, $inicio, $fim] = $demo['horario'];
        foreach ($novos as [$codigo, $nome, $provincia, $municipio]) {
            $posto = $db->inserir('postos', ['entidade_id' => $entidade, 'codigo' => $codigo, 'nome' => $nome, 'tipo' => $demo['tipo'],
                'provincia' => $provincia, 'municipio' => $municipio, 'morada' => 'Morada de demonstração']);
            foreach ($dias as $dia) {
                $db->executar('INSERT INTO horarios_posto (posto_id, dia_semana, hora_inicio, hora_fim) VALUES (?, ?, ?, ?)', [$posto, $dia, $inicio, $fim]);
            }
            foreach ($servicos as $servico) {
                $db->executar('INSERT INTO posto_servicos (posto_id, servico_id) VALUES (?, ?)', [$posto, $servico]);
            }
            foreach ($demo['balcoes'] as $numero => $atende) {
                $balcao = $db->inserir('balcoes', ['posto_id' => $posto, 'numero' => (string) $numero]);
                foreach ($atende as $codigoServico) {
                    $db->executar('INSERT INTO balcao_servicos (balcao_id, servico_id) VALUES (?, ?)', [$balcao, $servicos[$codigoServico]]);
                }
            }
        }
        $medicos($db, $demo);
    }
};
