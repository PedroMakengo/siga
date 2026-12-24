<?php

declare(strict_types=1);

/** Um restaurante fictício. Aqui o que se marca são mesas. */
return [
    'tipo' => 'restaurante',
    // dias (0 = domingo), das, às
    'horario' => [[0, 2, 3, 4, 5, 6], '12:00', '22:30'],
    'entidade' => ['Restaurante de Demonstração', 'RESTAURANTE'],
    'categorias' => ['Mesas' => 'utensils'],
    // categoria, código, letra da senha, nome, duração (min), limite semanal (0 = sem limite), o que levar
    'servicos' => [
        ['Mesas', 'MESA-2', 'A', 'Mesa para 2 pessoas', 90, 0, []],
        ['Mesas', 'MESA-4', 'B', 'Mesa para 4 pessoas', 90, 0, []],
        ['Mesas', 'MESA-GRUPO', 'C', 'Mesa para grupo, até 10 pessoas', 120, 0, []],
    ],
    'postos' => [['RES01', 'Restaurante Mufete — Ilha', 'Luanda', 'Ingombota']],
    'balcoes' => ['1' => ['MESA-2'], '2' => ['MESA-2'], '3' => ['MESA-4'], '4' => ['MESA-4'], '5' => ['MESA-GRUPO']],
];
