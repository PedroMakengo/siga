<?php use App\Shared\Enums\EstadoMarcacao; ?>
<div class="contentor space-y-12 py-10">
  <h1 class="text-2xl font-semibold">Componentes</h1>

  <section class="space-y-3">
    <h2 class="text-lg font-medium">Botões</h2>
    <div class="flex flex-wrap gap-2">
<?php foreach (['primary', 'secondary', 'outline', 'ghost', 'link', 'destructive'] as $variante): ?>
      <?= componente('button', ['texto' => ucfirst($variante), 'variante' => $variante]) ?>
<?php endforeach ?>
      <?= componente('button', ['texto' => 'Desactivado', 'atributos' => ['disabled' => true]]) ?>
    </div>
  </section>

  <section class="space-y-3">
    <h2 class="text-lg font-medium">Estados da marcação</h2>
    <div class="flex flex-wrap gap-2">
<?php foreach (EstadoMarcacao::cases() as $estado): ?>
      <?= componente('estado-marcacao', ['estado' => $estado]) ?>
<?php endforeach ?>
    </div>
  </section>

  <section class="space-y-3">
    <h2 class="text-lg font-medium">Passos</h2>
    <?= componente('passos', ['numero' => 3]) ?>
  </section>

  <section class="space-y-3">
    <h2 class="text-lg font-medium">Avisos</h2>
<?php foreach (['info' => 'Informação', 'aviso' => 'Aviso', 'erro' => 'Erro', 'sucesso' => 'Sucesso'] as $tipo => $titulo): ?>
    <?= componente('alert', ['tipo' => $tipo, 'titulo' => $titulo, 'texto' => 'Texto de exemplo.']) ?>
<?php endforeach ?>
  </section>

  <section class="space-y-3">
    <h2 class="text-lg font-medium">Campos</h2>
    <form class="grid max-w-xl gap-5">
      <?= componente('campo', ['nome' => 'nome', 'etiqueta' => 'Nome completo', 'ajuda' => 'Como está no documento.']) ?>
      <?= componente('campo', ['nome' => 'tipo', 'etiqueta' => 'Tipo de documento', 'opcoes' => ['BI' => 'BI', 'PASSAPORTE' => 'Passaporte']]) ?>
      <?= componente('campo', ['nome' => 'email', 'etiqueta' => 'Email', 'tipo' => 'email', 'valor' => 'nome@', 'erro' => t('validacao.email')]) ?>
      <label class="flex items-center gap-2 text-sm"><input type="checkbox" class="input"> Li a lista de documentos</label>
    </form>
  </section>

  <section class="space-y-3">
    <h2 class="text-lg font-medium">Tabela</h2>
    <div class="table-container"><table class="table">
      <thead><tr><th scope="col">Hora</th><th scope="col">Código</th><th scope="col">Estado</th></tr></thead>
      <tbody><tr><td>09:30</td><td>LDA01-2612-7F3K</td><td><?= componente('estado-marcacao', ['estado' => EstadoMarcacao::Confirmada]) ?></td></tr></tbody>
    </table></div>
  </section>

  <section class="space-y-3">
    <h2 class="text-lg font-medium">Diálogo e notificação</h2>
    <div class="flex gap-2">
      <?= componente('button', ['texto' => 'Abrir diálogo', 'variante' => 'outline', 'atributos' => ['data-abrir' => 'exemplo-dialogo']]) ?>
      <?= componente('button', ['texto' => 'Mostrar notificação', 'variante' => 'outline', 'atributos' => ['data-notificar' => 'Alterações guardadas']]) ?>
    </div>
    <?= componente('confirmar', [
        'id' => 'exemplo-dialogo',
        'titulo' => 'Cancelar esta marcação?',
        'texto' => 'A vaga ficará disponível para outra pessoa.',
        'confirmar' => 'Cancelar marcação',
        'voltar' => 'Manter marcação',
    ]) ?>
  </section>
</div>
