<?php
/**
 * Campo de formulário com etiqueta, ajuda e erro. O erro é preenchido por ui.js quando a API responde 422.
 *
 * @var string $nome
 * @var string|null $id quando há dois campos com o mesmo nome na página
 * @var string $etiqueta
 * @var string|null $tipo
 * @var string|int|null $valor
 * @var string|null $ajuda
 * @var string|null $erro
 * @var int|null $linhas se existir, é um <textarea>
 * @var array<string|int, string>|null $opcoes se existir, é um <select>
 * @var array<string, string|int|bool|null>|null $atributos
 */
$id = 'campo-' . ($id ?? $nome);
$erro ??= '';
$descricao = trim((isset($ajuda) ? "{$id}-ajuda " : '') . "{$id}-erro");
$comuns = ($atributos ?? []) + [
    'id' => $id,
    'name' => $nome,
    'aria-describedby' => $descricao,
    'aria-invalid' => $erro !== '' ? 'true' : null,
];
?>
<div class="field" data-campo="<?= e($nome) ?>"<?= $erro !== '' ? ' data-invalid="true"' : '' ?>>
  <label for="<?= e($id) ?>"><?= e($etiqueta) ?></label>
<?php if (isset($opcoes)): ?>
  <select class="select"<?= atributos($comuns) ?>>
<?php foreach ($opcoes as $chave => $texto): ?>
    <option value="<?= e($chave) ?>"<?= (string) $chave === (string) ($valor ?? '') ? ' selected' : '' ?>><?= e($texto) ?></option>
<?php endforeach ?>
  </select>
<?php elseif (isset($linhas)): ?>
  <textarea class="textarea"<?= atributos($comuns + ['rows' => $linhas]) ?>><?= e($valor ?? null) ?></textarea>
<?php elseif (($tipo ?? '') === 'password'): ?>
  <div class="campo-senha">
    <input class="input"<?= atributos($comuns + ['type' => 'password', 'autocapitalize' => 'none', 'autocorrect' => 'off', 'spellcheck' => 'false']) ?>>
    <button type="button" data-ver-senha data-mostrar="<?= e(t('campo.mostrar_senha')) ?>" data-esconder="<?= e(t('campo.esconder_senha')) ?>" aria-label="<?= e(t('campo.mostrar_senha')) ?>" aria-controls="<?= e($id) ?>"><?= icone('eye', 'size-5') ?><?= icone('eye-off', 'size-5') ?></button>
  </div>
<?php else: ?>
  <input class="input"<?= atributos($comuns + ['type' => $tipo ?? 'text', 'value' => $valor ?? null]) ?>>
<?php endif ?>
<?php if (isset($ajuda)): ?>
  <p id="<?= e($id) ?>-ajuda"><?= e($ajuda) ?></p>
<?php endif ?>
  <div role="alert" id="<?= e($id) ?>-erro" data-erro><?= e($erro) ?></div>
</div>
