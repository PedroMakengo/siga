<?php

declare(strict_types=1);

/**
 * Tipos de estabelecimento (SDD 16). O SIGA é um só; o que muda de um estabelecimento para outro são os serviços.
 * tipo => ícone, e se trata dados de saúde (consentimento, pessoas a cargo e observações reservadas).
 * O nome está em lang/pt.php (`tipo.*`). Um tipo pode ter palavras suas em lang/tipos/<tipo>.php.
 */
return [
    'publico' => ['icone' => 'landmark', 'saude' => false],
    'saude' => ['icone' => 'stethoscope', 'saude' => true],
    'beleza' => ['icone' => 'scissors', 'saude' => false],
    'restaurante' => ['icone' => 'utensils', 'saude' => false],
    'banca' => ['icone' => 'briefcase', 'saude' => false],
    'oficina' => ['icone' => 'car', 'saude' => false],
    'outro' => ['icone' => 'store', 'saude' => false],
];
