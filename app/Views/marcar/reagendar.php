<?php
/** @var array<string, mixed> $m */
use App\Shared\Formatos;
?>
<section class="quadro passo">
  <p class="reagendar-actual"><?= e(t('reagendar.actual', ['servico' => $m['servico'], 'posto' => $m['posto'], 'data' => Formatos::dia($m['data']), 'hora' => substr($m['hora'], 0, 5)])) ?><?php if ($m['medico'] !== null): ?> <?= e(t('medico.o_mesmo', ['nome' => $m['medico']])) ?><?php endif ?></p>
  <?= componente('calendario', ['posto' => (int) $m['posto_id'], 'servico' => (int) $m['servico_id'], 'reagendar' => (int) $m['id'], 'medico' => $m['profissional_id']]) ?>
</section>
<div><?= componente('button', ['texto' => t('reagendar.desistir'), 'href' => url("conta/marcacoes/{$m['id']}"), 'variante' => 'outline', 'icone' => 'chevron-left']) ?></div>
<?= componente('confirmar', ['id' => 'confirmar-reagendar', 'titulo' => t('reagendar.confirmar_titulo'), 'texto' => ' ', 'confirmar' => t('reagendar.confirmar'), 'voltar' => t('reagendar.voltar'), 'variante' => 'primary']) ?>
