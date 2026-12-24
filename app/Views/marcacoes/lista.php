<?php
/**
 * @var bool $proximas
 * @var App\Shared\Pagina $pagina
 * @var list<array<string, mixed>> $marcacoes
 * @var list<string> $filtros
 * @var string $estado
 */
use App\Shared\Enums\EstadoMarcacao;

$caminho = $proximas ? 'conta/marcacoes' : 'conta/marcacoes/anteriores';
$suspenso = utente_actual()['suspenso_ate'] ?? null;
?>
<h1 class="conta-titulo"><?= e(t('marcacoes.titulo')) ?></h1>
<?php if ($suspenso !== null && strtotime((string) $suspenso) > time()): ?>
<div class="aviso-linha"><?= icone('ban') ?><p><?= e(t('conta.suspensa', ['data' => date('d/m/Y', (int) strtotime((string) $suspenso))])) ?></p></div>
<?php endif ?>
<div class="conta-ferramentas">
  <?= componente('separadores', ['etiqueta' => t('marcacoes.titulo'), 'activo' => $caminho, 'itens' => ['conta/marcacoes' => t('marcacoes.proximas'), 'conta/marcacoes/anteriores' => t('marcacoes.anteriores')]]) ?>
<?php if ($filtros !== []): ?>
  <form>
    <?= componente('campo', ['nome' => 'estado', 'etiqueta' => t('admin.estado'), 'valor' => $estado, 'opcoes' => ['' => t('filtro.todas')] + array_combine($filtros, array_map(static fn (string $f): string => t("estado.{$f}"), $filtros))]) ?>
    <?= componente('button', ['texto' => t('filtro.aplicar'), 'variante' => 'outline', 'atributos' => ['type' => 'submit']]) ?>
  </form>
<?php endif ?>
</div>
<?php if ($marcacoes === []): ?>
<div class="quadro sem-marcacoes">
  <span aria-hidden="true"><?= componente('candongueiro') ?></span>
  <p><?= e(t(match (true) { $proximas => 'marcacoes.nenhuma', $estado !== '' => 'catalogo.sem_resultados', default => 'marcacoes.nenhuma_anterior' })) ?></p>
<?php if ($proximas): ?>
  <?= componente('button', ['texto' => t('nav.marcar'), 'href' => url('marcar')]) ?>
<?php endif ?>
</div>
<?php endif ?>
<ol class="percurso">
<?php foreach ($marcacoes as $m): $estadoActual = EstadoMarcacao::from($m['estado']); ?>
  <li data-surge<?= $estadoActual === EstadoMarcacao::Confirmada ? ' data-guardar="' . e(url("conta/marcacoes/{$m['id']}")) . '"' : '' ?>>
    <?= componente('dia-bloco', ['data' => $m['data']]) ?>
    <article class="quadro">
      <div class="percurso-texto">
        <div class="percurso-titulo"><h2><a href="<?= e(url("conta/marcacoes/{$m['id']}")) ?>"><?= e($m['servico']) ?></a></h2><?= componente('estado-marcacao', ['estado' => $estadoActual]) ?></div>
        <p class="percurso-hora"><?= icone('clock') ?><?= e(substr($m['hora'], 0, 5)) ?></p>
        <?php if (($m['dependente_id'] ?? null) !== null): ?><p><?= icone('user') ?><?= e(t('dependentes.para', ['nome' => $m['nome_snapshot']])) ?></p><?php endif ?>
        <p><?= icone('map-pin') ?><?= e($m['posto']) ?></p>
        <p><?= icone('ticket') ?><?= e($m['codigo']) ?></p>
      </div>
      <div class="percurso-accoes">
<?php if ($estadoActual === EstadoMarcacao::Reservada): ?>
        <?= componente('button', ['texto' => t('marcacoes.continuar'), 'href' => url('marcar') . "?marcacao={$m['id']}"]) ?>
<?php else: ?>
        <div class="flex flex-wrap gap-2">
          <?= componente('button', ['texto' => t($estadoActual === EstadoMarcacao::Confirmada ? 'marcacoes.ver_codigo' : 'marcacoes.ver'), 'icone' => $estadoActual === EstadoMarcacao::Confirmada ? 'qr-code' : null, 'href' => url("conta/marcacoes/{$m['id']}"), 'variante' => $proximas ? 'primary' : 'outline']) ?>
<?php if ($estadoActual === EstadoMarcacao::Confirmada): ?>
          <?= componente('button', ['texto' => t('marcacao.pdf'), 'icone' => 'download', 'href' => url("marcacoes/{$m['id']}/comprovativo.pdf"), 'variante' => 'outline']) ?>
<?php endif ?>
        </div>
<?php endif ?>
<?php if ($proximas): ?>
        <?= componente('marcacao-accoes', ['m' => $m]) ?>
<?php endif ?>
      </div>
    </article>
  </li>
<?php endforeach ?>
</ol>
<?php if ($pagina->ultima() > 1): ?>
<?= componente('paginacao', ['pagina' => $pagina, 'caminho' => $caminho, 'filtros' => ['estado' => $estado]]) ?>
<?php endif ?>
<?= componente('cancelar-marcacao') ?>
