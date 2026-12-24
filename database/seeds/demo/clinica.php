<?php

declare(strict_types=1);

/** Uma clínica fictícia. Cada consultório faz só as consultas da sua especialidade. */
return [
    'tipo' => 'saude',
    // dias (0 = domingo), das, às
    'horario' => [[1, 2, 3, 4, 5], '08:00', '15:30'],
    'entidade' => ['Clínica de Demonstração', 'CLÍNICA'],
    'categorias' => ['Clínica geral' => 'stethoscope', 'Pediatria' => 'baby', 'Especialidades' => 'heart-pulse', 'Exames' => 'flask-conical'],
    // categoria, código, letra da senha, nome, duração (min), limite semanal (0 = sem limite), o que levar
    'servicos' => [
        ['Clínica geral', 'CLINICA-GERAL', 'A', 'Consulta de clínica geral', 20, 0, ['Exames anteriores, se tiver', 'Lista dos medicamentos que toma']],
        ['Clínica geral', 'ROTINA', 'B', 'Consulta de rotina', 20, 0, ['Exames do último ano']],
        ['Pediatria', 'PEDIATRIA', 'C', 'Consulta de pediatria', 30, 0, ['Caderneta de saúde da criança', 'Boletim de vacinas']],
        ['Especialidades', 'GINECOLOGIA', 'D', 'Consulta de ginecologia', 30, 0, ['Exames anteriores, se tiver']],
        ['Especialidades', 'CARDIOLOGIA', 'E', 'Consulta de cardiologia', 30, 0, ['Electrocardiogramas anteriores', 'Lista dos medicamentos que toma']],
        ['Especialidades', 'DERMATOLOGIA', 'F', 'Consulta de dermatologia', 20, 0, []],
        ['Exames', 'ANALISES', 'G', 'Análises clínicas', 10, 0, ['Pedido do médico', 'Venha em jejum, se o pedido o disser']],
        ['Exames', 'ECOGRAFIA', 'H', 'Ecografia', 20, 0, ['Pedido do médico', 'Ecografias anteriores']],
    ],
    'postos' => [
        ['CLA01', 'Clínica de Luanda — Talatona', 'Luanda', 'Talatona'],
        ['CBG01', 'Clínica de Benguela', 'Benguela', 'Benguela'],
        ['CHB01', 'Clínica do Huambo', 'Huambo', 'Huambo'],
    ],
    'balcoes' => [
        '1' => ['CLINICA-GERAL', 'ROTINA'],
        '2' => ['CLINICA-GERAL', 'ROTINA'],
        '3' => ['PEDIATRIA'],
        '4' => ['GINECOLOGIA', 'CARDIOLOGIA', 'DERMATOLOGIA'],
        '5' => ['ANALISES', 'ECOGRAFIA'],
    ],
    // As análises e a ecografia ficam sem médico: quem estiver no consultório atende.
    'com_medico' => ['CLINICA-GERAL', 'ROTINA', 'PEDIATRIA', 'GINECOLOGIA', 'CARDIOLOGIA', 'DERMATOLOGIA'],
    // nome, especialidade, consultas que faz, horário: [clínica, dias (1 = segunda), das, às]
    'medicos' => [
        ['Dr. Paulo Neto', 'Clínica geral', ['CLINICA-GERAL', 'ROTINA'], [['CLA01', [1, 2, 3, 4, 5], '08:00', '15:30']]],
        ['Dr.ª Aida Domingos', 'Pediatria', ['PEDIATRIA', 'CLINICA-GERAL'], [['CLA01', [1, 2, 3, 4, 5], '08:00', '13:00']]],
        ['Dr.ª Nzinga Kiala', 'Cardiologia', ['CARDIOLOGIA'], [['CLA01', [1, 3, 5], '08:00', '12:00'], ['CBG01', [2, 4], '09:00', '15:00']]],
        ['Dr. Mateus Cassoma', 'Cardiologia', ['CARDIOLOGIA', 'ROTINA'], [['CLA01', [2, 4], '10:00', '15:30']]],
        ['Dr.ª Luena Capitango', 'Ginecologia e obstetrícia', ['GINECOLOGIA'], [['CLA01', [2, 3, 4], '08:00', '14:00'], ['CHB01', [1, 5], '08:00', '15:00']]],
        ['Dr. Domingos Tchissola', 'Dermatologia', ['DERMATOLOGIA'], [['CLA01', [1, 4], '08:00', '12:00'], ['CBG01', [5], '08:00', '14:00']]],
        ['Dr.ª Weza Sambo', 'Medicina interna', ['CLINICA-GERAL', 'ROTINA'], [['CBG01', [1, 2, 3, 4, 5], '08:00', '15:30']]],
        ['Dr. Isaac Ngongo', 'Pediatria', ['PEDIATRIA', 'CLINICA-GERAL'], [['CHB01', [1, 2, 3, 4, 5], '08:00', '15:30']]],
    ],
];
