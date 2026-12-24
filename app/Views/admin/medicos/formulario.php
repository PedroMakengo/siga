<?php
/**
 * @var array<string, mixed>|null $m null = médico novo
 * @var array<int, string> $servicos consultas que se marcam com médico
 * @var array<int, string> $contas que ainda não são de outro médico
 */
$editar = $m === null || $m['pode_gerir'];
$campo = static fn (string $nome, string $etiqueta, array $mais = []): string => componente('campo', $mais + ['nome' => $nome, 'etiqueta' => t($etiqueta), 'valor' => $m[$nome] ?? null]);
if (($m['funcionario_id'] ?? null) !== null) {
    $contas += [(int) $m['funcionario_id'] => $m['conta']];
}
$foto = $m['fotografia'] ?? null;
?>
<a class="gestao-voltar" href="<?= e(url('admin/medicos')) ?>"><?= icone('chevron-left') ?><?= e(t('admin.medicos')) ?></a>
<?php if ($servicos === []): ?>
<section class="quadro">
  <p class="fila-vazia"><?= e(t('medico.sem_servicos')) ?></p>
  <p class="text-center"><?= componente('button', ['texto' => t('admin.servicos'), 'href' => url('admin/servicos')]) ?></p>
</section>
<?php else: ?>
<div class="utente">
  <div>
<?php if ($m !== null): ?>
    <?= componente('medico-cabeca', ['m' => $m, 'separador' => 'dados']) ?>
<?php endif ?>
    <form id="form-medico" class="quadro equipa-form" novalidate data-api="admin/medicos<?= $m === null ? '' : '/' . (int) $m['id'] ?>"<?= $m === null ? '' : ' data-metodo="PUT" data-recarregar' ?>>
      <fieldset<?= $editar ? '' : ' disabled' ?>>
        <section class="equipa-seccao">
          <h2><?= e(t('medico.dados')) ?></h2>
          <div class="medico-foto" data-campo="fotografia" data-invalida="<?= e(t('medico.fotografia_invalida')) ?>">
            <span class="conta-iniciais retrato" data-ver><?php if ($foto !== null): ?><img src="<?= e(url("medicos/{$foto}.jpg")) ?>" alt="" width="72" height="72"><?php else: ?><?= icone('user') ?><?php endif ?></span>
            <template data-vazio><?= icone('user') ?></template>
            <div>
              <input type="hidden" name="fotografia">
              <label class="btn" data-variant="outline" data-size="sm"><input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" data-escolher><span><?= e(t('medico.fotografia_escolher')) ?></span></label>
              <button type="button" class="btn" data-variant="ghost" data-size="sm" data-retirar<?= $foto === null ? ' hidden' : '' ?>><?= e(t('medico.fotografia_retirar')) ?></button>
              <p class="equipa-nota"><?= e(t('medico.fotografia_ajuda')) ?></p>
              <div role="alert" data-erro class="equipa-erro"></div>
            </div>
          </div>
          <div class="equipa-campos">
            <?= $campo('nome', 'medico.nome', ['ajuda' => t('medico.nome_ajuda'), 'atributos' => ['required' => true, 'maxlength' => 150, 'autocomplete' => 'off']]) ?>
            <?= $campo('especialidade', 'medico.especialidade', ['atributos' => ['maxlength' => 100, 'autocomplete' => 'off']]) ?>
            <?= $campo('numero_ordem', 'medico.numero_ordem', ['atributos' => ['maxlength' => 30, 'autocomplete' => 'off']]) ?>
            <?= $campo('funcionario_id', 'medico.conta', ['ajuda' => t('medico.conta_ajuda'), 'opcoes' => ['' => t('medico.sem_conta')] + $contas]) ?>
          </div>
        </section>
        <div class="equipa-seccao" data-campo="servicos" role="group" aria-labelledby="titulo-consultas">
          <h2 id="titulo-consultas"><?= e(t('medico.consultas')) ?></h2>
          <div class="equipa-perfis">
<?php foreach ($servicos as $id => $nome): ?>
            <label><input type="checkbox" class="input" name="servicos[]" value="<?= $id ?>"<?= in_array($id, $m['servicos'] ?? [], true) ? ' checked' : '' ?>><span><?= e($nome) ?></span></label>
<?php endforeach ?>
          </div>
          <div role="alert" data-erro class="equipa-erro"></div>
        </div>
<?php if ($editar): ?>
        <div class="equipa-enviar"><?= componente('enviar', ['texto' => t($m === null ? 'medico.criar' : 'admin.guardar')]) ?></div>
<?php endif ?>
      </fieldset>
    </form>
  </div>
  <section class="quadro" aria-labelledby="titulo-onde">
    <h2 id="titulo-onde"><?= e(t('medico.onde')) ?></h2>
<?php if ($m === null): ?>
    <p class="quadro-nota"><?= e(t('medico.onde_depois')) ?></p>
<?php elseif ($m['horas'] === []): ?>
    <p class="quadro-nota"><?= e(t('medico.onde_nenhuma')) ?></p>
    <p class="mt-3"><?= componente('button', ['texto' => t('medico.definir_horario'), 'tamanho' => 'sm', 'href' => url("admin/medicos/{$m['id']}/horario")]) ?></p>
<?php else: ?>
    <ul class="servico-postos">
<?php foreach ($m['lugares'] as $l): ?>
      <li><?php if ($l['meu']): ?><a href="<?= e(url("admin/medicos/{$m['id']}/horario?posto_id={$l['id']}")) ?>"><span><?= e($l['nome']) ?><small><?= e(t('medico.horas_semana', ['n' => rtrim(rtrim(number_format($l['horas'], 1, ',', ''), '0'), ',')])) ?></small></span><?= icone('chevron-right') ?></a><?php else: ?><span class="medico-outra"><?= e($l['nome']) ?></span><?php endif ?></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </section>
</div>
<script type="module" src="<?= e(asset('js/admin/medico.js')) ?>"></script>
<?php endif ?>
