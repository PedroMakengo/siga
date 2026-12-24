<?php
/**
 * RF-62, primeiro passo: encontrar a pessoa pelo documento ou criar-lhe conta.
 *
 * @var int $posto
 * @var array<int, string> $tipos
 * @var bool $perdido a referência do endereço já não serve
 */
$oculto = '<input type="hidden" name="posto_id" value="' . $posto . '">';
$ligacao = static fn (string $caminho, string $texto): string => '<a class="underline" target="_blank" href="' . e(url($caminho)) . '">' . e(t($texto)) . '</a>';
?>
<a class="gestao-voltar" href="<?= e(url("admin/agenda?posto_id={$posto}")) ?>"><?= icone('chevron-left') ?><?= e(t('admin.agenda')) ?></a>
<div class="agenda-pessoa">
<?php if ($perdido): ?>
  <?= componente('alert', ['titulo' => t('nova.perdido'), 'tipo' => 'aviso']) ?>
<?php endif ?>
  <form class="quadro grid gap-4" data-api="admin/agenda/nova/utente" data-mostrar="sem-conta" novalidate>
    <div>
      <h2><?= e(t('nova.quem')) ?></h2>
      <p class="mt-1 text-sm text-muted-foreground"><?= e(t('nova.quem_texto')) ?></p>
    </div>
    <?= $oculto ?>
    <div class="grid gap-5 sm:grid-cols-2">
      <?= componente('campo', ['nome' => 'tipo_documento_id', 'etiqueta' => t('campo.tipo_documento'), 'opcoes' => $tipos]) ?>
      <?= componente('campo', ['nome' => 'numero_documento', 'etiqueta' => t('campo.numero_documento'), 'atributos' => ['autocapitalize' => 'characters', 'autocomplete' => 'off', 'required' => true, 'autofocus' => true]]) ?>
    </div>
    <div class="space-y-3"><?= componente('enviar', ['texto' => t('nova.procurar')]) ?></div>
  </form>

  <section id="sem-conta" class="quadro grid gap-4" tabindex="-1" aria-labelledby="sem-conta-titulo" hidden>
    <div>
      <h2 id="sem-conta-titulo"><?= e(t('nova.sem_conta')) ?></h2>
      <p class="mt-1 text-sm text-muted-foreground"><?= e(t('nova.sem_conta_texto')) ?></p>
    </div>
    <form class="grid gap-4" data-api="admin/agenda/nova/conta" novalidate>
      <?= $oculto ?>
      <div class="grid gap-5 sm:grid-cols-2">
        <?= componente('campo', ['nome' => 'tipo_documento_id', 'id' => 'novo-tipo', 'etiqueta' => t('campo.tipo_documento'), 'opcoes' => $tipos, 'atributos' => ['data-copia' => 'tipo_documento_id']]) ?>
        <?= componente('campo', ['nome' => 'numero_documento', 'id' => 'novo-numero', 'etiqueta' => t('campo.numero_documento'), 'atributos' => ['data-copia' => 'numero_documento', 'autocapitalize' => 'characters', 'autocomplete' => 'off', 'required' => true]]) ?>
      </div>
      <?= componente('campo', ['nome' => 'nome_completo', 'etiqueta' => t('campo.nome_completo'), 'ajuda' => t('registo.nome_ajuda'), 'atributos' => ['autocomplete' => 'off', 'required' => true, 'maxlength' => 150]]) ?>
      <div class="grid gap-5 sm:grid-cols-2">
        <?= componente('campo', ['nome' => 'data_nascimento', 'etiqueta' => t('campo.data_nascimento'), 'tipo' => 'date', 'atributos' => ['autocomplete' => 'off', 'required' => true]]) ?>
        <?= componente('campo', ['nome' => 'telemovel', 'etiqueta' => t('campo.telemovel'), 'tipo' => 'tel', 'ajuda' => t('registo.telemovel_ajuda'), 'atributos' => ['autocomplete' => 'off', 'inputmode' => 'tel', 'required' => true]]) ?>
      </div>
      <?= componente('campo', ['nome' => 'email', 'etiqueta' => t('nova.email'), 'tipo' => 'email', 'ajuda' => t('nova.email_ajuda'), 'atributos' => ['autocomplete' => 'off', 'maxlength' => 150]]) ?>
      <?= componente('caixa', ['nome' => 'aceita_termos', 'html' => t('nova.termos', ['termos' => $ligacao('legal', 'registo.termos_nome'), 'privacidade' => $ligacao('privacidade', 'rodape.privacidade')])]) ?>
      <div class="space-y-3">
        <?= componente('enviar', ['texto' => t('nova.criar')]) ?>
        <?= componente('button', ['texto' => t('nova.voltar'), 'variante' => 'outline', 'href' => url("admin/agenda/nova?posto_id={$posto}")]) ?>
      </div>
    </form>
  </section>
</div>
