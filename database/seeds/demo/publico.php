<?php

declare(strict_types=1);

$servicos = [
    ['Identificação', 'BI-EMISSAO', 'A', 'Emissão de BI', 20, 1, ['Cédula ou certidão de nascimento']],
    ['Identificação', 'BI-RENOVACAO', 'B', 'Renovação de BI', 15, 1, ['BI anterior']],
    ['Identificação', 'BI-LEVANTAMENTO', 'C', 'Levantamento de BI', 10, 0, ['Talão do pedido']],
    ['Registo civil', 'REG-NASCIMENTO', 'D', 'Registo de nascimento', 30, 1, ['BI dos pais', 'Declaração da maternidade']],
    ['Registo civil', 'REG-CASAMENTO', 'E', 'Registo de casamento', 30, 1, ['BI dos noivos', 'Certidões de nascimento']],
    ['Registo civil', 'CERTIDAO', 'F', 'Pedido de certidão', 10, 1, ['BI do requerente']],
    ['Viagem', 'PASS-EMISSAO', 'G', 'Emissão de passaporte', 20, 1, ['BI válido', '2 fotografias']],
    ['Viagem', 'PASS-RENOVACAO', 'H', 'Renovação de passaporte', 15, 1, ['BI válido', 'Passaporte anterior']],
];
$todos = array_column($servicos, 1);

/** Uma repartição pública. Todos os balcões atendem tudo. */
return [
    'tipo' => 'publico',
    // dias (0 = domingo), das, às
    'horario' => [[1, 2, 3, 4, 5], '08:00', '15:30'],
    'entidade' => ['Entidade de Demonstração', 'DEMO'],
    'categorias' => ['Identificação' => 'id-card', 'Registo civil' => 'file-text', 'Viagem' => 'plane'],
    // categoria, código, letra da senha, nome, duração (min), limite semanal, documentos
    'servicos' => $servicos,
    'postos' => [
        ['LDA01', 'Posto de Luanda — Kilamba', 'Luanda', 'Kilamba'],
        ['BGL01', 'Posto de Benguela', 'Benguela', 'Benguela'],
        ['HBO01', 'Posto do Huambo', 'Huambo', 'Huambo'],
    ],
    'balcoes' => ['1' => $todos, '2' => $todos, '3' => $todos, '4' => $todos],
];
