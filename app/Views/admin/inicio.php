<?php /** Para quem não tem nenhum dos ecrãs de trabalho. @var array<string, mixed> $funcionario */ ?>
<section class="quadro max-w-2xl">
  <h2><?= e(t('admin.ola', ['nome' => $funcionario['nome']])) ?></h2>
  <p class="text-sm text-muted-foreground"><?= e(t('admin.perfil', ['perfil' => $funcionario['perfil']])) ?></p>
  <p class="mt-4 text-sm"><?= e(t('admin.inicio_texto')) ?></p>
</section>
