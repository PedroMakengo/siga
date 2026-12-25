<?php
/** Lado da entrada do backoffice: saudação, relógio e a régua do dia, que js/admin/entrada.js faz andar. Só em ecrãs largos. */
$agora = new DateTimeImmutable();
$hora = (int) $agora->format('G');
$frases = [];
foreach (['manha', 'tarde', 'noite'] as $parte) {
    $frases["data-{$parte}"] = t("admin.turno_{$parte}");
}
?>
<aside class="entrada-lado turno"<?= atributos(['data-fuso' => $agora->getTimezone()->getName()] + $frases) ?>>
  <?= componente('foto', ['nome' => 'luanda', 'larguras' => [1000, 2000], 'alt' => '', 'classe' => 'entrada-foto', 'tamanhos' => '120vw']) ?>
  <div class="relative">
    <p class="entrada-titulo" data-saudacao><?= e($frases['data-' . ($hora < 12 ? 'manha' : ($hora < 18 ? 'tarde' : 'noite'))]) ?></p>
    <p class="turno-hora" aria-hidden="true"><span data-hora><?= e($agora->format('H:i')) ?></span><span data-segundos><?= e($agora->format('s')) ?></span></p>
    <div class="turno-regua" aria-hidden="true">
      <ol data-regua>
<?php for ($h = -3; $h <= 30; $h++): ?>
        <li><?= sprintf('%02d', ($h + 24) % 24) ?></li>
<?php endfor ?>
      </ol>
    </div>
    <p class="turno-data" data-data></p>
  </div>
</aside>
