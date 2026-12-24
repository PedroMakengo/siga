<?php /** @var list<array<string, mixed>> $categorias */ ?>
<div class="agenda-topo">
  <?= componente('separadores', ['etiqueta' => t('admin.servicos'), 'activo' => 'admin/categorias', 'itens' => ['admin/servicos' => t('admin.servicos'), 'admin/categorias' => t('categoria.titulo')]]) ?>
  <div class="ml-auto"><?= componente('abrir-formulario', ['dialogo' => 'form-categoria', 'api' => 'admin/categorias', 'titulo' => t('categoria.nova'), 'texto' => t('categoria.nova')]) ?></div>
</div>
<section class="quadro mt-4" aria-label="<?= e(t('categoria.titulo')) ?>">
<?php if ($categorias === []): ?>
  <p class="fila-vazia"><?= e(t('categoria.nenhuma')) ?></p>
<?php else: ?>
  <p class="equipa-nota mt-0"><?= e(t('categoria.ordem_ajuda')) ?></p>
  <ul class="entidades">
<?php foreach ($categorias as $categoria): ?>
    <li>
      <span class="relatorio-icone servico-letra" title="<?= e(t('campo.ordem')) ?>"><?= e($categoria['ordem']) ?></span>
      <p class="fila-quem"><strong><?= e($categoria['nome']) ?></strong><small><?= e(t("tipo.{$categoria['tipo']}") . ' · ' . t('posto.n_servicos', ['n' => $categoria['servicos']])) ?></small></p>
      <?= componente('abrir-formulario', ['dialogo' => 'form-categoria', 'api' => "admin/categorias/{$categoria['id']}", 'titulo' => t('admin.editar_nome', ['nome' => $categoria['nome']]), 'texto' => t('admin.editar'), 'valores' => ['nome' => $categoria['nome'], 'tipo' => $categoria['tipo'], 'ordem' => $categoria['ordem']]]) ?>
<?php if ((int) $categoria['servicos'] === 0): ?>
      <?= componente('accao', ['api' => "admin/categorias/{$categoria['id']}", 'metodo' => 'DELETE', 'texto' => t('admin.apagar'), 'sobre' => $categoria['nome'], 'confirmar' => 'confirmar-apagar']) ?>
<?php endif ?>
    </li>
<?php endforeach ?>
  </ul>
<?php endif ?>
</section>
<?= componente('dialogo-formulario', ['id' => 'form-categoria', 'campos' => componente('campo', ['nome' => 'nome', 'etiqueta' => t('campo.nome'), 'atributos' => ['required' => true]]) . componente('campo', ['nome' => 'tipo', 'etiqueta' => t('campo.tipo'), 'valor' => 'publico', 'ajuda' => t('categoria.tipo_ajuda'), 'opcoes' => array_combine(tipos(), array_map(static fn (string $n): string => t("tipo.{$n}"), tipos()))]) . componente('campo', ['nome' => 'ordem', 'etiqueta' => t('campo.ordem'), 'tipo' => 'number', 'valor' => 0, 'ajuda' => t('categoria.ordem_ajuda'), 'atributos' => ['min' => 0, 'max' => 999]])]) ?>
<?= componente('confirmar', ['id' => 'confirmar-apagar', 'titulo' => t('categoria.apagar_titulo'), 'texto' => t('admin.apagar_texto'), 'confirmar' => t('admin.apagar'), 'voltar' => t('admin.cancelar')]) ?>
