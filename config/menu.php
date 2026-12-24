<?php

declare(strict_types=1);

/** Menu do backoffice: grupo => módulo => [ícone, permissão ou null, só para quem trabalha neste tipo de estabelecimento]. Cada módulo tem a sua rota em rotas.php. */
return [
    'atendimento' => [
        'inicio' => ['layout-dashboard', null],
        'agenda' => ['calendar-days', 'agenda.ver'],
        'recepcao' => ['ticket', 'fila.checkin'],
        'balcao' => ['monitor', 'fila.atender'],
    ],
    'numeros' => [
        'metricas' => ['chart-column', 'metricas.ver'],
        'relatorios' => ['file-spreadsheet', 'relatorios.exportar'],
    ],
    'gestao' => [
        'postos' => ['building-2', 'postos.gerir'],
        'servicos' => ['briefcase', 'servicos.gerir'],
        'medicos' => ['stethoscope', 'funcionarios.gerir', 'saude'],
        'bloqueios' => ['ban', 'bloqueios.gerir'],
        'utentes' => ['users', 'utentes.ver'],
        'funcionarios' => ['id-card', 'funcionarios.gerir'],
    ],
    'sistema' => [
        'perfis' => ['shield', 'perfis.gerir'],
        'modelos' => ['mail', 'modelos.gerir'],
        'configuracoes' => ['settings', 'parametros.gerir'],
        'auditoria' => ['history', 'auditoria.ver'],
    ],
];
