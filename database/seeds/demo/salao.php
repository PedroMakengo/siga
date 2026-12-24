<?php

declare(strict_types=1);

/** Um salão fictício. As duas primeiras cadeiras são de cabelo; a terceira, de unhas e rosto. */
return [
    'tipo' => 'beleza',
    // dias (0 = domingo), das, às
    'horario' => [[1, 2, 3, 4, 5, 6], '09:00', '19:00'],
    'entidade' => ['Salão de Demonstração', 'SALÃO'],
    'categorias' => ['Cabelo' => 'scissors', 'Unhas e rosto' => 'star'],
    // categoria, código, letra da senha, nome, duração (min), limite semanal (0 = sem limite), o que levar
    'servicos' => [
        ['Cabelo', 'CORTE', 'A', 'Corte de cabelo', 30, 0, []],
        ['Cabelo', 'TRANCAS', 'B', 'Tranças', 120, 0, ['As extensões, se quiser usar as suas']],
        ['Unhas e rosto', 'MANICURE', 'C', 'Manicure', 40, 0, []],
        ['Unhas e rosto', 'MAQUILHAGEM', 'D', 'Maquilhagem', 60, 0, []],
    ],
    'postos' => [['SAL01', 'Salão Kianda — Maianga', 'Luanda', 'Maianga']],
    'balcoes' => ['1' => ['CORTE', 'TRANCAS'], '2' => ['CORTE', 'TRANCAS'], '3' => ['MANICURE', 'MAQUILHAGEM']],
];
