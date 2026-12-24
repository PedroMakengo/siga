<?php
/**
 * Botão que abre um `dialogo-formulario`.
 *
 * @var string $dialogo id do diálogo
 * @var string $api
 * @var string $titulo título do diálogo
 * @var string $texto texto do botão
 * @var array<string, mixed>|null $valores se existirem, é uma edição (PUT)
 */
$editar = isset($valores);
echo componente('button', ['texto' => $texto, 'icone' => $editar ? null : 'plus', 'variante' => $editar ? 'outline' : null, 'tamanho' => $editar ? 'sm' : null, 'atributos' => [
    'data-abrir' => $dialogo,
    'data-api' => $api,
    'data-metodo' => $editar ? 'PUT' : 'POST',
    'data-titulo' => $titulo,
    'data-valores' => $editar ? json_encode($valores, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : null,
    'aria-label' => $editar ? $titulo : null,
]]);
