<?php
/**
 * Quem é o médico e as duas páginas dele: dados e horário.
 *
 * @var array<string, mixed> $m do ProfissionalService::obter
 * @var string $separador dados | horario
 */
$activo = (int) $m['activo'] === 1;
$api = 'admin/medicos/' . (int) $m['id'];
?>
<section class="quadro">
  <div class="utente-topo">
    <?= componente('retrato', ['nome' => $m['nome'], 'fotografia' => $m['fotografia']]) ?>
    <div><h2><?= e($m['nome']) ?></h2><p class="equipa-perfil"><?= componente('activo', ['activo' => $activo]) ?><?= e($m['especialidade'] ?? '') ?></p></div>
<?php if ($m['pode_gerir'] && $activo): ?>
    <button type="button" class="btn" data-variant="outline" data-size="icon" popovertarget="menu-medico" aria-label="<?= e(t('agenda.mais', ['codigo' => $m['nome']])) ?>"><?= icone('ellipsis-vertical') ?></button>
    <div id="menu-medico" class="agenda-menu" popover>
      <form data-api="<?= $api ?>/desactivar" data-confirmar="desactivar" data-recarregar><button type="submit" data-perigo><?= icone('ban') ?><?= e(t('medico.desactivar')) ?></button></form>
    </div>
<?php endif ?>
  </div>
  <div class="mt-4"><?= componente('separadores', ['etiqueta' => $m['nome'], 'activo' => "admin/medicos/{$m['id']}" . ($separador === 'dados' ? '' : "/{$separador}"),
      'itens' => ["admin/medicos/{$m['id']}" => t('medico.separador_dados'), "admin/medicos/{$m['id']}/horario" => t('medico.separador_horario')]]) ?></div>
<?php if (!$m['pode_gerir']): ?>
  <p class="balcao-nota"><?= e(t('medico.sem_poder')) ?></p>
<?php endif ?>
</section>
<?php if (!$activo): ?>
<section class="inicio-avisos utente-aviso" aria-label="<?= e(t('admin.estado')) ?>">
  <div>
    <p><strong><?= e(t('medico.esta_inactivo')) ?></strong> <?= e(t('medico.inactivo_texto')) ?></p>
<?php if ($m['pode_gerir']): ?>
    <form data-api="<?= $api ?>/activar" data-recarregar><?= componente('button', ['texto' => t('admin.activar'), 'tamanho' => 'sm', 'variante' => 'outline', 'atributos' => ['type' => 'submit']]) ?></form>
<?php endif ?>
  </div>
</section>
<?php elseif ($m['pode_gerir']): ?>
<?= componente('confirmar', ['id' => 'desactivar', 'titulo' => t('medico.desactivar_titulo', ['nome' => $m['nome']]), 'texto' => t('medico.desactivar_texto'), 'confirmar' => t('admin.desactivar'), 'voltar' => t('admin.cancelar')]) ?>
<?php endif ?>
