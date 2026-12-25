<?php
/**
 * @var int $ano
 * @var list<array<string, mixed>> $feriados
 * @var bool $global
 */
$provincias = array_diff(require dirname(__DIR__, 3) . '/config/provincias.php', ['Exterior']);
$hoje = new DateTimeImmutable('today');
$proximo = array_values(array_filter(array_column($feriados, 'data'), static fn (string $d): bool => $d >= $hoje->format('Y-m-d')))[0] ?? null;
$falta = static fn (int $dias): string => $dias === 0 ? t('feriado.hoje') : ($dias === 1 ? t('feriado.amanha') : t('feriado.daqui', ['n' => $dias]));
$seta = static fn (int $para, string $icone): string => '<a class="btn" data-variant="outline" data-size="icon" href="' . e(url('admin/feriados') . "?ano={$para}") . '" aria-label="' . e(t('feriado.titulo', ['ano' => $para])) . '">' . icone($icone) . '</a>';
?>
<div class="agenda-topo">
  <?= componente('separadores', ['etiqueta' => t('admin.bloqueios'), 'activo' => 'admin/feriados', 'itens' => ['admin/bloqueios' => t('bloqueio.titulo'), 'admin/feriados' => t('feriado.separador')]]) ?>
<?php if ($global): ?>
  <div class="ml-auto"><?= componente('abrir-formulario', ['dialogo' => 'form-feriado', 'api' => 'admin/feriados', 'titulo' => t('feriado.novo'), 'texto' => t('feriado.novo')]) ?></div>
<?php endif ?>
</div>
<div class="agenda-navega">
  <div class="agenda-setas"><?= $seta($ano - 1, 'chevron-left') . $seta($ano + 1, 'chevron-right') ?></div>
  <h2 id="titulo-feriados"><?= e(t('feriado.titulo', ['ano' => $ano])) ?></h2>
</div>
<section class="quadro mt-4" aria-labelledby="titulo-feriados">
  <p class="equipa-nota mt-0"><?= e(t($global ? 'feriado.ajuda' : 'feriado.ajuda_gestor')) ?></p>
<?php if ($feriados === []): ?>
  <p class="fila-vazia"><?= e(t('feriado.nenhum', ['ano' => $ano])) ?></p>
<?php else: ?>
  <ul class="fechos feriados">
<?php foreach ($feriados as $f): $data = new DateTimeImmutable($f['data']); ?>
    <li<?= $data < $hoje ? ' data-passado' : '' ?>>
      <?= componente('dia-caixa', ['data' => $data]) ?>
      <p class="fila-quem"><strong><?= e($f['nome']) ?></strong><small><?= e(t("dia.{$data->format('N')}") . ' · ' . ($f['provincia'] ?? t('feriado.nacional'))) ?></small></p>
<?php if ($f['data'] === $proximo): ?>
      <span class="badge" data-variant="outline"><?= e($falta((int) $hoje->diff($data)->days)) ?></span>
<?php endif ?>
<?php if ($global): ?>
      <button type="button" class="btn" data-variant="ghost" data-size="icon" popovertarget="menu-feriado-<?= (int) $f['id'] ?>" aria-label="<?= e(t('agenda.mais', ['codigo' => $f['nome']])) ?>"><?= icone('ellipsis-vertical') ?></button>
      <div id="menu-feriado-<?= (int) $f['id'] ?>" class="agenda-menu" popover>
        <button type="button"<?= atributos(['data-abrir' => 'form-feriado', 'data-api' => "admin/feriados/{$f['id']}", 'data-metodo' => 'PUT', 'data-titulo' => t('admin.editar_nome', ['nome' => $f['nome']]), 'data-valores' => json_encode(['data' => $f['data'], 'nome' => $f['nome'], 'provincia' => $f['provincia']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]) ?>><?= icone('pencil') ?><?= e(t('admin.editar')) ?></button>
        <form data-api="admin/feriados/<?= (int) $f['id'] ?>" data-metodo="DELETE" data-confirmar="confirmar-apagar" data-recarregar><button type="submit" data-perigo><?= icone('trash-2') ?><?= e(t('admin.apagar')) ?></button></form>
      </div>
<?php endif ?>
    </li>
<?php endforeach ?>
  </ul>
<?php endif ?>
</section>
<?php if ($global): ?>
<?= componente('dialogo-formulario', ['id' => 'form-feriado', 'campos' => componente('campo', ['nome' => 'data', 'etiqueta' => t('campo.data'), 'tipo' => 'date', 'atributos' => ['required' => true]])
    . componente('campo', ['nome' => 'nome', 'etiqueta' => t('campo.nome'), 'atributos' => ['required' => true, 'maxlength' => 100]])
    . componente('campo', ['nome' => 'provincia', 'etiqueta' => t('feriado.onde'), 'opcoes' => ['' => t('feriado.nacional')] + array_combine($provincias, $provincias)])]) ?>
<?= componente('confirmar', ['id' => 'confirmar-apagar', 'titulo' => t('feriado.apagar_titulo'), 'texto' => t('feriado.apagar_texto'), 'confirmar' => t('admin.apagar'), 'voltar' => t('admin.cancelar')]) ?>
<script type="module" src="<?= e(asset('js/core/menu.js')) ?>"></script>
<?php endif ?>
