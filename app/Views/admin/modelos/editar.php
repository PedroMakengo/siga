<?php
/**
 * Editor de uma mensagem, com a pré-visualização ao lado (js/admin/modelo.js).
 *
 * @var array<string, mixed> $m
 * @var array<string, int> $canais canal => id, os da mesma mensagem
 * @var array{assunto: string, corpo: string, contagem: string, aviso: string} $exemplo
 */
use App\Modules\Notificacoes\Services\ModeloService;

$email = $m['canal'] === 'EMAIL';
$separadores = [];
foreach ($canais as $canal => $id) {
    $separadores["admin/modelos/{$id}"] = t("modelo.canal_{$canal}");
}
?>
<a class="gestao-voltar" href="<?= e(url('admin/modelos')) ?>"><?= icone('chevron-left') ?><?= e(t('admin.modelos')) ?></a>
<div class="modelo">
  <section class="quadro" aria-labelledby="nome-modelo">
    <div class="utente-topo">
      <span class="relatorio-icone"><?= icone($email ? 'mail' : 'smartphone') ?></span>
      <div><h2 id="nome-modelo" tabindex="-1"><?= e(t("modelo.{$m['chave']}")) ?></h2><p class="equipa-perfil"><?= e(t("modelo.{$m['chave']}_quando")) ?></p></div>
      <button type="button" class="btn" data-variant="outline" data-size="icon" popovertarget="menu-modelo" data-alterado<?= $m['alterado'] ? '' : ' hidden' ?> aria-label="<?= e(t('agenda.mais', ['codigo' => t("modelo.{$m['chave']}")])) ?>"><?= icone('ellipsis-vertical') ?></button>
      <div id="menu-modelo" class="agenda-menu" popover>
        <form data-api="admin/modelos/<?= $m['id'] ?>/repor" data-confirmar="repor-modelo" data-recarregar><button type="submit"><?= icone('history') ?><?= e(t('modelo.repor')) ?></button></form>
      </div>
    </div>
<?php if (count($separadores) > 1): ?>
    <div class="modelo-canais"><?= componente('separadores', ['etiqueta' => t('modelo.canal'), 'activo' => "admin/modelos/{$m['id']}", 'itens' => $separadores]) ?></div>
<?php endif ?>
    <form id="form-modelo" data-api="admin/modelos/<?= $m['id'] ?>" data-metodo="PUT" data-aviso="<?= e(t('admin.guardado')) ?>" novalidate>
<?php if ($email): ?>
      <?= componente('campo', ['nome' => 'assunto', 'etiqueta' => t('modelo.assunto'), 'valor' => $m['assunto'], 'atributos' => ['required' => true, 'maxlength' => 150, 'autocomplete' => 'off']]) ?>
<?php endif ?>
      <?= componente('campo', ['nome' => 'corpo', 'etiqueta' => t('modelo.corpo'), 'valor' => $m['corpo'], 'linhas' => $email ? 13 : 5, 'atributos' => ['required' => true, 'maxlength' => ModeloService::MAXIMO[$m['canal']]]]) ?>
      <fieldset class="modelo-variaveis">
        <legend><?= e(t('modelo.variaveis')) ?></legend>
        <div>
<?php foreach ($m['variaveis'] as $v): $nome = t("modelo.var_{$v}"); $curto = explode(',', $nome)[0]; ?>
          <button type="button" data-variavel="<?= e($v) ?>"<?= $curto !== $nome ? ' title="' . e($nome) . '"' : '' ?>><?= icone('plus') ?><?= e($curto) ?><?php if (in_array($v, $m['obrigatorias'], true)): ?> <small><?= e(t('modelo.obrigatoria')) ?></small><?php endif ?></button>
<?php endforeach ?>
        </div>
        <p><?= e(t('modelo.variaveis_ajuda')) ?></p>
      </fieldset>
<?php if ($m['essencial']): ?>
      <p class="modelo-enviar"><?= icone('lock') ?><?= e(t('modelo.essencial')) ?></p>
<?php else: ?>
      <label class="modelo-enviar"><input type="checkbox" role="switch" class="input" name="activo"<?= $m['activo'] === 1 ? ' checked' : '' ?>><?= e(t('modelo.activo')) ?></label>
<?php endif ?>
      <div class="perfis-guardar" data-guardar hidden>
        <p role="status"><?= e(t('modelo.por_guardar')) ?></p>
        <button type="reset" class="btn" data-variant="outline"><?= e(t('perfis.anular')) ?></button>
        <button type="submit" class="btn"><?= e(t('admin.guardar')) ?></button>
      </div>
    </form>
  </section>
  <section class="quadro modelo-ver" aria-labelledby="titulo-previsualizacao">
    <div class="quadro-topo"><h2 id="titulo-previsualizacao"><?= e(t('modelo.previsualizar')) ?></h2><small><?= e(t('modelo.previsualizar_ajuda')) ?></small></div>
    <div class="modelo-amostra" data-canal="<?= $m['canal'] ?>">
      <p class="modelo-remetente"><span aria-hidden="true">S</span><strong>SIGA</strong></p>
<?php if ($email): ?>
      <p class="modelo-assunto" data-exemplo="assunto"><?= e($exemplo['assunto']) ?></p>
<?php endif ?>
      <p class="modelo-texto" data-exemplo="corpo"><?= e($exemplo['corpo']) ?></p>
    </div>
<?php if (!$email): ?>
    <div class="modelo-conta" role="status">
      <p data-exemplo="contagem"><?= e($exemplo['contagem']) ?></p>
      <p data-exemplo="aviso"><?= e($exemplo['aviso']) ?></p>
    </div>
<?php endif ?>
    <div class="modelo-teste">
      <?= componente('button', ['texto' => t("modelo.testar_{$m['canal']}"), 'variante' => 'outline', 'icone' => $email ? 'mail' : 'smartphone', 'atributos' => ['id' => 'testar', 'aria-describedby' => 'testar-ajuda']]) ?>
      <p id="testar-ajuda"><?= e(t('modelo.testar_ajuda')) ?></p>
    </div>
  </section>
</div>
<?= componente('confirmar', ['id' => 'repor-modelo', 'titulo' => t('modelo.repor_titulo'), 'texto' => t('modelo.repor_texto'), 'confirmar' => t('modelo.repor'), 'voltar' => t('admin.cancelar')]) ?>
<script type="module" src="<?= e(asset('js/admin/modelo.js')) ?>"></script>
