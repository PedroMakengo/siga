<?php

declare(strict_types=1);

/**
 * Permissões e perfis iniciais (SDD 08 §8.1). Só alimenta o seed: depois disso
 * os perfis são geridos no backoffice e a base de dados é que manda.
 */
$permissoes = [
    'dashboard.ver' => 'Ver o dashboard',
    'agenda.ver' => 'Ver a agenda',
    'marcacoes.criar_por_utente' => 'Marcar em nome de um utente',
    'marcacoes.cancelar' => 'Cancelar marcações',
    'fila.ver' => 'Ver a fila',
    'fila.checkin' => 'Fazer check-in',
    'fila.walkin' => 'Emitir senhas sem marcação',
    'fila.atender' => 'Atender ao balcão',
    'postos.gerir' => 'Gerir estabelecimentos, horários e balcões',
    'servicos.gerir' => 'Gerir serviços',
    'bloqueios.gerir' => 'Gerir bloqueios e feriados',
    'funcionarios.gerir' => 'Gerir funcionários',
    'utentes.ver' => 'Ver utentes',
    'utentes.bloquear' => 'Bloquear utentes e levantar suspensões',
    'metricas.ver' => 'Ver métricas',
    'relatorios.exportar' => 'Exportar relatórios',
    'parametros.gerir' => 'Gerir parâmetros',
    'perfis.gerir' => 'Gerir perfis e permissões',
    'modelos.gerir' => 'Gerir modelos de notificação',
    'auditoria.ver' => 'Ver a auditoria',
];

return [
    'permissoes' => $permissoes,
    'perfis' => [
        'Administrador' => ['ambito' => 'GLOBAL', 'permissoes' => array_keys($permissoes)],
        'Gestor central' => ['ambito' => 'GLOBAL', 'permissoes' => [
            'dashboard.ver', 'agenda.ver', 'utentes.ver', 'metricas.ver', 'relatorios.exportar', 'auditoria.ver',
        ]],
        'Gestor de estabelecimento' => ['ambito' => 'POSTO', 'permissoes' => [
            'dashboard.ver', 'agenda.ver', 'marcacoes.criar_por_utente', 'marcacoes.cancelar',
            'fila.ver', 'fila.checkin', 'fila.walkin', 'fila.atender', 'postos.gerir', 'bloqueios.gerir',
            'funcionarios.gerir', 'utentes.ver', 'utentes.bloquear', 'metricas.ver', 'relatorios.exportar',
        ]],
        'Recepcionista' => ['ambito' => 'POSTO', 'permissoes' => [
            'agenda.ver', 'marcacoes.criar_por_utente', 'marcacoes.cancelar',
            'fila.ver', 'fila.checkin', 'fila.walkin', 'utentes.ver',
        ]],
        'Atendente' => ['ambito' => 'POSTO', 'permissoes' => ['agenda.ver', 'fila.ver', 'fila.atender']],
        'Médico' => ['ambito' => 'POSTO', 'permissoes' => ['agenda.ver', 'fila.ver', 'fila.atender']],
    ],
];
