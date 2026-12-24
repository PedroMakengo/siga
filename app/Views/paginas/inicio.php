<?php
/**
 * @var array<string, list<array<string, mixed>>> $categorias serviços por categoria
 * @var list<array<string, mixed>> $servicos alguns de cada tipo
 * @var array<string, int> $tipos tipo => quantos estabelecimentos
 * @var array<string, string> $icones por categoria
 * @var list<array<string, mixed>> $postos
 * @var array<string, int> $provincias nome e número de postos
 * @var array<string, int> $p parâmetros em vigor
 */
$configuracao = require dirname(__DIR__, 3) . '/config/tipos.php';
?>
<section class="capa" data-capa>
  <div class="capa-fundo" data-paralaxe="0.18"><?= componente('foto', ['nome' => 'luanda', 'larguras' => [1000, 2000], 'alt' => '', 'urgente' => true]) ?></div>
  <div class="contentor-largo capa-grelha">
    <div class="capa-texto">
      <h1 class="capa-titulo"><?php foreach (explode(' ', t('inicio.titulo')) as $palavra): ?><span class="palavra"><span><?= e($palavra) ?></span></span> <?php endforeach ?></h1>
      <p class="capa-resumo"><?= e(t('inicio.texto')) ?></p>
    </div>
    <div class="bilhete-caixa" aria-hidden="true">
      <div class="bilhete" data-bilhete>
        <?= componente('foto', ['nome' => 'telemovel', 'larguras' => [900, 1600], 'alt' => '', 'urgente' => true, 'tamanhos' => '(min-width: 64rem) 60vw, 100vw']) ?>
        <div class="bilhete-topo"><span><?= e(t('inicio.senha_exemplo')) ?></span><strong>F003</strong></div>
        <div class="bilhete-base">
          <p data-fase><?= e(t('inicio.faltam', ['n' => 2])) ?></p>
          <p data-fase><?= e(t('inicio.falta_uma')) ?></p>
          <p data-fase class="vez"><?= e(t('inicio.senha_vez')) ?><small><?= e(t('balcao.numero_n', ['n' => 1])) ?></small></p>
        </div>
      </div>
    </div>
<?php if ($categorias !== []): ?>
    <form class="capa-procura" action="<?= e(url('marcar')) ?>">
      <div>
        <label for="campo-servico"><?= e(t('inicio.que_servico')) ?></label>
        <select class="select" id="campo-servico" name="servico">
          <option value=""><?= e(t('inicio.qualquer_servico')) ?></option>
<?php foreach ($categorias as $categoria => $lista): ?>
          <optgroup label="<?= e($categoria) ?>">
<?php foreach ($lista as $s): ?>
            <option value="<?= (int) $s['id'] ?>"><?= e($s['nome']) ?></option>
<?php endforeach ?>
          </optgroup>
<?php endforeach ?>
        </select>
      </div>
      <div>
        <label for="campo-provincia"><?= e(t('inicio.que_provincia')) ?></label>
        <select class="select" id="campo-provincia" name="provincia">
          <option value=""><?= e(t('filtro.todas')) ?></option>
<?php foreach (array_keys($provincias) as $provincia): ?>
          <option><?= e($provincia) ?></option>
<?php endforeach ?>
        </select>
      </div>
      <button type="submit" class="btn"><?= e(t('inicio.procurar')) ?><?= icone('arrow-right') ?></button>
    </form>
<?php endif ?>
  </div>
</section>

<section class="oque" aria-label="<?= e(t('inicio.oque')) ?>">
  <div class="contentor-largo">
    <p class="oque-texto" data-acende><?php
      $fotos = ['{1}' => ['vermelho', [600]], '{2}' => ['duas', [600]], '{3}' => ['secretaria', [600]]];
      foreach (explode(' ', t('inicio.oque_texto')) as $palavra) {
          echo isset($fotos[$palavra])
              ? '<span class="oque-foto">' . componente('foto', ['nome' => $fotos[$palavra][0], 'larguras' => $fotos[$palavra][1], 'alt' => '', 'tamanhos' => '12rem']) . '</span> '
              : '<span>' . e($palavra) . '</span> ';
      }
    ?></p>
  </div>
</section>

<?= componente('inicio-passos') ?>
<?= componente('demonstracao') ?>

<?php if ($servicos !== []): ?>
<section class="explora" aria-labelledby="tratar" data-explora>
  <div class="contentor-largo">
    <div class="explora-topo" data-surge>
      <h2 id="tratar" class="titulo-grande"><?= e(t('inicio.tratar')) ?></h2>
      <a class="ligacao-seta" href="<?= e(url('servicos')) ?>"><?= e(t('inicio.ver_servicos')) ?><?= icone('arrow-right') ?></a>
    </div>
    <?= componente('filtro-tipos', ['tipos' => $tipos, 'tipo' => null, 'caminho' => 'servicos', 'ancora' => '#resultados']) ?>
    <div class="explora-grelha">
      <ul class="explora-lista">
<?php foreach ($servicos as $i => $s): ?>
        <li><a href="<?= e(url("servicos/{$s['slug']}")) ?>" data-servico="<?= $i ?>"<?= $i === 0 ? ' data-escolhido' : '' ?>><?= icone($icones[$s['categoria']] ?? $configuracao[$s['tipo']]['icone']) ?><span><?= e($s['nome']) ?></span><?= icone('arrow-right') ?></a></li>
<?php endforeach ?>
      </ul>
      <div class="explora-ficha">
<?php foreach ($servicos as $i => $s): ?>
        <article data-ficha="<?= $i ?>"<?= $i === 0 ? '' : ' hidden' ?>>
          <p class="explora-categoria"><?= e(t("tipo.{$s['tipo']}") . ' · ' . $s['categoria']) ?></p>
          <h3><?= e($s['nome']) ?></h3>
          <p class="explora-tempo"><strong><?= (int) $s['duracao_min'] ?></strong> <?= e(t('inicio.minutos_balcao')) ?></p>
<?php if ($s['documentos_necessarios'] !== []): ?>
          <p class="explora-leve"><?= e(t('inicio.leve')) ?></p>
          <ul><?php foreach (array_slice($s['documentos_necessarios'], 0, 5) as $documento): ?><li><?= icone('check') ?><?= e($documento) ?></li><?php endforeach ?></ul>
<?php endif ?>
          <a class="btn" href="<?= e(url('marcar') . '?servico=' . (int) $s['id']) ?>"><?= e(t('nav.marcar')) ?><span class="sr-only">: <?= e($s['nome']) ?></span><?= icone('arrow-right') ?></a>
        </article>
<?php endforeach ?>
      </div>
    </div>
  </div>
</section>
<?php endif ?>

<?php if ($postos !== []): ?>
<section class="onde" aria-labelledby="postos" data-onde>
  <div class="contentor-largo onde-grelha">
    <div class="mapa-caixa">
      <?= componente('mapa-angola', ['provincias' => $provincias]) ?>
      <button type="button" class="mapa-parar" data-parar aria-pressed="false" aria-label="<?= e(t('inicio.parar_mapa')) ?>" hidden><?= icone('pause') ?><?= icone('play') ?></button>
    </div>
    <div class="min-w-0" data-surge>
      <h2 id="postos" class="titulo-grande"><?= e(t('inicio.postos')) ?></h2>
      <p class="texto-grande"><?= e(t('inicio.postos_texto')) ?></p>
      <?= componente('lista-postos', ['postos' => App\Modules\Catalogo\Repositories\CatalogoRepository::variados($postos, 4)]) ?>
      <a class="ligacao-seta mt-6" href="<?= e(url('postos')) ?>"><?= e(t('inicio.ver_postos')) ?><?= icone('arrow-right') ?></a>
    </div>
  </div>
</section>
<?php endif ?>

<?= componente('historia', ['p' => $p]) ?>

<section class="remate">
  <div class="remate-foto" data-paralaxe="0.12"><?= componente('foto', ['nome' => 'marginal', 'larguras' => [1000, 2000], 'alt' => '']) ?></div>
  <div class="contentor-largo remate-texto" data-surge>
    <h2 class="capa-titulo"><?= e(t('inicio.fecho')) ?></h2>
    <a class="btn" href="<?= e(url('marcar')) ?>"><?= e(t('nav.marcar')) ?><?= icone('arrow-right') ?></a>
  </div>
</section>
<script type="module" src="<?= e(asset('js/site/inicio.js')) ?>"></script>
