<?php

declare(strict_types=1);

/** Parâmetros editáveis (SDD 03 §3.3): chave => [mínimo, máximo, pode ter valor próprio por posto, valor de origem]. */
return [
    'antecedencia_min_horas' => [0, 720, true, 24],
    'antecedencia_max_dias' => [1, 365, true, 30],
    'cancelamento_min_horas' => [0, 168, false, 2],
    'max_reagendamentos' => [0, 20, false, 2],
    'reserva_temporaria_min' => [2, 60, false, 10],
    'tolerancia_atraso_min' => [0, 120, true, 15],
    'checkin_antecedencia_min' => [0, 720, true, 60],
    'faltas_limite' => [1, 20, false, 3],
    'faltas_janela_dias' => [1, 365, false, 90],
    'suspensao_dias' => [1, 365, false, 30],
    'lembrete_horas_antes' => [1, 168, false, 24],
    'retencao_meses' => [6, 120, false, 24],
];
