<?php

declare(strict_types=1);

/**
 * Mensagens de uma clínica: só os textos que mudam em relação a config/modelos.php.
 * Os SMS e os assuntos não dizem que consulta é: podem ser lidos por cima do ombro (RF-78).
 */
return [
    'conta_verificar_email' => [
        'EMAIL' => ['Confirme o seu email', "Olá, {{nome}}.\n\nPara poder marcar consultas, confirme o seu email neste endereço:\n{{link}}\n\nO endereço é válido durante 24 horas. Se não criou esta conta, ignore esta mensagem."],
    ],
    'conta_criada_posto' => [
        'EMAIL' => ['A sua conta no SIGA', "Olá, {{nome}}.\n\nA clínica criou uma conta em seu nome, para as suas marcações. Se quiser vê-las, mudá-las ou cancelá-las pela Internet, defina a sua senha neste endereço:\n{{link}}\n\nO endereço é válido durante 24 horas. Depois disso, use \"Esqueceu-se da senha?\" na página de entrada. Se não pediu nada a nenhuma clínica, ignore esta mensagem."],
    ],
    'marcacao_confirmada' => [
        'EMAIL' => ['Marcação confirmada: {{data}} às {{hora}}', "Olá, {{nome}}.\n\nA sua marcação está confirmada.\n\nCódigo: {{codigo}}\nConsulta: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}, {{morada}}\n\nLeve:\n{{documentos}}\n\nPara ver o código QR, descarregar o comprovativo, reagendar ou cancelar:\n{{link_marcacao}}\n\nChegue 10 minutos antes. Se não puder ir, cancele, para outra pessoa poder usar a sua vaga."],
    ],
    'marcacao_reagendada' => [
        'EMAIL' => ['Marcação reagendada: {{data}} às {{hora}}', "Olá, {{nome}}.\n\nA sua marcação {{codigo}} mudou de data.\n\nConsulta: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}, {{morada}}\n\nLeve:\n{{documentos}}\n\nO código é o mesmo. Para ver o novo comprovativo:\n{{link_marcacao}}"],
    ],
    'marcacao_cancelada_utente' => [
        'EMAIL' => ['Marcação cancelada: {{data}} às {{hora}}', "Olá, {{nome}}.\n\nA sua marcação {{codigo}} foi cancelada, como pediu.\n\nConsulta: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}\n\nSe não foi você, mude a senha da sua conta."],
    ],
    'marcacao_cancelada_posto' => [
        'EMAIL' => ['A clínica cancelou a sua marcação de {{data}}', "Olá, {{nome}}.\n\nPedimos desculpa: a clínica não vai poder atender à hora que marcou, e a sua marcação {{codigo}} foi cancelada.\n\nConsulta: {{servico}}\nEra para: {{data}}, às {{hora}}\nClínica: {{posto}}\n\nEste cancelamento não conta como falta nem para o limite por semana. Para escolher outra data:\n{{link_marcar}}"],
        'SMS' => 'SIGA: A clinica cancelou a marcacao {{codigo}} de {{data}} as {{hora}}. Desculpe. Marcar outra: {{link_marcar}}',
    ],
    'marcacao_movida_posto' => [
        'EMAIL' => ['A clínica mudou a sua marcação para {{data}} às {{hora}}', "Olá, {{nome}}.\n\nPedimos desculpa: a clínica não vai poder atender à hora que marcou. Passámos a sua marcação {{codigo}} para a vaga livre mais próxima.\n\nConsulta: {{servico}}\nEra para: {{data_anterior}}, às {{hora_anterior}}\nPassa para: {{data}}, às {{hora}}\nOnde: {{posto}}, {{morada}}\n\nO código é o mesmo. Se a nova data não lhe servir, pode mudá-la ou cancelar:\n{{link_marcacao}}"],
        'SMS' => 'SIGA: A clinica mudou a marcacao {{codigo}} para {{data}} as {{hora}}. Desculpe. Mudar ou cancelar: {{link_marcacao}}',
    ],
    'marcacao_lembrete' => [
        'EMAIL' => ['Lembrete: {{data}} às {{hora}}', "Olá, {{nome}}.\n\nLembramos que tem uma marcação.\n\nCódigo: {{codigo}}\nConsulta: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}, {{morada}}\n\nLeve:\n{{documentos}}\n\nChegue 10 minutos antes. Se não puder ir, cancele, para não contar como falta:\n{{link_marcacao}}"],
    ],
    'marcacao_falta' => [
        'EMAIL' => ['Faltou à marcação de {{data}}', "Olá, {{nome}}.\n\nNão foi atendido nesta marcação, porque não registámos a sua chegada a horas ou não respondeu às chamadas:\n\nConsulta: {{servico}}\nQuando: {{data}}, às {{hora}}\nOnde: {{posto}}\n\nTem {{faltas}} de {{faltas_limite}} faltas. Ao chegar ao limite, deixa de poder marcar online durante algum tempo. Quando não puder ir, cancele antes da hora.\n\nSe esteve na clínica, fale com a recepção."],
    ],
    'conta_suspensa' => [
        'EMAIL' => ['Não pode marcar online até {{suspenso_ate}}', "Olá, {{nome}}.\n\nFaltou a {{faltas}} marcações, a última em {{data}}, às {{hora}}. Por isso, não pode fazer novas marcações online até {{suspenso_ate}}. As que já tem mantêm-se.\n\nSe acha que é um engano, fale com a clínica: {{posto}}."],
        'SMS' => 'SIGA: Faltou a {{faltas}} marcacoes. Nao pode marcar online ate {{suspenso_ate}}. Se for engano, fale com a clinica.',
    ],
];
