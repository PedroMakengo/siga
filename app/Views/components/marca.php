<?php
/** O logótipo do cliente: o original, e o de letras brancas para fundos escuros (o CSS mostra um de cada vez). @var string|null $sufixo */
?>
<img class="logo logo-normal" src="<?= e(asset('img/logo.webp')) ?>" width="820" height="220" alt="<?= e(t('app.nome')) ?>"><img class="logo logo-claro" src="<?= e(asset('img/logo-claro.webp')) ?>" width="820" height="220" alt="<?= e(t('app.nome')) ?>"><?php if (isset($sufixo)): ?> <span class="font-normal text-muted-foreground"><?= e($sufixo) ?></span><?php endif ?>
