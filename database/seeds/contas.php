<?php

declare(strict_types=1);

use App\Core\Database;
use App\Shared\Senha;
use App\Shared\Totp;

/**
 * Uma equipa para uma clínica, outra para um posto, quem gere o salão e o restaurante, e utentes em várias situações, para experimentar todos os módulos em local
 * (ver `contas-teste` em bin/console). Repetir repõe estas contas, e só estas: senha, segundo factor, perfil, postos e bloqueios.
 */
return static function (Database $db, string $senha): array {
    $hash = Senha::hash($senha);
    $contas = [];

    foreach ([
        ['helena.cardoso', 'Helena Cardoso', 'Administrador', null, 'Tudo: serviços, perfis, mensagens, configurações e auditoria'],
        ['mario.sebastiao', 'Mário Sebastião', 'Gestor central', null, 'Vê os números e a agenda de todos os estabelecimentos'],
        ['graca.manuel', 'Graça Manuel', 'Gestor de estabelecimento', 'CLA01', 'Gere a Clínica de Luanda e abre o painel da TV'],
        ['rita.fernandes', 'Rita Fernandes', 'Recepcionista', 'CLA01', 'Recepção da Clínica de Luanda'],
        ['paulo.neto', 'Paulo Neto', 'Médico', 'CLA01', 'Clínica geral na Clínica de Luanda, no consultório 1'],
        ['aida.domingos', 'Aida Domingos', 'Médico', 'CLA01', 'Pediatria na Clínica de Luanda, no consultório 3'],
        ['lurdes.bumba', 'Lurdes Bumba', 'Atendente', 'CLA01', 'Análises e ecografias na Clínica de Luanda, no consultório 5'],
        ['weza.sambo', 'Weza Sambo', 'Médico', 'CBG01', 'Clínica geral na Clínica de Benguela'],
        ['isaac.ngongo', 'Isaac Ngongo', 'Médico', 'CHB01', 'Pediatria na Clínica do Huambo'],
        ['bento.cassinda', 'Bento Cassinda', 'Gestor de estabelecimento', 'LDA01', 'Gere o Posto de Luanda, onde se trata do BI e do passaporte'],
        ['paulina.katito', 'Paulina Katito', 'Recepcionista', 'LDA01', 'Recepção do Posto de Luanda'],
        ['simao.lucas', 'Simão Lucas', 'Atendente', 'LDA01', 'Atende ao balcão no Posto de Luanda'],
        ['joana.chitula', 'Joana Chitula', 'Gestor de estabelecimento', 'SAL01', 'Gere o salão: recebe, chama e atende'],
        ['nadia.quissanga', 'Nádia Quissanga', 'Gestor de estabelecimento', 'RES01', 'Gere o restaurante: recebe, chama e atende'],
    ] as [$conta, $nome, $perfil, $posto, $nota]) {
        $email = "{$conta}@siga.test";
        $linha = $db->linha('SELECT id, ambito FROM perfis WHERE nome = ?', [$perfil])
            ?? throw new RuntimeException("Falta o perfil {$perfil}. Corra primeiro o seed.");
        $segredo = $linha['ambito'] === 'GLOBAL' ? Totp::novoSegredo() : null;
        $dados = [
            'nome' => $nome, 'perfil_id' => $linha['id'], 'senha_hash' => $hash, 'deve_mudar_senha' => 0, 'activo' => 1,
            'dois_fatores_secret' => $segredo, 'dois_fatores_ultimo_passo' => null, 'tentativas_login' => 0, 'bloqueado_login_ate' => null,
        ];
        $id = (int) $db->valor('SELECT id FROM funcionarios WHERE email = ?', [$email]);
        if ($id > 0) {
            $db->actualizar('funcionarios', $id, $dados);
            $db->executar('DELETE FROM funcionario_postos WHERE funcionario_id = ?', [$id]);
            $db->executar('DELETE FROM funcionario_balcoes WHERE funcionario_id = ?', [$id]);
        } else {
            $id = $db->inserir('funcionarios', $dados + ['email' => $email]);
        }
        if ($posto !== null) {
            $postoId = $db->valor('SELECT id FROM postos WHERE codigo = ?', [$posto]);
            if ($postoId === false) {
                throw new RuntimeException("Falta o estabelecimento {$posto}. Corra primeiro o seed --demo.");
            }
            $db->executar('INSERT INTO funcionario_postos (funcionario_id, posto_id) VALUES (?, ?)', [$id, $postoId]);
            // Um balcão deixado aberto onde a pessoa já não trabalha impedia-a de abrir outro.
            $db->executar('UPDATE sessoes_balcao SET fim = NOW() WHERE funcionario_id = ? AND fim IS NULL AND balcao_id NOT IN (SELECT id FROM balcoes WHERE posto_id = ?)', [$id, $postoId]);
        }
        if ($perfil === 'Médico') {
            // A conta passa a ser a do médico com o mesmo nome, para ele ver só os seus pacientes.
            $db->executar('UPDATE profissionais SET funcionario_id = ? WHERE funcionario_id IS NULL AND nome LIKE ?', [$id, "% {$nome}"]);
        }
        $contas[] = ['area' => 'admin', 'email' => $email, 'nome' => $nome, 'perfil' => $perfil, 'nota' => $nota, 'segredo' => $segredo];
    }

    $bi = $db->valor("SELECT id FROM tipos_documento WHERE codigo = 'BI'");
    $agora = date('Y-m-d H:i:s');
    foreach ([
        ['teresa.cassule', 'Teresa Cassule', '004567018LA041', '+244923000011', [], 'Conta normal, pronta a marcar'],
        ['pedro.lukoki', 'Pedro Lukoki', '005678129LA042', '+244923000012', ['prioritario' => 1, 'data_nascimento' => '1953-08-21'], 'Declarou atendimento prioritário'],
        ['sara.kiala', 'Sara Kiala', '006789230BA043', '+244923000013', ['suspenso_ate' => date('Y-m-d H:i:s', strtotime('+30 days'))], 'Suspensa por faltas: entra, mas não marca'],
        ['joao.mateus', 'João Mateus', '007890341HO044', '+244923000014', ['email_verificado_em' => null, 'telemovel_verificado_em' => null], 'Ainda não confirmou o email: não marca enquanto não o fizer'],
        ['marta.sozinho', 'Marta Sozinho', '008901452LA045', '+244923000015', ['estado' => 'BLOQUEADO', 'motivo_bloqueio' => 'Dados falsos no registo'], 'Bloqueada pela equipa: não consegue entrar'],
    ] as [$conta, $nome, $documento, $telemovel, $caso, $nota]) {
        $email = "{$conta}@siga.test";
        $dados = $caso + [
            'nome_completo' => $nome, 'tipo_documento_id' => $bi, 'numero_documento' => $documento, 'data_nascimento' => '1990-05-10',
            'telemovel' => $telemovel, 'senha_hash' => $hash, 'email_verificado_em' => $agora, 'telemovel_verificado_em' => $agora,
            'prioritario' => 0, 'suspenso_ate' => null, 'estado' => 'ACTIVO', 'motivo_bloqueio' => null,
            'tentativas_login' => 0, 'bloqueado_login_ate' => null, 'aceitou_termos_em' => $agora, 'consentiu_saude_em' => $agora, // já podem marcar em clínicas (SDD 16 §16.4)
        ];
        $id = (int) $db->valor('SELECT id FROM utentes WHERE email = ?', [$email]);
        if ($id > 0) {
            $db->actualizar('utentes', $id, $dados);
        } else {
            $id = $db->inserir('utentes', $dados + ['email' => $email]);
        }
        if ($conta === 'teresa.cassule' && $db->valor('SELECT 1 FROM dependentes WHERE utente_id = ? LIMIT 1', [$id]) === false) {
            $db->inserir('dependentes', ['utente_id' => $id, 'nome_completo' => 'Nelo Cassule', 'data_nascimento' => '2020-03-04', 'parentesco' => 'FILHO', 'consentiu_em' => $agora]);
        }
        $contas[] = ['area' => 'site', 'email' => $email, 'nome' => $nome, 'perfil' => 'Utente', 'nota' => $nota, 'segredo' => null];
    }

    return $contas;
};
