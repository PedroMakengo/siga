<?php
/**
 * Ocupação de segunda a domingo, por hora.
 *
 * @var array{posto: int, data: string, hoje: string, agora: string, servico: ?int, medico: ?int, estado: ?string, q: ?string} $f
 * @var array<int, string> $postos
 * @var array<int, string> $servicos
 * @var array<int, string> $medicos
 * @var list<string> $dias
 * @var array<int, array<string, array{ocupadas: int, lugares: int}>> $horas
 */
$data = static fn (string $d, string $formato = 'd/m'): string => date($formato, (int) strtotime($d));
$nivel = static fn (array $c): int => $c['ocupadas'] === 0 ? 0 : ($c['ocupadas'] >= $c['lugares'] ? 4 : 1 + (int) floor(3 * $c['ocupadas'] / $c['lugares']));
$dia = static fn (string $d): string => url('admin/agenda?' . http_build_query(array_filter(['posto_id' => $f['posto'], 'data' => $d, 'servico_id' => $f['servico'], 'medico_id' => $f['medico']])));
$total = static fn (string $d, string $qual): int => array_sum(array_column(array_column($horas, $d), $qual));
?>
<?= componente('agenda-cabeca', ['vista' => 'semana', 'titulo' => t('agenda.semana_de', ['de' => $data($dias[0]), 'ate' => $data($dias[6], 'd/m/Y')])] + compact('f', 'postos', 'servicos', 'medicos')) ?>
<section class="quadro mt-4" aria-label="<?= e(t('agenda.semana')) ?>">
<?php if ($horas === []): ?>
  <p class="fila-vazia"><?= e(t('agenda.sem_vagas')) ?></p>
<?php else: ?>
  <div class="relative overflow-x-auto" tabindex="0">
    <table class="ocupacao">
      <caption class="sr-only"><?= e(t('agenda.semana_texto')) ?></caption>
      <thead><tr><th scope="col"><span class="sr-only"><?= e(t('coluna.hora')) ?></span></th>
<?php foreach ($dias as $i => $d): $n = $i + 1; ?>
        <th scope="col"><a href="<?= e($dia($d)) ?>"<?= $d === $f['hoje'] ? ' aria-current="date"' : '' ?>><span><?= e(mb_substr(t("dia.{$n}"), 0, 3)) ?></span> <strong><?= $data($d, 'j') ?></strong></a></th>
<?php endforeach ?>
      </tr></thead>
      <tbody>
<?php foreach ($horas as $hora => $celulas): ?>
        <tr><th scope="row"><?= sprintf('%02d:00', $hora) ?></th>
<?php foreach ($dias as $d): $c = $celulas[$d] ?? null; ?>
          <td<?= $c === null ? '' : ' class="ocupacao-' . $nivel($c) . '"' ?>><?php if ($c === null): ?><span aria-label="<?= e(t('agenda.fechado')) ?>" role="img">–</span><?php else: ?><span aria-hidden="true"><?= "{$c['ocupadas']}/{$c['lugares']}" ?></span><span class="sr-only"><?= e(t('agenda.ocupadas', ['n' => $c['ocupadas'], 'lugares' => $c['lugares']])) ?></span><?php endif ?></td>
<?php endforeach ?>
        </tr>
<?php endforeach ?>
      </tbody>
      <tfoot><tr><th scope="row"><?= e(t('agenda.total')) ?></th>
<?php foreach ($dias as $d): $lugares = $total($d, 'lugares'); ?>
        <td><?= $lugares === 0 ? '–' : "{$total($d, 'ocupadas')}/{$lugares}" ?></td>
<?php endforeach ?>
      </tr></tfoot>
    </table>
  </div>
  <div class="agenda-legenda"><p><?= e(t('agenda.semana_texto')) ?></p><p><?= e(t('agenda.livre')) ?><span class="ocupacao-legenda" aria-hidden="true"><?php foreach (range(0, 4) as $n): ?><span class="ocupacao-<?= $n ?>"></span><?php endforeach ?></span><?= e(t('agenda.cheio')) ?></p></div>
<?php endif ?>
</section>
<script type="module" src="<?= e(asset('js/admin/agenda.js')) ?>"></script>
