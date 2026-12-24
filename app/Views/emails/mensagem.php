<?php
/**
 * Moldura dos emails. Os programas de email só entendem HTML e CSS simples, escrito em cada elemento.
 *
 * @var string $assunto
 * @var string $corpo texto simples do modelo
 * @var string $aplicacao
 */
$html = preg_replace('~https?://[^\s<]+~', '<a href="$0" style="color:#0057d8">$0</a>', e($corpo));
?>
<!DOCTYPE html>
<html lang="pt">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title><?= e($assunto) ?></title></head>
<body style="margin:0;padding:24px 12px;background:#f3f5f5;font-family:Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#17201f">
<table role="presentation" align="center" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #dfe5e5;border-radius:8px">
  <tr><td style="padding:20px 24px 0;font-size:18px;font-weight:600;color:#0057d8"><?= e($aplicacao) ?></td></tr>
  <tr><td style="padding:16px 24px 24px;font-size:16px;line-height:1.55;overflow-wrap:anywhere"><?= nl2br($html) ?></td></tr>
</table>
</body>
</html>
