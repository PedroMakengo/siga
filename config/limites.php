<?php

declare(strict_types=1);

/** Limites de pedidos (SDD 06 §6.8): nome => [máximo, janela em segundos]. */
return [
    'geral' => [120, 60],
    'login' => [5, 60],
    'registo' => [3, 3600],
    'documento' => [20, 3600],
    'recuperar-senha' => [3, 3600],
    'token' => [20, 3600],
    'reenviar-verificacao' => [3, 3600],
    'reservar' => [10, 60],
    'disponibilidade' => [60, 60],
    'otp' => [3, 3600],
    'modelo-teste' => [10, 3600],
    // Por posto: chega para uma fila à porta e trava quem tenta adivinhar códigos ou gastar as senhas.
    'aparelho-codigo' => [30, 60],
    'aparelho-senha' => [20, 60],
    'relatorios' => [20, 60],
];
