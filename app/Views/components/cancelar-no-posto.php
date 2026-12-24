<?php /** Diálogo de cancelamento feito por um funcionário. O botão que o abre diz qual é a marcação. */ ?>
<?= componente('dialogo-formulario', ['id' => 'form-cancelar', 'botao' => t('agenda.cancelar'), 'voltar' => t('agenda.voltar'), 'perigo' => true, 'campos' => '<p class="text-sm text-muted-foreground">' . e(t('agenda.cancelar_texto')) . '</p>'
    . componente('campo', ['nome' => 'pedido_por', 'etiqueta' => t('agenda.pedido_por'), 'opcoes' => ['' => t('filtro.escolha'), 'UTENTE' => t('agenda.pedido_UTENTE'), 'POSTO' => t('agenda.pedido_POSTO')], 'ajuda' => t('agenda.pedido_ajuda')])
    . componente('campo', ['nome' => 'motivo', 'etiqueta' => t('bloqueio.motivo'), 'ajuda' => t('agenda.motivo_ajuda'), 'atributos' => ['maxlength' => 255]])]) ?>
