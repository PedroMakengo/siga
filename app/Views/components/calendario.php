<?php
/**
 * Calendário e horas. O conteúdo é preenchido por marcar/calendario.js.
 *
 * @var int $posto
 * @var int $servico
 * @var int|null $reagendar marcação a reagendar
 * @var string|null $base endpoints do backoffice, por marcação
 * @var bool|null $periodos no assistente: horas com início e fim, em duas colunas, e a escolha fica à espera do Seguinte
 * @var int|string|null $medico só as horas deste médico, sem escolha (reagendamento feito pelo utente)
 * @var string|null $utente referência do utente, numa marcação feita pelo posto
 */
$titulo = isset($base) ? 'h3' : 'h2';
?>
<div id="calendario" class="grid gap-8 md:grid-cols-[20rem_1fr]"<?= atributos(['data-posto' => $posto, 'data-servico' => $servico, 'data-reagendar' => $reagendar ?? null, 'data-base' => $base ?? null, 'data-utente' => $utente ?? null, 'data-medico' => $medico ?? null, 'data-periodos' => $periodos ?? false]) ?>>
  <div>
    <div class="flex items-center justify-between gap-2">
      <button type="button" class="btn" data-variant="outline" data-size="icon" data-mes="-1" aria-label="<?= e(t('calendario.anterior')) ?>"><?= icone('chevron-left') ?></button>
      <<?= $titulo ?> class="font-semibold" data-titulo aria-live="polite"></<?= $titulo ?>>
      <button type="button" class="btn" data-variant="outline" data-size="icon" data-mes="1" aria-label="<?= e(t('calendario.seguinte')) ?>"><?= icone('chevron-right') ?></button>
    </div>
    <table class="calendario" aria-busy="true">
      <thead><tr><?php foreach (range(1, 7) as $dia): ?><th scope="col"><abbr title="<?= e(t("dia.{$dia}")) ?>"><?= e(mb_substr(t("dia.{$dia}"), 0, 3)) ?></abbr></th><?php endforeach ?></tr></thead>
      <tbody><?php for ($i = 0; $i < 5; $i++): ?><tr><?= str_repeat('<td><span class="calendario-espera"></span></td>', 7) ?></tr><?php endfor ?></tbody>
    </table>
    <p class="mt-3 min-h-10 text-sm text-muted-foreground" data-motivo role="status"></p>
  </div>
  <div data-horas aria-live="polite"><p class="text-muted-foreground"><?= e(t('calendario.escolha')) ?></p></div>
  <script type="application/json" data-textos><?= json_encode([
      'fechado' => t('calendario.fechado'), 'esgotado' => t('calendario.esgotado'), 'fora_janela' => t('calendario.fora_janela'),
      'limite_semanal' => t('calendario.limite'), 'disponivel' => t('calendario.disponivel'), 'manha' => t('calendario.manha'), 'tarde' => t('calendario.tarde'),
      'ultima' => t('calendario.ultima'), 'ultimas' => t('calendario.ultimas'), 'cheio' => t('calendario.cheio'), 'sem_horas' => t('calendario.sem_horas'),
      'sem_dias' => t('calendario.sem_dias'), 'escolha' => t('calendario.escolha'), 'erro' => t('calendario.erro'), 'reagendar' => t('reagendar.confirmar_texto'), 'medico' => t('medico.sera'),
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
</div>
