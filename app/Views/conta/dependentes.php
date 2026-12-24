<?php
/**
 * Pessoas a cargo (RF-82): filhos e outras pessoas por quem se pode marcar.
 *
 * @var list<array<string, mixed>> $dependentes
 * @var array<int, string> $tipos de documento
 */
$juntar = ['data-abrir' => 'form-dependente', 'data-api' => 'perfil/dependentes', 'data-titulo' => t('dependentes.juntar')];
?>
<div class="pessoas-topo">
  <div>
    <h1 class="conta-titulo"><?= e(t('dependentes.titulo')) ?></h1>
    <p><?= e(t('dependentes.texto')) ?></p>
  </div>
<?php if ($dependentes !== []): ?>
  <?= componente('button', ['texto' => t('dependentes.juntar'), 'icone' => 'user-plus', 'atributos' => $juntar]) ?>
<?php endif ?>
</div>
<?php if ($dependentes === []): ?>
<section class="quadro pessoas-vazio">
  <span><?= icone('users') ?></span>
  <h2><?= e(t('dependentes.vazio')) ?></h2>
  <p><?= e(t('dependentes.vazio_texto')) ?></p>
  <?= componente('button', ['texto' => t('dependentes.juntar'), 'icone' => 'user-plus', 'atributos' => $juntar]) ?>
</section>
<?php else: ?>
<ul class="pessoas">
<?php foreach ($dependentes as $d): $valores = array_intersect_key($d, array_flip(['nome_completo', 'data_nascimento', 'parentesco', 'numero_documento'])) + ['tipo_documento_id' => $d['tipo_documento_id'] ?? array_key_first($tipos)]; ?>
  <li class="quadro">
    <?= componente('iniciais', ['nome' => $d['nome_completo']]) ?>
    <div>
      <h2><?= e($d['nome_completo']) ?></h2>
      <p><?= e(t("parentesco.{$d['parentesco']}") . ', ' . t((int) $d['idade'] === 1 ? 'dependentes.um_ano' : 'dependentes.anos', ['n' => $d['idade']])) ?></p>
      <p><?= $d['numero_documento'] === null ? e(t('dependentes.sem_documento')) : e("{$d['tipo_documento']}: {$d['numero_documento']}") ?></p>
    </div>
    <div class="pessoas-accoes">
      <button type="button" class="btn" data-variant="ghost" data-size="icon" data-abrir="form-dependente-mudar" data-api="perfil/dependentes/<?= (int) $d['id'] ?>" data-metodo="PUT" data-titulo="<?= e(t('dependentes.mudar')) ?>" data-valores="<?= e(json_encode($valores, JSON_THROW_ON_ERROR)) ?>" aria-label="<?= e(t('dependentes.mudar_quem', ['nome' => $d['nome_completo']])) ?>"><?= icone('pencil') ?></button>
      <button type="button" class="btn" data-variant="ghost" data-size="icon" data-abrir="form-dependente-tirar" data-api="perfil/dependentes/<?= (int) $d['id'] ?>" data-metodo="DELETE" data-titulo="<?= e(t('dependentes.tirar_quem', ['nome' => $d['nome_completo']])) ?>" aria-label="<?= e(t('dependentes.tirar_quem', ['nome' => $d['nome_completo']])) ?>"><?= icone('trash-2') ?></button>
    </div>
  </li>
<?php endforeach ?>
</ul>
<?= componente('dialogo-formulario', ['id' => 'form-dependente-mudar', 'campos' => componente('dependente-campos', ['prefixo' => 'mudar', 'tipos' => $tipos])]) ?>
<?= componente('dialogo-formulario', ['id' => 'form-dependente-tirar', 'botao' => t('dependentes.tirar'), 'perigo' => true, 'campos' => '<p>' . e(t('dependentes.tirar_texto')) . '</p>']) ?>
<?php endif ?>
<?= componente('dialogo-formulario', ['id' => 'form-dependente', 'botao' => t('dependentes.juntar'), 'campos' => componente('dependente-campos', ['prefixo' => 'nova', 'tipos' => $tipos, 'consente' => true])]) ?>
