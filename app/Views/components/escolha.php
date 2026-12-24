<?php
/**
 * Lista com pesquisa. Sem JavaScript é um <select> normal; o marcar/escolha.js troca-o pelo botão e pela lista.
 *
 * @var string $nome
 * @var string $etiqueta
 * @var string $icone
 * @var string $vazio texto quando nada está escolhido
 * @var string $espera texto enquanto depende da escolha anterior
 * @var list<array{valor: string|int, texto: string, detalhe?: string, nota?: string, grupo?: string, latitude?: float|null, longitude?: float|null}> $opcoes
 * @var string|int|null $valor
 * @var bool|null $soJs não faz falta sem JavaScript
 */
$id = "campo-{$nome}";
?>
<div class="field escolha" data-campo="<?= e($nome) ?>" data-vazio="<?= e($vazio) ?>" data-espera="<?= e($espera) ?>" data-carregar="<?= e(t('marcar.a_carregar')) ?>"<?= ($soJs ?? false) ? ' hidden' : '' ?>>
  <label id="<?= e($id) ?>-etiqueta" for="<?= e($id) ?>"><?= e($etiqueta) ?></label>
  <select class="select" id="<?= e($id) ?>" name="<?= e($nome) ?>">
    <option value=""><?= e($vazio) ?></option>
<?php foreach ($opcoes as $o): ?>
    <option value="<?= e($o['valor']) ?>"<?= (string) $o['valor'] === (string) ($valor ?? '') ? ' selected' : '' ?><?= atributos([
        'data-detalhe' => $o['detalhe'] ?? null, 'data-nota' => $o['nota'] ?? null, 'data-grupo' => $o['grupo'] ?? null,
        'data-latitude' => $o['latitude'] ?? null, 'data-longitude' => $o['longitude'] ?? null,
    ]) ?>><?= e($o['texto']) ?></option>
<?php endforeach ?>
  </select>
  <button type="button" class="escolha-botao" id="<?= e($id) ?>-botao" hidden aria-haspopup="listbox" aria-expanded="false" aria-controls="<?= e($id) ?>-painel" aria-labelledby="<?= e($id) ?>-etiqueta <?= e($id) ?>-valor" aria-describedby="<?= e($id) ?>-erro">
    <?= icone($icone) ?><span class="escolha-valor" id="<?= e($id) ?>-valor"></span><?= icone('chevron-right') ?>
  </button>
  <div class="escolha-painel" id="<?= e($id) ?>-painel" hidden>
    <div class="escolha-procura"><?= icone('search') ?><input type="text" role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls="<?= e($id) ?>-lista" aria-label="<?= e(t('marcar.pesquisar') . ': ' . $etiqueta) ?>" placeholder="<?= e(t('marcar.pesquisar')) ?>" autocomplete="off" spellcheck="false"></div>
    <ul role="listbox" id="<?= e($id) ?>-lista" aria-labelledby="<?= e($id) ?>-etiqueta" tabindex="-1"></ul>
    <p role="status" data-sem><?= e(t('marcar.sem_opcoes')) ?></p>
  </div>
  <div role="alert" id="<?= e($id) ?>-erro" data-erro></div>
</div>
