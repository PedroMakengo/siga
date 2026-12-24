<?php
/**
 * As linhas do editor de horário semanal, dentro do #form-horario (js/admin/horario.js).
 *
 * @var array<int, list<array{string, string}>> $horario
 * @var array<int, string>|null $notas dia => texto por baixo dos intervalos
 * @var string|null $fechado o que se diz num dia sem horas
 */
$intervalo = static fn (int|string $dia, int|string $n, string $inicio = '', string $fim = ''): string => '
  <li>
    <input class="input" type="time" name="horario[' . $dia . '][' . $n . '][inicio]" value="' . e($inicio) . '" aria-label="' . e(t('horario.abre')) . '">
    <span aria-hidden="true">–</span>
    <input class="input" type="time" name="horario[' . $dia . '][' . $n . '][fim]" value="' . e($fim) . '" aria-label="' . e(t('horario.fecha')) . '">
    <button type="button" class="btn" data-variant="ghost" data-size="icon" data-remover title="' . e(t('horario.remover')) . '" aria-label="' . e(t('horario.remover')) . '">' . icone('x') . '</button>
  </li>';
?>
<?php foreach ($horario as $dia => $intervalos): ?>
    <div class="horario-dia" role="group" aria-label="<?= e(t("dia.{$dia}")) ?>" data-campo="horario.<?= $dia ?>" data-dia="<?= $dia ?>">
      <p class="horario-nome"><?= e(t("dia.{$dia}")) ?><small data-total></small></p>
      <div>
        <ul data-intervalos><?php foreach ($intervalos as $n => [$inicio, $fim]) {
            echo $intervalo($dia, $n, $inicio, $fim);
        } ?></ul>
        <p class="horario-fechado" data-fechado<?= $intervalos === [] ? '' : ' hidden' ?>><?= e($fechado ?? t('horario.fechado')) ?></p>
        <div class="horario-barra" data-barra aria-hidden="true"></div>
<?php if (isset($notas[$dia])): ?>
        <p class="horario-nota"><?= e($notas[$dia]) ?></p>
<?php endif ?>
        <div role="alert" data-erro class="equipa-erro"></div>
      </div>
      <div class="horario-accoes">
        <button type="button" class="btn" data-variant="outline" data-size="icon" data-adicionar title="<?= e(t('horario.adicionar')) ?>" aria-label="<?= e(t('horario.adicionar') . ': ' . t("dia.{$dia}")) ?>"><?= icone('plus') ?></button>
      </div>
    </div>
<?php endforeach ?>
    <template id="modelo-intervalo"><?= $intervalo('DIA', 'N') ?></template>
