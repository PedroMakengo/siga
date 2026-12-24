<?php
/**
 * Parâmetros globais por assunto, com uma linha de tempo que muda enquanto se escreve (js/admin/configuracoes.js).
 *
 * @var array<string, array<string, mixed>> $parametros por chave
 * @var array<string, list<array{posto_id: int, nome: string, valor: string}>> $proprios postos com outro valor, por chave
 */
$grupos = [
    'marcar' => ['antecedencia_max_dias' => 'dias', 'antecedencia_min_horas' => 'horas', 'reserva_temporaria_min' => 'minutos'],
    'mudar' => ['cancelamento_min_horas' => 'horas', 'max_reagendamentos' => 'vezes'],
    'dia' => ['lembrete_horas_antes' => 'horas', 'checkin_antecedencia_min' => 'minutos', 'tolerancia_atraso_min' => 'minutos'],
    'faltas' => ['faltas_limite' => 'faltas', 'faltas_janela_dias' => 'dias', 'suspensao_dias' => 'dias'],
    'dados' => ['retencao_meses' => 'meses'],
];
// Minutos por unidade, a contar da hora marcada. O calendário abre por dias inteiros, sem hora.
$momentos = [
    'antecedencia_max_dias' => -1440, 'antecedencia_min_horas' => -60, 'lembrete_horas_antes' => -60,
    'cancelamento_min_horas' => -60, 'checkin_antecedencia_min' => -1, 'marcacao' => 0, 'tolerancia_atraso_min' => 1,
];
?>
<div class="utente">
  <form id="form-configuracoes" class="quadro config" data-api="admin/parametros" data-metodo="PUT" data-aviso="<?= e(t('admin.guardado')) ?>" data-uma="<?= e(t('perfis.uma_alteracao')) ?>" data-varias="<?= e(t('perfis.alteracoes')) ?>" novalidate>
    <p class="perfis-nota" id="config-topo" tabindex="-1"><?= e(t('parametro.ajuda')) ?></p>
<?php foreach ($grupos as $grupo => $chaves): ?>
    <section aria-labelledby="grupo-<?= $grupo ?>">
      <h2 id="grupo-<?= $grupo ?>"><?= e(t("parametro.grupo_{$grupo}")) ?></h2>
<?php foreach ($chaves as $chave => $unidade): $p = $parametros[$chave]; $id = "campo-{$chave}"; $outros = $proprios[$chave] ?? []; ?>
      <div class="config-linha" data-campo="<?= $chave ?>">
        <div>
          <label for="<?= $id ?>"><?= e(t("parametro.{$chave}_nome")) ?></label>
          <p id="<?= $id ?>-ajuda"><?= e(t("parametro.{$chave}_ajuda")) ?></p>
          <div role="alert" id="<?= $id ?>-erro" data-erro></div>
<?php if ($outros !== []): ?>
          <button type="button" class="config-postos" popovertarget="postos-<?= $chave ?>"><?= icone('building-2') ?><?= e(t(count($outros) === 1 ? 'parametro.outro_posto' : 'parametro.outros_postos', ['n' => count($outros)])) ?></button>
          <div id="postos-<?= $chave ?>" class="agenda-menu" data-esquerda popover>
<?php foreach ($outros as $posto): ?>
            <a href="<?= e(url("admin/postos/{$posto['posto_id']}/parametros")) ?>"><?= e($posto['nome']) ?><strong><?= e($posto['valor']) ?></strong></a>
<?php endforeach ?>
          </div>
<?php endif ?>
        </div>
        <button type="button" class="btn" data-variant="ghost" data-size="icon" data-repor="<?= $p['omissao'] ?>" hidden title="<?= e(t('parametro.repor', ['valor' => $p['omissao']])) ?>" aria-label="<?= e(t("parametro.{$chave}_nome") . ': ' . t('parametro.repor', ['valor' => $p['omissao']])) ?>"><?= icone('history') ?></button>
        <span class="config-valor"><input class="input" type="number" inputmode="numeric" id="<?= $id ?>" name="<?= $chave ?>" value="<?= e($p['valor']) ?>" min="<?= $p['minimo'] ?>" max="<?= $p['maximo'] ?>" required title="<?= e(t('parametro.limites', ['minimo' => $p['minimo'], 'maximo' => $p['maximo']])) ?>" aria-describedby="<?= $id ?>-unidade <?= $id ?>-ajuda <?= $id ?>-erro"><span id="<?= $id ?>-unidade"><?= e(t("parametro.unidade_{$unidade}")) ?></span></span>
      </div>
<?php endforeach ?>
    </section>
<?php endforeach ?>
    <div class="perfis-guardar" data-guardar hidden>
      <p role="status" data-alteracoes></p>
      <button type="reset" class="btn" data-variant="outline"><?= e(t('perfis.anular')) ?></button>
      <button type="submit" class="btn"><?= e(t('admin.guardar')) ?></button>
    </div>
  </form>
  <div class="servico-lado">
    <section class="quadro" aria-labelledby="titulo-pratica">
      <h2 id="titulo-pratica"><?= e(t('parametro.pratica')) ?></h2>
      <p class="equipa-nota"><?= e(t('parametro.pratica_ajuda')) ?></p>
      <ol class="config-tempo" data-dias="<?= e(t('parametro.dias_antes')) ?>" data-vespera="<?= e(t('parametro.vespera')) ?>">
<?php foreach ($momentos as $chave => $minutos): ?>
        <li data-chave="<?= $chave ?>" data-minutos="<?= $minutos ?>"><time></time><span><?= e(t("parametro.momento_{$chave}")) ?></span></li>
<?php endforeach ?>
      </ol>
      <p class="config-faltas" data-frase="<?= e(t('parametro.frase_faltas')) ?>"></p>
    </section>
  </div>
</div>
<?= componente('confirmar', ['id' => 'confirmar-retencao', 'titulo' => t('parametro.retencao_titulo'), 'texto' => t('parametro.retencao_texto'), 'confirmar' => t('admin.guardar'), 'voltar' => t('admin.cancelar')]) ?>
<script type="module" src="<?= e(asset('js/admin/configuracoes.js')) ?>"></script>
