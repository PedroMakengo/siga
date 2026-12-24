<?php /** @var list<string> $documentos */ ?>
<ul class="mt-2 space-y-1">
<?php foreach ($documentos as $documento): ?>
  <li class="flex gap-3"><?= icone('check', 'mt-1 size-4 shrink-0 text-primary') ?><?= e($documento) ?></li>
<?php endforeach ?>
</ul>
