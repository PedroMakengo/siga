<?php
/**
 * Dia e mês numa caixa pequena, à esquerda de uma linha.
 *
 * @var DateTimeImmutable $data
 */
?>
<time class="dia-caixa" datetime="<?= $data->format('Y-m-d') ?>"><strong><?= $data->format('j') ?></strong><?= e(mb_substr(t("mes.{$data->format('n')}"), 0, 3)) ?></time>
