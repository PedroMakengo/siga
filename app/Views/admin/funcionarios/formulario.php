<?php
/**
 * @var array<string, mixed>|null $f null = funcionário novo
 * @var bool $criado acabou de ser criado
 * @var bool $proprio
 * @var array<int, array<string, mixed>> $perfis os que se podem atribuir
 * @var array<int, string> $postos
 * @var array<int, list<array<string, mixed>>> $balcoes por posto
 */
$editar = $f === null || $f['pode_gerir'];
$activo = $f === null || (int) $f['activo'] === 1;
$campo = static fn (string $nome, string $etiqueta, array $mais = []): string => componente('campo', $mais + ['nome' => $nome, 'etiqueta' => t($etiqueta), 'valor' => $f[$nome] ?? null]);
$opcoes = $editar ? $perfis : [['id' => $f['perfil_id'], 'nome' => $f['perfil'], 'ambito' => $f['ambito']]];
$meus = $f['postos'] ?? (count($postos) === 1 ? [array_key_first($postos)] : []);
// Os postos onde já trabalha aparecem primeiro.
$ordenados = array_intersect_key($postos, array_flip($meus)) + $postos;
$quando = static fn (?string $d): string => $d === null ? t('utente.nunca') : date('d/m/Y H:i', (int) strtotime($d));
$api = $f === null ? 'admin/funcionarios' : 'admin/funcionarios/' . (int) $f['id'];
?>
<a class="gestao-voltar" href="<?= e(url('admin/funcionarios')) ?>"><?= icone('chevron-left') ?><?= e(t('admin.funcionarios')) ?></a>
<div class="utente">
  <div>
<?php if ($criado): ?>
    <?= componente('alert', ['titulo' => t('funcionario.criado', ['email' => $f['email']]), 'texto' => t('funcionario.criado_texto'), 'tipo' => 'sucesso']) ?>
<?php endif ?>
<?php if (!$activo): ?>
    <section class="inicio-avisos utente-aviso" aria-label="<?= e(t('admin.estado')) ?>">
      <div>
        <p><strong><?= e(t('funcionario.esta_inactiva')) ?></strong> <?= e(t('funcionario.inactiva_texto')) ?></p>
<?php if ($editar): ?>
        <form data-api="<?= $api ?>/activar" data-recarregar><?= componente('button', ['texto' => t('admin.activar'), 'tamanho' => 'sm', 'variante' => 'outline', 'atributos' => ['type' => 'submit']]) ?></form>
<?php endif ?>
      </div>
    </section>
<?php endif ?>
<?php if ($f !== null): ?>
    <section class="quadro">
      <div class="utente-topo">
        <?= componente('iniciais', ['nome' => $f['nome']]) ?>
        <div><h2><?= e($f['nome']) ?></h2><p class="equipa-perfil"><?= componente('activo', ['activo' => $activo]) ?><?= e($f['perfil']) ?></p></div>
<?php if ($editar && $activo): ?>
        <button type="button" class="btn" data-variant="outline" data-size="icon" popovertarget="menu-funcionario" aria-label="<?= e(t('agenda.mais', ['codigo' => $f['nome']])) ?>"><?= icone('ellipsis-vertical') ?></button>
        <div id="menu-funcionario" class="agenda-menu" popover>
          <form data-api="<?= $api ?>/repor-acesso" data-confirmar="repor-acesso" data-aviso="<?= e(t('funcionario.reposto', ['email' => $f['email']])) ?>"><button type="submit"><?= icone('key-round') ?><?= e(t('funcionario.repor')) ?></button></form>
          <form data-api="<?= $api ?>/desactivar" data-confirmar="desactivar" data-recarregar><button type="submit" data-perigo><?= icone('ban') ?><?= e(t('funcionario.desactivar')) ?></button></form>
        </div>
<?php endif ?>
      </div>
<?php if (!$editar): ?>
      <p class="balcao-nota"><?= e(t($proprio ? 'funcionario.o_proprio' : 'funcionario.sem_poder')) ?></p>
<?php endif ?>
    </section>
<?php endif ?>
    <form id="form-funcionario" class="quadro equipa-form" novalidate data-api="<?= $api ?>"<?= $f === null ? '' : ' data-metodo="PUT" data-aviso="' . e(t('admin.guardado')) . '"' ?>>
      <fieldset<?= $editar ? '' : ' disabled' ?>>
        <section class="equipa-seccao">
          <h2><?= e(t('funcionario.dados')) ?></h2>
          <div class="equipa-campos">
            <?= $campo('nome', 'campo.nome_completo', ['atributos' => ['required' => true, 'maxlength' => 150, 'autocomplete' => 'off']]) ?>
            <?= $campo('email', 'campo.email', ['tipo' => 'email', 'ajuda' => t('funcionario.email_ajuda'), 'atributos' => ['required' => true, 'maxlength' => 150, 'autocomplete' => 'off']]) ?>
            <?= $campo('telemovel', 'funcionario.telemovel', ['tipo' => 'tel', 'atributos' => ['autocomplete' => 'off']]) ?>
            <?= $campo('numero_mecanografico', 'funcionario.numero', ['atributos' => ['maxlength' => 30]]) ?>
          </div>
        </section>
        <div class="equipa-seccao" data-campo="perfil_id" role="radiogroup" aria-labelledby="titulo-perfil">
          <h2 id="titulo-perfil"><?= e(t('funcionario.perfil')) ?></h2>
          <div class="equipa-perfis">
<?php foreach ($opcoes as $p): ?>
            <label><input type="radio" class="input" name="perfil_id" value="<?= (int) $p['id'] ?>" data-ambito="<?= e($p['ambito']) ?>"<?= (int) $p['id'] === (int) ($f['perfil_id'] ?? 0) ? ' checked' : '' ?>><span><?= e($p['nome']) ?><small><?= e(t("perfis.ambito_{$p['ambito']}")) ?></small></span></label>
<?php endforeach ?>
          </div>
          <div role="alert" data-erro class="equipa-erro"></div>
          <p class="equipa-nota" data-global hidden><?= e(t('funcionario.global')) ?></p>
        </div>
        <section class="equipa-seccao" data-lugares>
          <div class="equipa-lugares-topo">
            <div><h2 id="titulo-lugares"><?= e(t('funcionario.onde')) ?></h2><p class="equipa-nota"><?= e(t('funcionario.balcoes_ajuda')) ?></p></div>
<?php if ($editar && count($postos) > 8): ?>
            <div class="agenda-pesquisa"><?= icone('search') ?><input type="search" class="input" data-procurar autocomplete="off" aria-label="<?= e(t('funcionario.procurar_posto')) ?>" placeholder="<?= e(t('funcionario.procurar_posto')) ?>"></div>
<?php endif ?>
          </div>
          <div data-campo="postos" role="group" aria-labelledby="titulo-lugares">
            <ul class="equipa-lugares">
<?php foreach ($ordenados as $id => $nome): ?>
              <li>
                <label><input type="checkbox" class="input" name="postos[]" value="<?= $id ?>"<?= in_array($id, $meus, true) ? ' checked' : '' ?>><span><?= e($nome) ?></span></label>
<?php if (($balcoes[$id] ?? []) !== []): ?>
                <div class="equipa-balcoes" role="group" aria-label="<?= e(t('funcionario.balcoes') . ': ' . $nome) ?>">
<?php foreach ($balcoes[$id] as $b): ?>
                  <label><input type="checkbox" name="balcoes[]" value="<?= (int) $b['id'] ?>"<?= in_array((int) $b['id'], $f['balcoes'] ?? [], true) ? ' checked' : '' ?>><span><?= e(t('balcao.numero_n', ['n' => $b['numero']])) ?></span></label>
<?php endforeach ?>
                </div>
<?php endif ?>
              </li>
<?php endforeach ?>
            </ul>
            <p class="fila-vazia" data-nenhum hidden><?= e(t('funcionario.nenhum_posto')) ?></p>
            <div role="alert" data-erro class="equipa-erro"></div>
          </div>
        </section>
<?php if ($editar): ?>
        <div class="equipa-enviar"><?= componente('enviar', ['texto' => t($f === null ? 'funcionario.criar' : 'admin.guardar')]) ?></div>
<?php endif ?>
      </fieldset>
    </form>
  </div>
  <section class="quadro" aria-labelledby="titulo-acesso">
    <h2 id="titulo-acesso"><?= e(t('funcionario.acesso')) ?></h2>
<?php if ($f === null): ?>
    <p class="quadro-nota"><?= e(t('funcionario.senha_por_email')) ?></p>
<?php else: ?>
    <dl class="utente-dados">
      <div><dt><?= e(t('utente.ultimo_login')) ?></dt><dd><?= e($quando($f['ultimo_login_em'])) ?></dd></div>
      <div><dt><?= e(t('campo.senha')) ?></dt><dd><?= e(t((int) $f['deve_mudar_senha'] === 1 ? 'funcionario.senha_por_mudar' : 'funcionario.senha_propria')) ?></dd></div>
      <div><dt><?= e(t('funcionario.segundo_passo')) ?></dt><dd><?= e(t((int) $f['tem_dois_fatores'] === 1 ? 'funcionario.ligado' : 'funcionario.desligado')) ?></dd></div>
      <div><dt><?= e(t('utente.conta_desde')) ?></dt><dd><?= e(date('d/m/Y', (int) strtotime($f['criado_em']))) ?></dd></div>
    </dl>
<?php if ($editar && $activo): ?>
    <p class="quadro-nota"><?= e(t('funcionario.repor_ajuda')) ?></p>
<?php endif ?>
<?php endif ?>
  </section>
</div>
<?php if ($f !== null && $editar && $activo): ?>
<?= componente('confirmar', ['id' => 'repor-acesso', 'titulo' => t('funcionario.repor_titulo', ['nome' => $f['nome']]), 'texto' => t('funcionario.repor_texto', ['email' => $f['email']]), 'confirmar' => t('funcionario.repor'), 'voltar' => t('admin.cancelar'), 'variante' => 'primary']) ?>
<?= componente('confirmar', ['id' => 'desactivar', 'titulo' => t('funcionario.desactivar_titulo', ['nome' => $f['nome']]), 'texto' => t('funcionario.desactivar_texto'), 'confirmar' => t('admin.desactivar'), 'voltar' => t('admin.cancelar')]) ?>
<?php endif ?>
<script type="module" src="<?= e(asset('js/admin/funcionario.js')) ?>"></script>
