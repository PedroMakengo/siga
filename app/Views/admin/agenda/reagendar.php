<?php
/**
 * @var array<string, mixed> $m
 * @var list<array{id: int, nome: string, especialidade: ?string, fotografia: ?string}> $medicos
 */
use App\Shared\Formatos;
?>
<a class="gestao-voltar" href="<?= e(url("admin/agenda/{$m['id']}")) ?>"><?= icone('chevron-left') ?><?= e(t('reagendar.desistir')) ?></a>
<div class="agenda-nova assistente">
  <section class="quadro grid gap-1 text-sm">
    <h2><?= e($m['nome_snapshot']) ?> <span class="font-mono font-normal text-muted-foreground"><?= e($m['codigo']) ?></span></h2>
    <p><?= e(t('reagendar.actual', ['servico' => Formatos::consulta($m), 'posto' => $m['posto'], 'data' => Formatos::dia($m['data']), 'hora' => substr($m['hora'], 0, 5)])) ?></p>
    <p class="text-muted-foreground"><?= e(t('agenda.reagendar_texto')) ?></p>
  </section>
  <section class="quadro passo">
  <?= componente('escolha-medico', ['medicos' => $medicos, 'escolhido' => $m['profissional_id'] === null ? null : (int) $m['profissional_id']]) ?>
  <?= componente('calendario', ['posto' => (int) $m['posto_id'], 'servico' => (int) $m['servico_id'], 'reagendar' => (int) $m['id'], 'base' => 'admin/agenda']) ?>
  </section>
</div>
<?= componente('confirmar', ['id' => 'confirmar-reagendar', 'titulo' => t('reagendar.confirmar_titulo'), 'texto' => ' ', 'confirmar' => t('reagendar.confirmar'), 'voltar' => t('reagendar.voltar'), 'variante' => 'primary']) ?>
<script type="module" src="<?= e(asset('js/admin/reagendar.js')) ?>"></script>
