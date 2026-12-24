<?php

declare(strict_types=1);

use App\Core\Database;
use App\Shared\FeriadosAngola;

/** Dados sem os quais o sistema não funciona. Pode correr várias vezes: nunca altera o que já existe. */
return static function (Database $db): void {
    foreach ([
        ['BI', 'Bilhete de Identidade', '^[0-9]{9}[A-Z]{2}[0-9]{3}$'],
        ['PASSAPORTE', 'Passaporte', '^[A-Z0-9]{6,12}$'],
        ['CARTAO_RESIDENTE', 'Cartão de residente', '^[A-Z0-9]{6,20}$'],
    ] as $tipo) {
        $db->executar('INSERT INTO tipos_documento (codigo, nome, regex_validacao) SELECT ?, ?, ? FROM DUAL
            WHERE NOT EXISTS (SELECT 1 FROM tipos_documento WHERE codigo = ?)', [...$tipo, $tipo[0]]);
    }

    // SDD 03 §3.3. Os parâmetros por serviço ou por posto são colunas dessas tabelas.
    $parametros = require dirname(__DIR__, 2) . '/config/parametros.php';
    foreach ([
        ['antecedencia_min_horas', 'Antecedência mínima para marcar, em horas (RN-05)'],
        ['antecedencia_max_dias', 'Antecedência máxima para marcar, em dias (RN-05)'],
        ['cancelamento_min_horas', 'Até quantas horas antes o utente pode cancelar (RN-03)'],
        ['max_reagendamentos', 'Reagendamentos permitidos por marcação (RN-04)'],
        ['reserva_temporaria_min', 'Duração da reserva temporária, em minutos (RN-07)'],
        ['tolerancia_atraso_min', 'Tolerância de atraso no check-in, em minutos (RN-06)'],
        ['checkin_antecedencia_min', 'Quanto tempo antes da hora marcada se pode fazer check-in, em minutos'],
        ['faltas_limite', 'Faltas que levam à suspensão (RN-06)'],
        ['faltas_janela_dias', 'Período em que as faltas são contadas, em dias (RN-06)'],
        ['suspensao_dias', 'Duração da suspensão, em dias (RN-06)'],
        ['lembrete_horas_antes', 'Quantas horas antes é enviado o lembrete'],
        ['retencao_meses', 'Meses até as marcações antigas ficarem sem dados pessoais'],
    ] as [$chave, $descricao]) {
        $db->executar('INSERT IGNORE INTO parametros (chave, valor, descricao) VALUES (?, ?, ?)', [$chave, (string) $parametros[$chave][3], $descricao]);
    }

    foreach (require dirname(__DIR__, 2) . '/config/modelos.php' as $chave => $modelo) {
        foreach (array_intersect_key($modelo, ['EMAIL' => 1, 'SMS' => 1]) as $canal => $texto) {
            [$assunto, $corpo] = is_array($texto) ? $texto : [null, $texto];
            $db->executar('INSERT IGNORE INTO modelos_notificacao (chave, canal, assunto, corpo) VALUES (?, ?, ?, ?)', [$chave, $canal, $assunto, $corpo]);
        }
    }

    $anoActual = (int) date('Y');
    foreach ([$anoActual, $anoActual + 1] as $ano) {
        foreach (FeriadosAngola::doAno($ano) as $data => $nome) {
            $db->executar('INSERT IGNORE INTO feriados (data, nome) VALUES (?, ?)', [$data, $nome]);
        }
    }

    $config = require dirname(__DIR__, 2) . '/config/permissoes.php';
    foreach ($config['permissoes'] as $chave => $descricao) {
        $db->executar('INSERT IGNORE INTO permissoes (chave, descricao) VALUES (?, ?)', [$chave, $descricao]);
    }
    foreach ($config['perfis'] as $nome => $perfil) {
        // Um perfil que já existe pode ter sido alterado no backoffice: não se mexe.
        if ($db->valor('SELECT 1 FROM perfis WHERE nome = ?', [$nome]) !== false) {
            continue;
        }
        $db->executar('INSERT INTO perfis (nome, ambito) VALUES (?, ?)', [$nome, $perfil['ambito']]);
        $perfilId = $db->pdo()->lastInsertId();
        foreach ($perfil['permissoes'] as $chave) {
            $db->executar('INSERT INTO perfil_permissoes (perfil_id, permissao_id)
                SELECT ?, id FROM permissoes WHERE chave = ?', [$perfilId, $chave]);
        }
    }
};
