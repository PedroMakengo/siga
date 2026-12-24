<?php
/**
 * Anterior e Seguinte. Em ecrãs pequenos ficam presos em baixo, no lugar da barra de atalhos.
 *
 * @var string|null $anterior endereço do passo anterior
 * @var string|null $anteriorForm em vez do endereço, o formulário que o faz
 * @var string|null $seguinte endereço do passo seguinte
 * @var string|null $seguinteForm em vez do endereço, o formulário que o envia
 * @var string|null $texto do botão principal
 * @var bool|null $reservar guarda a hora escolhida e segue
 */
$voltar = icone('chevron-left') . e(t('marcar.anterior'));
$seguir = e($texto ?? t('marcar.seguinte')) . icone(isset($texto) ? 'check' : 'chevron-right');
?>
<div class="passo-botoes">
<?php if (isset($anteriorForm)): ?>
  <button class="btn" data-variant="outline" type="submit" form="<?= e($anteriorForm) ?>"><?= $voltar ?></button>
<?php elseif (isset($anterior)): ?>
  <a class="btn" data-variant="outline" href="<?= e($anterior) ?>" data-passo><?= $voltar ?></a>
<?php endif ?>
<?php if (isset($seguinteForm)): ?>
  <button class="btn" type="submit" form="<?= e($seguinteForm) ?>"><?= $seguir ?></button>
<?php elseif (isset($seguinte)): ?>
  <a class="btn" href="<?= e($seguinte) ?>" data-passo><?= $seguir ?></a>
<?php elseif ($reservar ?? false): ?>
  <button class="btn" type="button" data-reservar><?= $seguir ?></button>
<?php endif ?>
</div>
