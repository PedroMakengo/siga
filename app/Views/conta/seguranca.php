<?php
/**
 * @var list<array<string, mixed>> $sessoes
 * @var int|null $actual
 * @var string|null $consentiu data do consentimento para dados de saúde (só nas clínicas)
 */
use App\Shared\Formatos;
?>
<h1 class="conta-titulo"><?= e(t('seguranca.titulo')) ?></h1>
<div class="conta-grelha">
  <section class="quadro" aria-labelledby="mudar-senha">
    <h2 id="mudar-senha"><?= e(t('seguranca.mudar_senha')) ?></h2>
    <p class="mt-2 text-muted-foreground"><?= e(t('seguranca.mudar_aviso')) ?></p>
    <form class="mt-6 grid gap-5" data-api="perfil/senha" data-recarregar novalidate>
      <?= componente('campo', ['nome' => 'senha_actual', 'etiqueta' => t('campo.senha_actual'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'current-password', 'required' => true]]) ?>
      <?= componente('campo', ['nome' => 'senha_nova', 'etiqueta' => t('campo.senha_nova'), 'tipo' => 'password', 'ajuda' => t('registo.senha_ajuda'), 'atributos' => ['autocomplete' => 'new-password', 'required' => true]]) ?>
      <?= componente('campo', ['nome' => 'senha_confirmacao', 'etiqueta' => t('campo.senha_confirmacao'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'new-password', 'required' => true]]) ?>
      <?= componente('enviar', ['texto' => t('seguranca.mudar_senha')]) ?>
    </form>
  </section>

  <div class="conta-pilha">
    <section class="quadro" aria-labelledby="sessoes">
      <h2 id="sessoes"><?= e(t('seguranca.sessoes')) ?></h2>
      <ul class="mt-3 divide-y">
<?php foreach ($sessoes as $sessao): ?>
        <li class="flex flex-wrap items-center gap-4 py-4 last:pb-0">
          <?= icone('monitor-smartphone', 'size-5 text-primary') ?>
          <div class="mr-auto">
            <p class="font-semibold"><?= e(Formatos::aparelho((string) $sessao['user_agent'])) ?></p>
            <p class="text-sm text-muted-foreground"><?= e(t('seguranca.ultima_actividade', ['quando' => date('d/m/Y H:i', (int) strtotime((string) $sessao['ultima_actividade_em']))])) ?></p>
          </div>
<?php if ((int) $sessao['id'] === $actual): ?>
          <span class="badge" data-variant="secondary"><?= e(t('seguranca.esta')) ?></span>
<?php else: ?>
          <form data-api="perfil/sessoes/<?= (int) $sessao['id'] ?>/terminar" data-recarregar>
            <?= componente('button', ['texto' => t('seguranca.terminar'), 'variante' => 'outline', 'tamanho' => 'sm', 'atributos' => ['type' => 'submit']]) ?>
          </form>
<?php endif ?>
        </li>
<?php endforeach ?>
      </ul>
    </section>

    <section class="quadro" aria-labelledby="saude">
      <h2 id="saude"><?= e(t('saude.titulo')) ?></h2>
<?php if ($consentiu === null): ?>
      <p class="mt-2 text-muted-foreground"><?= e(t('saude.so_clinicas')) ?></p>
<?php endif ?>
<?php if ($consentiu !== null): ?>
      <p class="mt-2 mb-5 text-muted-foreground"><?= e(t('saude.dado_em', ['data' => date('d/m/Y', (int) strtotime($consentiu))])) ?></p>
      <?= componente('button', ['texto' => t('saude.retirar'), 'variante' => 'outline', 'atributos' => ['data-abrir' => 'form-consentimento', 'data-api' => 'perfil/consentimento', 'data-metodo' => 'DELETE', 'data-titulo' => t('saude.retirar_titulo')]]) ?>
<?php else: ?>
      <form class="mt-3 grid gap-4" data-api="perfil/consentimento" data-recarregar novalidate>
        <?= componente('caixa', ['nome' => 'consente_saude', 'html' => e(t('saude.consinto'))]) ?>
        <?= componente('enviar', ['texto' => t('saude.dar')]) ?>
      </form>
<?php endif ?>
    </section>

    <section class="quadro" aria-labelledby="dados">
      <h2 id="dados"><?= e(t('conta.dados_titulo')) ?></h2>
      <p class="mt-2 mb-5 text-muted-foreground"><?= e(t('conta.dados_texto')) ?></p>
      <?= componente('button', ['texto' => t('conta.dados_descarregar'), 'href' => url('conta/dados.json'), 'variante' => 'outline', 'icone' => 'download']) ?>
    </section>

    <section class="quadro" aria-labelledby="eliminar">
      <h2 id="eliminar"><?= e(t('conta.eliminar')) ?></h2>
      <p class="mt-2 mb-5 text-muted-foreground"><?= e(t('conta.eliminar_texto')) ?></p>
      <?= componente('button', ['texto' => t('conta.eliminar'), 'variante' => 'outline', 'icone' => 'trash-2', 'atributos' => ['class' => 'text-destructive', 'data-abrir' => 'form-eliminar', 'data-api' => 'perfil/eliminar', 'data-titulo' => t('conta.eliminar_titulo')]]) ?>
    </section>
  </div>
</div>
<?= componente('dialogo-formulario', ['id' => 'form-consentimento', 'botao' => t('saude.retirar'), 'perigo' => true, 'campos' => '<p>' . e(t('saude.retirar_texto')) . '</p>']) ?>
<?= componente('dialogo-formulario', ['id' => 'form-eliminar', 'botao' => t('conta.eliminar'), 'perigo' => true, 'campos' => '<p>' . e(t('conta.eliminar_texto')) . '</p>'
    . componente('campo', ['nome' => 'senha_actual', 'id' => 'senha-eliminar', 'etiqueta' => t('campo.senha_actual'), 'tipo' => 'password', 'atributos' => ['autocomplete' => 'current-password']])]) ?>
