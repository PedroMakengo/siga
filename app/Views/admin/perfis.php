<?php
/**
 * Um perfil de cada vez, ou todos lado a lado (?vista=comparar, só para ver).
 *
 * @var list<array<string, mixed>> $perfis
 * @var array<string, array<string, string>> $grupos grupo do menu => chave => descrição
 * @var int $aberto id do perfil aberto
 * @var bool $comparar
 * @var int $meu perfil de quem está a ver
 * @var list<string> $tenho permissões de quem está a ver
 */
use App\Modules\Admin\Services\PerfilService;

$ambitos = ['POSTO' => t('perfis.ambito_POSTO'), 'GLOBAL' => t('perfis.ambito_GLOBAL')];
$pessoas = static fn (array $p): string => t($p['funcionarios'] === 1 ? 'perfis.uma_pessoa' : 'perfis.pessoas', ['n' => $p['funcionarios']]);
$p = array_column($perfis, null, 'id')[$aberto];
$administrador = $p['nome'] === PerfilService::ADMINISTRADOR;
$fixo = $administrador || $p['id'] === $meu;
?>
<div class="agenda-topo">
  <?= componente('separadores', ['etiqueta' => t('perfis.titulo'), 'activo' => $comparar ? 'admin/perfis?vista=comparar' : 'admin/perfis', 'itens' => ['admin/perfis' => t('perfis.separador'), 'admin/perfis?vista=comparar' => t('perfis.comparar')]]) ?>
  <div class="ml-auto"><?= componente('abrir-formulario', ['dialogo' => 'form-perfil', 'api' => 'admin/perfis', 'titulo' => t('perfis.novo'), 'texto' => t('perfis.novo')]) ?></div>
</div>
<?php if ($comparar): $comparados = array_filter($perfis, static fn (array $x): bool => $x['nome'] !== PerfilService::ADMINISTRADOR); ?>
<div class="quadro mt-4">
  <div class="perfis-tabela" tabindex="0" role="region" aria-label="<?= e(t('perfis.comparar')) ?>">
    <table>
      <thead><tr><th scope="col"><?= e(t('perfis.permissao')) ?></th>
<?php foreach ($comparados as $outro): ?>
        <th scope="col"><a href="<?= e(url('admin/perfis') . "?perfil={$outro['id']}") ?>"><?= e($outro['nome']) ?></a></th>
<?php endforeach ?>
      </tr></thead>
<?php foreach ($grupos as $grupo => $permissoes): ?>
      <tbody>
        <tr><th scope="rowgroup" colspan="<?= count($comparados) + 1 ?>"><span><?= e(t("admin.grupo_{$grupo}")) ?></span></th></tr>
<?php foreach ($permissoes as $chave => $descricao): ?>
        <tr><th scope="row"><?= e($descricao) ?></th>
<?php foreach ($comparados as $outro): $tem = in_array($chave, $outro['permissoes'], true); ?>
          <td<?= $tem ? ' data-tem' : '' ?>><?= icone($tem ? 'check' : 'minus') ?><span class="sr-only"><?= e(t($tem ? 'perfis.sim' : 'perfis.nao')) ?></span></td>
<?php endforeach ?>
        </tr>
<?php endforeach ?>
      </tbody>
<?php endforeach ?>
    </table>
  </div>
  <p class="perfis-nota"><?= e(t('perfis.comparar_nota')) ?></p>
</div>
<?php else: ?>
<div class="perfis">
  <nav class="perfis-lista" aria-label="<?= e(t('perfis.separador')) ?>">
<?php foreach ($perfis as $outro): ?>
    <a href="<?= e(url('admin/perfis') . "?perfil={$outro['id']}") ?>"<?= $outro['id'] === $p['id'] ? ' aria-current="page"' : '' ?>><?= e($outro['nome']) ?><small><?= e($ambitos[$outro['ambito']] . ' · ' . $pessoas($outro)) ?></small></a>
<?php endforeach ?>
  </nav>
  <section class="quadro" aria-labelledby="nome-perfil">
    <div class="utente-topo">
      <span class="relatorio-icone"><?= icone('shield') ?></span>
      <div><h2 id="nome-perfil" tabindex="-1"><?= e($p['nome']) ?></h2><p class="equipa-perfil"><?= e($ambitos[$p['ambito']]) ?> · <?php if ($p['funcionarios'] === 0): ?><?= e($pessoas($p)) ?><?php else: ?><a href="<?= e(url('admin/funcionarios') . "?perfil_id={$p['id']}") ?>"><?= e($pessoas($p)) ?></a><?php endif ?></p></div>
<?php if (!$administrador): ?>
      <button type="button" class="btn" data-variant="outline" data-size="icon" popovertarget="menu-perfil" aria-label="<?= e(t('agenda.mais', ['codigo' => $p['nome']])) ?>"><?= icone('ellipsis-vertical') ?></button>
      <div id="menu-perfil" class="agenda-menu" popover>
        <button type="button"<?= atributos(['data-abrir' => 'form-nome', 'data-api' => "admin/perfis/{$p['id']}", 'data-metodo' => 'PUT', 'data-titulo' => t('admin.editar_nome', ['nome' => $p['nome']]), 'data-valores' => json_encode(['nome' => $p['nome']], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]) ?>><?= icone('pencil') ?><?= e(t('perfis.mudar_nome')) ?></button>
<?php if ($p['funcionarios'] === 0): ?>
        <form data-api="admin/perfis/<?= $p['id'] ?>" data-metodo="DELETE" data-confirmar="apagar-perfil" data-seguinte="<?= e(url('admin/perfis')) ?>"><button type="submit" data-perigo><?= icone('trash-2') ?><?= e(t('admin.apagar')) ?></button></form>
<?php endif ?>
      </div>
<?php endif ?>
    </div>
    <p class="perfis-nota"><?= e(t($administrador ? 'perfis.administrador_tem' : ($fixo ? 'perfis.o_seu' : 'perfis.texto'))) ?></p>
    <form id="form-permissoes" data-api="admin/perfis/permissoes" data-metodo="PUT" data-aviso="<?= e(t('admin.guardado')) ?>" data-uma="<?= e(t('perfis.uma_alteracao')) ?>" data-varias="<?= e(t('perfis.alteracoes')) ?>" novalidate>
      <input type="hidden" name="perfis[<?= $p['id'] ?>][]" value="">
<?php foreach ($grupos as $grupo => $permissoes):
    $permissoes = $p['ambito'] === 'POSTO' ? array_diff_key($permissoes, array_flip(PerfilService::SO_GLOBAIS)) : $permissoes;
    if ($permissoes === []) {
        continue;
    } ?>
      <fieldset class="perfis-grupo">
        <legend><?= e(t("admin.grupo_{$grupo}")) ?> <small data-conta><?= count(array_intersect(array_keys($permissoes), $p['permissoes'])) ?>/<?= count($permissoes) ?></small></legend>
        <div>
<?php foreach ($permissoes as $chave => $descricao): $tem = in_array($chave, $p['permissoes'], true); $falta = !$tem && !in_array($chave, $tenho, true); ?>
          <label<?= $falta && !$fixo ? ' title="' . e(t('perfis.nao_tem')) . '"' : '' ?>><input type="checkbox" class="input" name="perfis[<?= $p['id'] ?>][]" value="<?= e($chave) ?>"<?= $tem ? ' checked' : '' ?><?= $fixo || $falta ? ' disabled' : '' ?>><?= e($descricao) ?></label>
<?php endforeach ?>
        </div>
      </fieldset>
<?php endforeach ?>
<?php if ($p['ambito'] === 'POSTO'): ?>
      <p class="perfis-nota"><?= e(t('perfis.fora')) ?></p>
<?php endif ?>
<?php if (!$fixo): ?>
      <div class="perfis-guardar" data-guardar>
        <p role="status" data-alteracoes></p>
        <button type="reset" class="btn" data-variant="outline"><?= e(t('perfis.anular')) ?></button>
        <button type="submit" class="btn"><?= e(t('admin.guardar')) ?></button>
      </div>
<?php endif ?>
    </form>
  </section>
</div>
<?= componente('dialogo-formulario', ['id' => 'form-nome', 'campos' => componente('campo', ['nome' => 'nome', 'etiqueta' => t('campo.nome'), 'atributos' => ['required' => true, 'maxlength' => 50]])]) ?>
<?= componente('confirmar', ['id' => 'apagar-perfil', 'titulo' => t('perfis.apagar'), 'texto' => t('admin.apagar_texto'), 'confirmar' => t('admin.apagar'), 'voltar' => t('admin.cancelar')]) ?>
<script type="module" src="<?= e(asset('js/admin/perfis.js')) ?>"></script>
<?php endif ?>
<?= componente('dialogo-formulario', ['id' => 'form-perfil', 'botao' => t('perfis.criar'), 'campos' => componente('campo', ['nome' => 'nome', 'id' => 'nome-novo', 'etiqueta' => t('campo.nome'), 'atributos' => ['required' => true, 'maxlength' => 50]])
    . componente('campo', ['nome' => 'ambito', 'etiqueta' => t('perfis.ambito'), 'opcoes' => $ambitos, 'ajuda' => t('perfis.ambito_ajuda')])
    . componente('campo', ['nome' => 'copiar_de', 'etiqueta' => t('perfis.copiar_de'), 'opcoes' => ['' => t('perfis.nenhuma')] + array_column(array_filter($perfis, static fn (array $x): bool => array_diff($x['permissoes'], $tenho) === []), 'nome', 'id')])]) ?>
