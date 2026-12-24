<?php /** @var list<array<string, mixed>> $mensagens */ ?>
<div class="contentor space-y-4 py-10">
  <h1 class="text-2xl font-semibold">Mensagens por enviar</h1>
  <p class="text-muted-foreground">Só em ambiente local. <code>php bin/console notificacoes:enviar</code> envia-as (em simulação, para <code>storage/logs/mensagens.log</code>).</p>
<?php foreach ($mensagens as $m): ?>
  <article class="rounded-lg border p-4">
    <p class="text-sm text-muted-foreground"><?= e($m['canal']) ?> · <?= e($m['destino']) ?> · <?= e($m['criado_em']) ?></p>
    <h2 class="mt-1 font-medium"><?= e($m['assunto'] ?: $m['modelo_chave']) ?></h2>
    <p class="mt-2 break-words whitespace-pre-line"><?= preg_replace('~https?://[^\s<]+~', '<a class="underline" href="$0">$0</a>', e($m['corpo'])) ?></p>
  </article>
<?php endforeach ?>
<?php if ($mensagens === []): ?>
  <p>Não há mensagens por enviar.</p>
<?php endif ?>
</div>
