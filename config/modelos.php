<?php

declare(strict_types=1);

/**
 * Mensagens que o sistema envia (SDD 12 §12.2). O seed copia os textos para a base de dados, onde são editados no backoffice;
 * aqui ficam os originais, que se podem repor. São os mesmos para todos os estabelecimentos.
 * Os assuntos e os SMS não dizem o serviço: podem ser lidos por cima do ombro, e pode ser uma consulta (RF-78).
 *
 * chave => variáveis que o código preenche, as que não podem faltar, e os textos: EMAIL => [assunto, corpo], SMS => corpo.
 * Uma mensagem com variáveis obrigatórias leva um segredo ou um alerta de segurança: não se pode desligar.
 */
$marcacao = ['nome', 'codigo', 'servico', 'posto', 'morada', 'data', 'hora', 'documentos', 'link_marcacao', 'link_marcar'];

return [
    'conta_verificar_email' => [
        'variaveis' => ['nome', 'link'],
        'obrigatorias' => ['link'],
        'EMAIL' => ['Confirme o seu email', "Olá, {{nome}}.\n\nPara poder marcar, confirme o seu email neste endereço:\n{{link}}\n\nO endereço é válido durante 24 horas. Se não criou esta conta, ignore esta mensagem."],
    ],
    'conta_recuperar_senha' => [
        'variaveis' => ['nome', 'link'],
        'obrigatorias' => ['link'],
        'EMAIL' => ['Definir uma nova senha', "Olá, {{nome}}.\n\nPara definir uma nova senha, abra este endereço:\n{{link}}\n\nO endereço é válido durante 60 minutos e só pode ser usado uma vez. Se não fez este pedido, ignore esta mensagem: a sua senha continua igual."],
    ],
    'conta_criada_posto' => [
        'variaveis' => ['nome', 'link'],
        'obrigatorias' => ['link'],
        'EMAIL' => ['A sua conta no SIGA', "Olá, {{nome}}.\n\nCriámos uma conta em seu nome, para as suas marcações. Se quiser vê-las, mudá-las ou cancelá-las pela Internet, defina a sua senha neste endereço:\n{{link}}\n\nO endereço é válido durante 24 horas. Depois disso, use \"Esqueceu-se da senha?\" na página de entrada. Se não a pediu, ignore esta mensagem."],
    ],
    'conta_otp' => [
        'variaveis' => ['codigo'],
        'obrigatorias' => ['codigo'],
        'SMS' => 'SIGA: o seu codigo e {{codigo}}. Valido durante 10 minutos. Nao o partilhe com ninguem.',
    ],
    'marcacao_confirmada' => [
        'variaveis' => $marcacao,
        'obrigatorias' => [],
        'EMAIL' => ['Marcação confirmada: {{data}} às {{hora}}', "Olá, {{nome}}.\n\nA sua marcação está confirmada.\n\nCódigo: {{codigo}}\nServiço: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}, {{morada}}\n\nLeve:\n{{documentos}}\n\nPara ver o código QR, descarregar o comprovativo, reagendar ou cancelar:\n{{link_marcacao}}\n\nChegue 10 minutos antes. Se não puder ir, cancele, para outra pessoa poder usar a sua vaga."],
        'SMS' => 'SIGA: Marcacao {{codigo}}: {{data}} as {{hora}}, {{posto}}. Ver ou cancelar: {{link_marcacao}}',
    ],
    'marcacao_reagendada' => [
        'variaveis' => $marcacao,
        'obrigatorias' => [],
        'EMAIL' => ['Marcação reagendada: {{data}} às {{hora}}', "Olá, {{nome}}.\n\nA sua marcação {{codigo}} mudou de data.\n\nServiço: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}, {{morada}}\n\nLeve:\n{{documentos}}\n\nO código é o mesmo. Para ver o novo comprovativo:\n{{link_marcacao}}"],
        'SMS' => 'SIGA: Marcacao {{codigo}} mudou para {{data}} as {{hora}}, {{posto}}. Ver: {{link_marcacao}}',
    ],
    'marcacao_cancelada_utente' => [
        'variaveis' => $marcacao,
        'obrigatorias' => [],
        'EMAIL' => ['Marcação cancelada: {{data}} às {{hora}}', "Olá, {{nome}}.\n\nA sua marcação {{codigo}} foi cancelada, como pediu.\n\nServiço: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}\n\nSe não foi você, mude a senha da sua conta."],
    ],
    'marcacao_cancelada_posto' => [
        'variaveis' => $marcacao,
        'obrigatorias' => [],
        'EMAIL' => ['A sua marcação de {{data}} foi cancelada', "Olá, {{nome}}.\n\nPedimos desculpa: não vamos poder atender à hora que marcou, e a sua marcação {{codigo}} foi cancelada.\n\nServiço: {{servico}}\nEra para: {{data}}, às {{hora}}\nOnde: {{posto}}\n\nEste cancelamento não conta como falta nem para o limite por semana. Para escolher outra data:\n{{link_marcar}}"],
        'SMS' => 'SIGA: Tivemos de cancelar a marcacao {{codigo}} de {{data}} as {{hora}}. Desculpe. Marcar outra: {{link_marcar}}',
    ],
    'marcacao_movida_posto' => [
        'variaveis' => [...$marcacao, 'data_anterior', 'hora_anterior'],
        'obrigatorias' => [],
        'EMAIL' => ['A sua marcação mudou para {{data}} às {{hora}}', "Olá, {{nome}}.\n\nPedimos desculpa: não vamos poder atender à hora que marcou. Passámos a sua marcação {{codigo}} para a vaga livre mais próxima.\n\nServiço: {{servico}}\nEra para: {{data_anterior}}, às {{hora_anterior}}\nPassa para: {{data}}, às {{hora}}\nOnde: {{posto}}, {{morada}}\n\nO código é o mesmo. Se a nova data não lhe servir, pode mudá-la ou cancelar:\n{{link_marcacao}}"],
        'SMS' => 'SIGA: Tivemos de mudar a marcacao {{codigo}} para {{data}} as {{hora}}. Desculpe. Mudar ou cancelar: {{link_marcacao}}',
    ],
    'marcacao_lembrete' => [
        'variaveis' => $marcacao,
        'obrigatorias' => [],
        'EMAIL' => ['Lembrete: {{data}} às {{hora}}', "Olá, {{nome}}.\n\nLembramos que tem uma marcação.\n\nCódigo: {{codigo}}\nServiço: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}, {{morada}}\n\nLeve:\n{{documentos}}\n\nChegue 10 minutos antes. Se não puder ir, cancele, para não contar como falta:\n{{link_marcacao}}"],
        'SMS' => 'SIGA: Lembrete - {{data}} as {{hora}}, {{posto}}. Chegue 10 min antes. Cancelar: {{link_marcacao}}',
    ],
    'marcacao_falta' => [
        'variaveis' => [...$marcacao, 'faltas', 'faltas_limite'],
        'obrigatorias' => [],
        'EMAIL' => ['Faltou à marcação de {{data}}', "Olá, {{nome}}.\n\nNão foi atendido nesta marcação, porque não registámos a sua chegada a horas ou não respondeu às chamadas:\n\nServiço: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}\n\nTem {{faltas}} de {{faltas_limite}} faltas. Ao chegar ao limite, deixa de poder marcar online durante algum tempo. Quando não puder ir, cancele antes da hora.\n\nSe esteve lá, fale com a recepção."],
    ],
    'conta_suspensa' => [
        'variaveis' => [...$marcacao, 'faltas', 'faltas_limite', 'suspenso_ate'],
        'obrigatorias' => [],
        'EMAIL' => ['Não pode marcar online até {{suspenso_ate}}', "Olá, {{nome}}.\n\nFaltou a {{faltas}} marcações, a última em {{data}}, às {{hora}}. Por isso, não pode fazer novas marcações online até {{suspenso_ate}}. As que já tem mantêm-se.\n\nSe acha que é um engano, contacte: {{posto}}."],
        'SMS' => 'SIGA: Faltou a {{faltas}} marcacoes. Nao pode marcar online ate {{suspenso_ate}}. Se for engano, contacte-nos.',
    ],
    'avaliacao_pedido' => [
        'variaveis' => [...$marcacao, 'dias'],
        'obrigatorias' => [],
        'EMAIL' => ['Como correu o atendimento?', "Olá, {{nome}}.\n\nFoi atendido em {{posto}}, no dia {{data}}: {{servico}}.\n\nDiga-nos como correu, de 1 a 5. Demora menos de um minuto:\n{{link_marcacao}}\n\nPode avaliar durante {{dias}} dias."],
    ],
    'exportacao_pronta' => [
        'variaveis' => ['nome', 'relatorio', 'link', 'dias'],
        'obrigatorias' => [],
        'EMAIL' => ['O relatório está pronto: {{relatorio}}', "Olá, {{nome}}.\n\nO relatório que pediu está pronto: {{relatorio}}.\n\nPara o descarregar, entre no backoffice:\n{{link}}\n\nO ficheiro é apagado {{dias}} dias depois do pedido."],
    ],
    'agenda_do_dia' => [
        'variaveis' => ['nome', 'posto', 'data', 'marcacoes'],
        'obrigatorias' => [],
        'EMAIL' => ['Agenda de {{posto}}: {{data}}', "Olá, {{nome}}.\n\nSegue a agenda de hoje de {{posto}}, com {{marcacoes}} marcações.\n\nImprima-a ou guarde-a, para poder atender mesmo que o sistema fique em baixo. Tem dados pessoais: destrua-a no fim do dia."],
    ],
    'funcionario_boas_vindas' => [
        'variaveis' => ['nome', 'email', 'senha', 'link'],
        'obrigatorias' => ['senha', 'link'],
        'EMAIL' => ['A sua conta no backoffice do SIGA', "Olá, {{nome}}.\n\nFoi criada uma conta para si no backoffice do SIGA. Entre neste endereço:\n{{link}}\n\nEmail: {{email}}\nSenha provisória: {{senha}}\n\nNo primeiro login, vai escolher uma senha só sua. Não partilhe esta mensagem."],
    ],
    'funcionario_acesso_reposto' => [
        'variaveis' => ['nome', 'email', 'senha', 'link'],
        'obrigatorias' => ['senha', 'link'],
        'EMAIL' => ['Nova senha provisória do SIGA', "Olá, {{nome}}.\n\nO seu acesso ao backoffice foi reposto. Entre neste endereço:\n{{link}}\n\nEmail: {{email}}\nSenha provisória: {{senha}}\n\nAo entrar, vai escolher uma nova senha. Se usava uma aplicação de autenticação, terá de a associar outra vez.\n\nSe não pediu isto, avise o seu gestor."],
    ],
    'alerta_funcionario_bloqueado' => [
        'variaveis' => ['nome', 'funcionario', 'ip'],
        'obrigatorias' => ['funcionario'],
        'EMAIL' => ['Login de funcionário bloqueado', "Olá, {{nome}}.\n\nO login de {{funcionario}} foi bloqueado durante 30 minutos, depois de 5 tentativas falhadas a partir do endereço {{ip}}.\n\nSe não foi o próprio, mude a senha desta conta."],
    ],
];
