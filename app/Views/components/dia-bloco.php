<?php /** O dia de uma marcação, como numa folha de calendário. @var string $data AAAA-MM-DD */
[$ano, $mes, $numero] = array_map(intval(...), explode('-', $data));
$semana = date('N', (int) strtotime($data));
?>
<time class="dia-bloco" datetime="<?= e($data) ?>"><span><?= e(t("dia.{$semana}")) ?></span><strong><?= $numero ?></strong><span><?= e(mb_substr(t("mes.{$mes}"), 0, 3) . ($ano === (int) date('Y') ? '' : " {$ano}")) ?></span></time>
