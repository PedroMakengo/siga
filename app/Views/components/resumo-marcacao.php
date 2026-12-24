<?php
/** @var array<string, mixed> $m linha do MarcacaoRepository */
use App\Shared\Formatos;

$mapa = $m['latitude'] === null || $m['longitude'] === null ? null
    : "https://www.openstreetmap.org/?mlat={$m['latitude']}&mlon={$m['longitude']}#map=17/{$m['latitude']}/{$m['longitude']}";
?>
<dl class="grid gap-x-6 sm:grid-cols-[8rem_1fr] sm:gap-y-3 max-sm:[&>dt:not(:first-child)]:mt-3">
  <dt class="text-muted-foreground"><?= e(t('servico.titulo')) ?></dt>
  <dd class="font-medium"><?= e($m['servico']) ?></dd>
<?php if (($m['medico'] ?? null) !== null): ?>
  <dt class="text-muted-foreground"><?= e(t('medico.medico')) ?></dt>
  <dd class="font-medium"><?= e($m['medico']) ?><?php if ($m['especialidade'] !== null): ?> <span class="font-normal text-muted-foreground">(<?= e($m['especialidade']) ?>)</span><?php endif ?></dd>
<?php endif ?>
<?php if (($m['dependente_id'] ?? null) !== null): ?>
  <dt class="text-muted-foreground"><?= e(t('dependentes.paciente')) ?></dt>
  <dd class="font-medium"><?= e($m['nome_snapshot']) ?></dd>
<?php endif ?>
  <dt class="text-muted-foreground"><?= e(t('marcar.quando')) ?></dt>
  <dd class="font-medium"><?= e(Formatos::dia($m['data'])) ?>, <?= e(substr($m['hora'], 0, 5)) ?> <span class="font-normal text-muted-foreground">(<?= e(t('servico.minutos', ['n' => (int) $m['duracao_min']])) ?>)</span></dd>
  <dt class="text-muted-foreground"><?= e(t('marcar.posto')) ?></dt>
  <dd><span class="font-medium"><?= e($m['posto']) ?></span><br><?= e("{$m['morada']}, {$m['municipio']}, {$m['provincia']}") ?><?php if ($mapa !== null): ?><br><a class="underline underline-offset-4" href="<?= e($mapa) ?>" target="_blank" rel="noopener noreferrer"><?= e(t('marcacao.mapa')) ?></a><?php endif ?></dd>
<?php if (($m['observacoes'] ?? null) !== null): ?>
  <dt class="text-muted-foreground"><?= e(t('confirmar.observacoes_curto')) ?></dt>
  <dd class="whitespace-pre-line"><?= e($m['observacoes']) ?></dd>
<?php endif ?>
</dl>
