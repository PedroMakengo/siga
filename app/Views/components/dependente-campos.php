<?php
/**
 * Campos de uma pessoa a cargo, para o diálogo que a junta ou a altera.
 *
 * @var string $prefixo dos ids, porque pode haver dois na mesma página
 * @var array<int, string> $tipos de documento
 * @var bool|null $consente pede o consentimento (só ao juntar)
 */
use App\Modules\Auth\Services\DependenteService;

$parentescos = ['' => t('filtro.escolha')];
foreach (DependenteService::PARENTESCOS as $p) {
    $parentescos[$p] = t("parentesco.{$p}");
}
?>
<?= componente('campo', ['nome' => 'nome_completo', 'id' => "{$prefixo}-nome", 'etiqueta' => t('campo.nome_completo'), 'atributos' => ['autocomplete' => 'off', 'required' => true, 'maxlength' => 150]]) ?>
<div class="grid items-start gap-5 sm:grid-cols-2">
  <?= componente('campo', ['nome' => 'data_nascimento', 'id' => "{$prefixo}-nascimento", 'etiqueta' => t('campo.data_nascimento'), 'tipo' => 'date', 'atributos' => ['autocomplete' => 'off', 'required' => true]]) ?>
  <?= componente('campo', ['nome' => 'parentesco', 'id' => "{$prefixo}-parentesco", 'etiqueta' => t('campo.parentesco'), 'opcoes' => $parentescos, 'atributos' => ['required' => true]]) ?>
  <?= componente('campo', ['nome' => 'tipo_documento_id', 'id' => "{$prefixo}-tipo", 'etiqueta' => t('campo.tipo_documento'), 'opcoes' => $tipos]) ?>
  <?= componente('campo', ['nome' => 'numero_documento', 'id' => "{$prefixo}-numero", 'etiqueta' => t('dependentes.documento'), 'ajuda' => t('dependentes.documento_ajuda'), 'atributos' => ['autocapitalize' => 'characters', 'autocomplete' => 'off', 'maxlength' => 30]]) ?>
</div>
<?php if ($consente ?? false): ?>
<?= componente('caixa', ['nome' => 'consente_saude', 'id' => "{$prefixo}-consente", 'html' => e(t('dependentes.consinto'))]) ?>
<?php endif ?>
