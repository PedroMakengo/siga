<?php
/**
 * Dados de um serviço, com uma amostra que muda enquanto se escreve (js/admin/servico.js).
 *
 * @var array<string, mixed>|null $servico null = serviço novo
 * @var array<int, string> $categorias
 * @var list<int> $deSaude categorias que se podem marcar com médico
 * @var array<int, string> $postos onde se presta
 */
$campo = static fn (string $nome, array $mais = []): string => componente('campo', $mais + ['nome' => $nome, 'etiqueta' => t("campo.{$nome}"), 'valor' => $servico[$nome] ?? null]);
$numero = static fn (string $nome, int $omissao, int $min, int $max): string => $campo($nome, [
    'tipo' => 'number', 'valor' => $servico[$nome] ?? $omissao, 'ajuda' => t("servico.{$nome}_ajuda"), 'atributos' => ['min' => $min, 'max' => $max, 'required' => true],
]);
$documento = static fn (string $texto = ''): string => '
  <li>
    <input class="input" name="documentos[]" maxlength="200" value="' . e($texto) . '" aria-label="' . e(t('servico.documento')) . '">
    <button type="button" class="btn" data-variant="ghost" data-size="icon" data-subir title="' . e(t('servico.documento_subir')) . '" aria-label="' . e(t('servico.documento_subir')) . '">' . icone('arrow-up') . '</button>
    <button type="button" class="btn" data-variant="ghost" data-size="icon" data-remover title="' . e(t('servico.documento_remover')) . '" aria-label="' . e(t('servico.documento_remover')) . '">' . icone('x') . '</button>
  </li>';
$activo = (int) ($servico['activo'] ?? 1) === 1;
$api = $servico === null ? 'admin/servicos' : 'admin/servicos/' . (int) $servico['id'];
?>
<a class="gestao-voltar" href="<?= e(url('admin/servicos')) ?>"><?= icone('chevron-left') ?><?= e(t('admin.servicos')) ?></a>
<?php if ($categorias === []): ?>
<section class="quadro">
  <p class="fila-vazia"><?= e(t('servico.sem_categorias')) ?></p>
  <p class="text-center"><?= componente('button', ['texto' => t('categoria.titulo'), 'href' => url('admin/categorias')]) ?></p>
</section>
<?php else: ?>
<div class="utente">
  <div>
<?php if ($servico !== null): ?>
    <section class="quadro">
      <div class="utente-topo">
        <span class="relatorio-icone servico-letra"><?= e($servico['letra_senha']) ?></span>
        <div><h2><?= e($servico['nome']) ?></h2><p class="equipa-perfil"><?= componente('activo', ['activo' => $activo, 'de' => 'servico']) ?><?= e($servico['codigo'] . ' · ' . ($categorias[(int) $servico['categoria_id']] ?? '')) ?></p></div>
<?php if ($activo): ?>
        <a class="btn" data-variant="outline" data-size="icon" href="<?= e(url('servicos/' . strtolower($servico['codigo']))) ?>" target="_blank" rel="noopener" title="<?= e(t('posto.ver_portal')) ?>" aria-label="<?= e(t('posto.ver_portal')) ?>"><?= icone('eye') ?></a>
        <button type="button" class="btn" data-variant="outline" data-size="icon" popovertarget="menu-servico" aria-label="<?= e(t('agenda.mais', ['codigo' => $servico['nome']])) ?>"><?= icone('ellipsis-vertical') ?></button>
        <div id="menu-servico" class="agenda-menu" popover>
          <form data-api="<?= $api ?>/desactivar" data-confirmar="confirmar-servico" data-recarregar><button type="submit" data-perigo><?= icone('ban') ?><?= e(t('servico.desactivar')) ?></button></form>
        </div>
<?php endif ?>
      </div>
    </section>
<?php if (!$activo): ?>
    <section class="inicio-avisos utente-aviso" aria-label="<?= e(t('admin.estado')) ?>">
      <div>
        <p><strong><?= e(t('servico.esta_inactivo')) ?></strong> <?= e(t('servico.inactivo_texto')) ?></p>
        <form data-api="<?= $api ?>/activar" data-recarregar><?= componente('button', ['texto' => t('servico.activar'), 'tamanho' => 'sm', 'variante' => 'outline', 'atributos' => ['type' => 'submit']]) ?></form>
      </div>
    </section>
<?php endif ?>
<?php endif ?>
    <form id="form-servico" class="quadro" novalidate data-api="<?= $api ?>"<?= $servico === null ? '' : ' data-metodo="PUT" data-aviso="' . e(t('admin.guardado')) . '"' ?>>
      <section class="equipa-seccao">
        <h2><?= e(t('posto.identificacao')) ?></h2>
        <div class="equipa-campos">
          <div class="posto-largo"><?= $campo('nome', ['atributos' => ['required' => true, 'maxlength' => 150]]) ?></div>
          <?= $campo('categoria_id', ['opcoes' => $categorias]) ?>
          <?= $campo('codigo', ['etiqueta' => t('campo.codigo_curto'), 'ajuda' => t('servico.codigo_ajuda'), 'atributos' => ['required' => true, 'maxlength' => 20, 'autocapitalize' => 'characters']]) ?>
          <?= $campo('letra_senha', ['ajuda' => t('servico.letra_ajuda'), 'atributos' => ['required' => true, 'maxlength' => 1, 'autocapitalize' => 'characters', 'autocomplete' => 'off']]) ?>
          <?= $campo('custo_indicativo', ['valor' => isset($servico['custo_indicativo']) ? number_format((float) $servico['custo_indicativo'], 2, ',', '') : null, 'ajuda' => t('servico.custo_ajuda'), 'atributos' => ['inputmode' => 'decimal', 'autocomplete' => 'off']]) ?>
          <div class="posto-largo"><?= $campo('descricao', ['linhas' => 3]) ?></div>
        </div>
      </section>
      <section class="equipa-seccao" data-campo="documentos" aria-labelledby="titulo-documentos">
        <h2 id="titulo-documentos"><?= e(t('servico.documentos')) ?></h2>
        <p class="equipa-nota"><?= e(t('servico.documentos_ajuda')) ?></p>
        <ol id="documentos" class="servico-documentos"><?php foreach ($servico['documentos_necessarios'] ?? [] as $texto) {
            echo $documento($texto);
        } ?></ol>
        <div role="alert" data-erro class="equipa-erro"></div>
        <button type="button" id="novo-documento" class="btn mt-3 rounded-lg max-lg:min-h-11" data-variant="outline" data-size="sm"><?= icone('plus') ?><?= e(t('servico.documento_adicionar')) ?></button>
        <template id="modelo-documento"><?= $documento() ?></template>
      </section>
      <section class="equipa-seccao">
        <h2><?= e(t('servico.regras')) ?></h2>
        <div class="equipa-campos">
          <?= $numero('duracao_min', 15, 5, 480) ?>
          <?= $numero('limite_semanal', 1, 0, 50) ?>
          <?= $numero('intervalo_min_dias', 0, 0, 365) ?>
          <?= $campo('idade_minima', ['tipo' => 'number', 'ajuda' => t('servico.idade_minima_ajuda'), 'atributos' => ['min' => 0, 'max' => 120]]) ?>
        </div>
        <div class="mt-3"><?= componente('caixa', ['nome' => 'permite_walkin', 'html' => e(t('servico.permite_walkin')), 'marcada' => (int) ($servico['permite_walkin'] ?? 1) === 1]) ?></div>
        <div data-com-medico="<?= e(implode(' ', $deSaude)) ?>"<?= in_array((int) ($servico['categoria_id'] ?? array_key_first($categorias)), $deSaude, true) ? '' : ' hidden' ?>>
        <?= componente('caixa', ['nome' => 'com_profissional', 'html' => e(t('medico.servico_com_medico')), 'marcada' => (int) ($servico['com_profissional'] ?? 1) === 1]) ?>
        <p class="equipa-nota pl-7"><?= e(t('medico.servico_com_medico_ajuda')) ?></p>
        </div>
      </section>
      <div class="equipa-enviar"><?= componente('enviar', ['texto' => t($servico === null ? 'servico.criar' : 'admin.guardar')]) ?></div>
    </form>
  </div>
  <div class="servico-lado">
    <section class="quadro servico-amostra" id="amostra" aria-labelledby="titulo-amostra" hidden data-minutos="<?= e(t('servico.minutos')) ?>" data-custo="<?= e(t('servico.kz')) ?>" data-gratis="<?= e(t('servico.gratuito')) ?>" data-documentos="<?= e(t('servico.n_documentos')) ?>" data-sem-nome="<?= e(t('servico.novo')) ?>">
      <h2 id="titulo-amostra"><?= e(t('servico.amostra')) ?></h2>
      <div>
        <p data-ver="senha"></p>
        <p data-ver="nome"></p>
        <ul><li data-ver="duracao"></li><li data-ver="custo"></li><li data-ver="documentos"></li></ul>
      </div>
    </section>
<?php if ($servico !== null): ?>
    <section class="quadro" aria-labelledby="titulo-postos">
      <h2 id="titulo-postos"><?= e(t('servico.onde')) ?></h2>
<?php if ($postos === []): ?>
      <p class="quadro-vazio"><?= e(t('servico.sem_postos')) ?></p>
<?php else: ?>
      <ul class="servico-postos">
<?php foreach ($postos as $id => $nome): ?>
        <li><a href="<?= e(url("admin/postos/{$id}/servicos")) ?>"><?= e($nome) ?><?= icone('chevron-right') ?></a></li>
<?php endforeach ?>
      </ul>
<?php endif ?>
    </section>
<?php endif ?>
  </div>
</div>
<?php if ($servico !== null): ?>
<?= componente('confirmar', ['id' => 'confirmar-servico', 'titulo' => t('servico.desactivar_titulo'), 'texto' => t('servico.desactivar_texto'), 'confirmar' => t('servico.desactivar'), 'voltar' => t('admin.cancelar')]) ?>
<?php endif ?>
<script type="module" src="<?= e(asset('js/admin/servico.js')) ?>"></script>
<?php endif ?>
