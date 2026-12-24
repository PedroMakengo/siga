<?php
/**
 * Para quem é a marcação: o próprio ou uma pessoa a cargo (RF-82).
 *
 * @var string $eu nome de quem tem a conta
 * @var list<array<string, mixed>> $dependentes
 * @var int|null $para o escolhido
 * @var int $marcacao a reserva, para voltar a ela depois de juntar alguém
 */
?>
<div data-campo="dependente_id">
  <fieldset class="medicos para-quem">
    <legend><?= e(t('dependentes.para_quem')) ?></legend>
    <div>
      <label><input type="radio" name="dependente_id" value=""<?= in_array($para, array_column($dependentes, 'id'), false) ? '' : ' checked' ?>><?= componente('iniciais', ['nome' => $eu]) ?><span><strong><?= e(t('dependentes.para_mim')) ?></strong><small><?= e($eu) ?></small></span></label>
<?php foreach ($dependentes as $d): ?>
      <label><input type="radio" name="dependente_id" value="<?= (int) $d['id'] ?>"<?= (int) $d['id'] === $para ? ' checked' : '' ?>><?= componente('iniciais', ['nome' => $d['nome_completo']]) ?><span><strong><?= e($d['nome_completo']) ?></strong><small><?= e(t("parentesco.{$d['parentesco']}") . ', ' . t((int) $d['idade'] === 1 ? 'dependentes.um_ano' : 'dependentes.anos', ['n' => $d['idade']])) ?></small></span></label>
<?php endforeach ?>
      <button type="button" class="para-outra" data-abrir="form-dependente" data-api="perfil/dependentes" data-titulo="<?= e(t('dependentes.juntar')) ?>" data-valores="<?= e(json_encode(['marcacao' => $marcacao])) ?>"><?= icone('user-plus') ?><?= e(t('dependentes.juntar')) ?></button>
    </div>
  </fieldset>
  <div role="alert" data-erro class="mt-2 text-sm text-destructive empty:hidden"></div>
</div>
