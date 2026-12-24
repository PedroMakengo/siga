<?php /** @var list<array<string, mixed>> $entidades */ ?>
<div class="agenda-topo">
  <?= componente('separadores', ['etiqueta' => t('admin.postos'), 'activo' => 'admin/entidades', 'itens' => ['admin/postos' => t('admin.postos'), 'admin/entidades' => t('entidade.titulo')]]) ?>
  <div class="ml-auto"><?= componente('abrir-formulario', ['dialogo' => 'form-entidade', 'api' => 'admin/entidades', 'titulo' => t('entidade.nova'), 'texto' => t('entidade.nova')]) ?></div>
</div>
<section class="quadro mt-4" aria-label="<?= e(t('entidade.titulo')) ?>">
<?php if ($entidades === []): ?>
  <p class="fila-vazia"><?= e(t('entidade.nenhuma')) ?></p>
<?php else: ?>
  <ul class="entidades">
<?php foreach ($entidades as $entidade): $activo = (int) $entidade['activo'] === 1; ?>
    <li>
      <p class="fila-quem"><strong><?= e($entidade['nome']) ?></strong><?php if (!$activo): ?><?= componente('activo', ['activo' => false]) ?><?php endif ?><small><?= e(implode(' · ', array_filter([(string) $entidade['sigla'], t('entidade.n_postos', ['n' => $entidade['postos']])]))) ?></small></p>
      <?= componente('abrir-formulario', ['dialogo' => 'form-entidade', 'api' => "admin/entidades/{$entidade['id']}", 'titulo' => t('admin.editar_nome', ['nome' => $entidade['nome']]), 'texto' => t('admin.editar'), 'valores' => ['nome' => $entidade['nome'], 'sigla' => $entidade['sigla']]]) ?>
      <?= componente('accao', ['api' => "admin/entidades/{$entidade['id']}/" . ($activo ? 'desactivar' : 'activar'), 'texto' => t($activo ? 'admin.desactivar' : 'admin.activar'), 'sobre' => $entidade['nome']]) ?>
    </li>
<?php endforeach ?>
  </ul>
<?php endif ?>
</section>
<?= componente('dialogo-formulario', ['id' => 'form-entidade', 'campos' => componente('campo', ['nome' => 'nome', 'etiqueta' => t('campo.nome'), 'atributos' => ['required' => true]]) . componente('campo', ['nome' => 'sigla', 'etiqueta' => t('campo.sigla_opcional')])]) ?>
