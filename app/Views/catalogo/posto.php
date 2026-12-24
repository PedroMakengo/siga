<?php
/** @var array<string, mixed> $posto */
use App\Shared\Horario;

$hoje = (int) date('N');
// As barras vão das 6 às 20 horas, 20 unidades por hora.
$x = static fn (string $hora): float => max(0, min(280, ((int) substr($hora, 0, 2) + (int) substr($hora, 3, 2) / 60 - 6) * 20));
?>
<?= componente('faixa', [
    'titulo' => $posto['nome'],
    'momento' => 'tarde',
    'aberto' => $posto['horario'][$hoje] !== [],
    'antes' => '<a href="' . e(url('postos')) . '">' . e(t('nav.postos')) . '</a> · <a href="' . e(url('postos') . "?tipo={$posto['tipo']}#resultados") . '">' . e(t("tipo.{$posto['tipo']}")) . '</a> · ' . e($posto['entidade']),
    'depois' => $posto['servicos'] === [] ? null : componente('button', ['texto' => t('nav.marcar'), 'href' => url('marcar') . '?posto=' . $posto['id'], 'tamanho' => 'lg', 'atributos' => ['class' => 'btn-claro']]),
]) ?>
<div class="contentor capitulo pormenor">
  <div class="space-y-14">
    <address class="space-y-3 text-lg not-italic">
      <p class="flex gap-3"><?= icone('map-pin', 'mt-0.5 size-5 shrink-0 text-primary') ?><span><?= e("{$posto['morada']}, {$posto['municipio']}, {$posto['provincia']}") ?>
<?php if ($posto['latitude'] !== null): ?>
        <a class="block underline underline-offset-4" target="_blank" rel="noopener noreferrer" href="<?= e("https://www.openstreetmap.org/?mlat={$posto['latitude']}&mlon={$posto['longitude']}#map=17/{$posto['latitude']}/{$posto['longitude']}") ?>"><?= e(t('catalogo.ver_mapa')) ?></a>
<?php endif ?>
      </span></p>
<?php if ($posto['telefone'] !== null): ?>
      <p class="flex gap-3"><?= icone('smartphone', 'mt-0.5 size-5 shrink-0 text-primary') ?><a class="underline underline-offset-4" href="tel:<?= e($posto['telefone']) ?>"><?= e($posto['telefone']) ?></a></p>
<?php endif ?>
<?php if ($posto['email'] !== null): ?>
      <p class="flex gap-3"><?= icone('mail', 'mt-0.5 size-5 shrink-0 text-primary') ?><a class="break-all underline underline-offset-4" href="mailto:<?= e($posto['email']) ?>"><?= e($posto['email']) ?></a></p>
<?php endif ?>
    </address>
  <section aria-labelledby="horario">
    <h2 id="horario" class="titulo-grande" data-surge><?= e(t('posto.separador_horario')) ?></h2>
    <dl class="semana" data-surge>
<?php foreach ($posto['horario'] as $dia => $intervalos): ?>
      <div<?= $dia === $hoje ? ' data-hoje' : '' ?>>
        <dt><?= e(t("dia.{$dia}")) ?></dt>
        <dd><svg viewBox="0 0 280 12" preserveAspectRatio="none" aria-hidden="true"><path d="M0 6h280"/><?php foreach ($intervalos as [$de, $ate]): ?><rect x="<?= $x($de) ?>" width="<?= max(0, $x($ate) - $x($de)) ?>" height="12" rx="4"/><?php endforeach ?></svg><span><?= e(Horario::texto($intervalos)) ?></span></dd>
      </div>
<?php endforeach ?>
    </dl>
    <p class="mt-2 text-sm text-muted-foreground"><?= e(t('catalogo.feriados')) ?></p>
  </section>
  </div>
  <section aria-labelledby="servicos">
    <h2 id="servicos" class="titulo-grande" data-surge><?= e(t('catalogo.servicos_posto')) ?></h2>
<?php if ($posto['servicos'] === []): ?>
    <p class="mt-3 text-muted-foreground"><?= e(t('catalogo.posto_sem_servicos')) ?></p>
<?php else: ?>
    <ul class="explora-lista mt-8">
<?php foreach ($posto['servicos'] as $servico): ?>
      <li><a href="<?= e(url("servicos/{$servico['slug']}")) ?>"><span><?= e($servico['nome']) ?></span><?= icone('arrow-right') ?></a></li>
<?php endforeach ?>
    </ul>
<?php endif ?>
  </section>
</div>
