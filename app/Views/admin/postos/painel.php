<?php
/**
 * Endereço de um ecrã do posto: o painel da TV ou o aparelho de senhas ($separador).
 *
 * @var array<string, mixed> $posto
 * @var bool $temEndereco
 */
$texto = static fn (string $chave): string => t("{$separador}.{$chave}");
$icone = $separador === 'painel' ? 'monitor' : 'ticket';
?>
<div class="posto" id="painel-posto" data-api="admin/postos/<?= (int) $posto['id'] ?>/<?= e($separador) ?>">
  <?= componente('posto-cabeca', compact('posto', 'separador', 'separadores', 'global', 'pronto')) ?>
  <section class="quadro posto-ecra" aria-labelledby="titulo-ecra">
    <div class="utente-topo">
      <span class="relatorio-icone"><?= icone($icone) ?></span>
      <div><h2 id="titulo-ecra"><?= e(t("posto.separador_{$separador}")) ?></h2><p class="equipa-nota" data-estado-endereco><?= e($texto($temEndereco ? 'tem_endereco' : 'sem_endereco')) ?></p></div>
    </div>
    <p class="posto-explica"><?= e($texto('explicacao')) ?></p>
<?php if ($separador === 'aparelho'): ?>
    <?= componente('caixa', ['nome' => 'imprimir', 'html' => e(t('aparelho.tem_impressora')), 'marcada' => true]) ?>
<?php endif ?>
    <div class="posto-novo" data-novo hidden>
      <?= componente('campo', ['nome' => 'endereco', 'etiqueta' => $texto('endereco'), 'ajuda' => t('painel.endereco_ajuda'), 'atributos' => ['readonly' => true]]) ?>
      <div class="relatorio-botoes">
        <?= componente('button', ['texto' => t('painel.copiar'), 'icone' => 'copy', 'variante' => 'outline', 'atributos' => ['data-copiar' => true, 'data-copiado' => t('painel.copiado')]]) ?>
        <a class="btn" data-variant="outline" target="_blank" rel="noopener" data-abrir-painel><?= icone($icone) ?><?= e($texto('abrir')) ?></a>
      </div>
    </div>
    <div class="relatorio-botoes">
      <?= componente('button', ['texto' => $texto('gerar'), 'atributos' => ['data-gerar' => true, 'data-existe' => $temEndereco]]) ?>
<?php if ($temEndereco): ?>
      <form data-api="admin/postos/<?= (int) $posto['id'] ?>/<?= e($separador) ?>" data-metodo="DELETE" data-confirmar="confirmar-revogar" data-recarregar><?= componente('button', ['texto' => $texto('revogar'), 'variante' => 'outline', 'atributos' => ['type' => 'submit']]) ?></form>
<?php endif ?>
    </div>
  </section>
</div>
<?= componente('confirmar', ['id' => 'confirmar-gerar', 'titulo' => $texto('gerar_titulo'), 'texto' => $texto('gerar_texto'), 'confirmar' => $texto('gerar'), 'voltar' => t('admin.cancelar')]) ?>
<?= componente('confirmar', ['id' => 'confirmar-revogar', 'titulo' => $texto('revogar_titulo'), 'texto' => $texto('gerar_texto'), 'confirmar' => $texto('revogar'), 'voltar' => t('admin.cancelar')]) ?>
<script type="module" src="<?= e(asset('js/admin/painel.js')) ?>"></script>
