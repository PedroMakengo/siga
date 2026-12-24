<?php
/**
 * RF-73: quando o médico atende em cada clínica.
 *
 * @var array<string, mixed> $m
 * @var bool $criado acabou de ser criado
 * @var array<int, string> $postos
 * @var int $posto
 * @var array<int, list<array{string, string}>> $horario do médico nesta clínica
 * @var array<int, list<array{string, string}>> $aberto da clínica
 */
use App\Shared\Horario;

$notas = array_map(static fn (array $i): string => $i === [] ? t('medico.clinica_fechada') : t('medico.clinica_aberta', ['horas' => Horario::texto($i)]), $aberto);
?>
<a class="gestao-voltar" href="<?= e(url('admin/medicos')) ?>"><?= icone('chevron-left') ?><?= e(t('admin.medicos')) ?></a>
<div class="utente">
  <div>
<?php if ($criado): ?>
    <?= componente('alert', ['titulo' => t('medico.criado'), 'texto' => t('medico.criado_texto'), 'tipo' => 'sucesso']) ?>
<?php endif ?>
    <?= componente('medico-cabeca', ['m' => $m, 'separador' => 'horario']) ?>
<?php if ($postos === []): ?>
    <section class="quadro"><p class="fila-vazia"><?= e(t('medico.sem_clinicas')) ?></p></section>
<?php else: ?>
    <form id="form-horario" class="quadro posto-form" data-api="admin/medicos/<?= (int) $m['id'] ?>/horario/<?= $posto ?>" data-metodo="PUT" data-recarregar data-horas="<?= e(t('horario.horas')) ?>" data-aberto="<?= e(json_encode($aberto, JSON_THROW_ON_ERROR)) ?>" novalidate>
      <div class="posto-topo">
        <h2><?= e(t('medico.horario_em', ['clinica' => $postos[$posto]])) ?> <small data-semana></small></h2>
        <button type="button" class="btn" data-variant="outline" data-usar><?= icone('copy') ?><?= e(t('medico.usar_da_clinica')) ?></button>
      </div>
      <?= componente('horario-semana', ['horario' => $horario, 'notas' => $notas, 'fechado' => t('medico.nao_atende')]) ?>
      <div class="equipa-enviar"><?= componente('enviar', ['texto' => t('admin.guardar')]) ?></div>
    </form>
<?php endif ?>
  </div>
  <section class="quadro" aria-labelledby="titulo-clinicas">
    <h2 id="titulo-clinicas"><?= e(t('medico.onde')) ?></h2>
    <ul class="servico-postos">
<?php foreach ($postos as $id => $nome): ?>
      <li><a href="<?= e(url("admin/medicos/{$m['id']}/horario?posto_id={$id}")) ?>"<?= $id === $posto ? ' aria-current="page"' : '' ?>><span><?= e($nome) ?><small><?= e(isset($m['horas'][$id]) ? t('medico.horas_semana', ['n' => rtrim(rtrim(number_format($m['horas'][$id], 1, ',', ''), '0'), ',')]) : t('medico.nao_atende')) ?></small></span><?= icone('chevron-right') ?></a></li>
<?php endforeach ?>
    </ul>
    <p class="quadro-nota mt-3"><?= e(t('medico.ausencias')) ?> <a class="underline underline-offset-4" href="<?= e(url('admin/bloqueios')) ?>"><?= e(t('admin.bloqueios')) ?></a></p>
  </section>
</div>
<script type="module" src="<?= e(asset('js/admin/horario.js')) ?>"></script>
<script type="module" src="<?= e(asset('js/core/menu.js')) ?>"></script>
