<?php
/**
 * Comprovativo em PDF (SDD 07 §7.6). O dompdf só entende CSS simples.
 *
 * @var array<string, mixed> $m
 * @var string $qr
 * @var string $instrucao
 */
use App\Shared\Formatos;

$documentos = json_decode($m['documentos_necessarios'] ?? '[]', true);
?>
<!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<title><?= e($m['codigo']) ?></title>
<style>
  @page { margin: 20mm; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 11pt; line-height: 1.45; color: #111; }
  h1 { font-size: 18pt; margin: 2mm 0 8mm; }
  h2 { font-size: 11pt; margin: 8mm 0 2mm; }
  table { width: 100%; border-collapse: collapse; }
  td { vertical-align: top; padding: 1.2mm 0; }
  .rotulo { width: 52mm; color: #555; }
  .codigo { font-size: 17pt; font-weight: bold; }
  .qr { width: 52mm; text-align: right; }
  .qr img { width: 48mm; height: 48mm; }
  .aviso { margin-top: 10mm; padding: 4mm; border: 1px solid #999; }
  ul { margin: 0; padding-left: 6mm; }
</style>
</head>
<body>
  <div><?= e($m['entidade']) ?></div>
  <h1><?= e(t('comprovativo.titulo')) ?></h1>
  <table>
    <tr>
      <td>
        <div style="color: #555"><?= e(t('marcacao.codigo')) ?></div>
        <div class="codigo"><?= e($m['codigo']) ?></div>
        <h2><?= e($m['servico']) ?></h2>
        <div><strong><?= e(Formatos::dia($m['data'])) ?>, <?= e(substr($m['hora'], 0, 5)) ?></strong></div>
      </td>
      <td class="qr"><img src="<?= e($qr) ?>" alt=""></td>
    </tr>
  </table>
  <table style="margin-top: 6mm">
    <tr><td class="rotulo"><?= e(t('campo.nome')) ?></td><td><?= e($m['nome_snapshot']) ?></td></tr>
    <tr><td class="rotulo"><?= e(t('campo.numero_documento')) ?></td><td><?= e(Formatos::documentoOculto($m['documento_snapshot'])) ?></td></tr>
<?php if (($m['medico'] ?? null) !== null): ?>
    <tr><td class="rotulo"><?= e(t('medico.medico')) ?></td><td><?= e($m['medico']) ?></td></tr>
<?php endif ?>
    <tr><td class="rotulo"><?= e(t('marcar.posto')) ?></td><td><?= e($m['posto']) ?><br><?= e("{$m['morada']}, {$m['municipio']}, {$m['provincia']}") ?></td></tr>
  </table>
<?php if ($documentos !== []): ?>
  <h2><?= e(t('servico.documentos')) ?></h2>
  <ul><?php foreach ($documentos as $documento): ?><li><?= e($documento) ?></li><?php endforeach ?></ul>
<?php endif ?>
  <div class="aviso"><?= e($instrucao) ?></div>
</body>
</html>
