<?php
/**
 * @var array<string, mixed> $u
 * @var bool $podeBloquear
 * @var bool $global
 */
use App\Shared\Enums\EstadoMarcacao;

$dia = static fn (?string $d): string => $d === null ? t('utente.nunca') : date('d/m/Y', (int) strtotime($d));
$verificado = static fn (?string $em): string => t($em === null ? 'utente.por_verificar' : 'utente.verificado');
$idade = $u['data_nascimento'] === null ? null : (new DateTimeImmutable($u['data_nascimento']))->diff(new DateTimeImmutable('today'))->y;
// nome => [valor, nota, ligação]
$dados = [
    'utente.documento' => [$u['numero_documento'] ?? t('utente.sem_documento'), $u['tipo_documento'], null],
    'campo.telemovel' => [$u['telemovel'], $verificado($u['telemovel_verificado_em']), "tel:{$u['telemovel']}"],
    'campo.email' => $u['email'] === null ? [t('utente.sem_email'), null, null] : [$u['email'], $verificado($u['email_verificado_em']), "mailto:{$u['email']}"],
    'campo.data_nascimento' => [$u['data_nascimento'] === null ? '–' : $dia($u['data_nascimento']), $idade === null ? null : t('utente.idade', ['n' => $idade]), null],
    'utente.nif' => [$u['nif'] ?? '–', null, null],
    'utente.conta_desde' => [$dia($u['criado_em']), null, null],
];
$numeros = [
    'utente.marcacoes' => (string) $u['totais']['marcacoes'],
    'suspensao.faltas' => (string) $u['totais']['faltas'],
    'utente.avaliacao' => $u['totais']['avaliacao'] === null ? '–' : t('unidade.nota', ['n' => number_format($u['totais']['avaliacao'], 1, ',')]),
    'utente.ultimo_login' => $dia($u['ultimo_login_em']),
];
$abrir = static fn (string $api, string $titulo, string $dialogo = 'form-motivo'): array => ['data-abrir' => $dialogo, 'data-api' => "admin/utentes/{$u['id']}/{$api}", 'data-titulo' => t($titulo, ['nome' => $u['nome_completo']])];
$suspensa = $u['suspenso_ate'] !== null && strtotime($u['suspenso_ate']) > time();
$bloqueada = $u['estado'] !== 'ACTIVO';
$reenviar = $podeBloquear && $u['email'] !== null && $u['email_verificado_em'] === null && !$bloqueada;
$motivo = componente('campo', ['nome' => 'motivo', 'etiqueta' => t('bloqueio.motivo'), 'ajuda' => t('suspensao.motivo_ajuda'), 'atributos' => ['maxlength' => 255]]);

$verAgenda = in_array('agenda.ver', funcionario_actual()['permissoes'] ?? [], true);
$porVir = [EstadoMarcacao::Confirmada->value, EstadoMarcacao::EmFila->value, EstadoMarcacao::EmAtendimento->value];
$proximas = array_reverse(array_values(array_filter($u['marcacoes'], static fn (array $m): bool => in_array($m['estado'], $porVir, true))));
$passadas = array_values(array_filter($u['marcacoes'], static fn (array $m): bool => !in_array($m['estado'], $porVir, true)));
$linha = static function (array $m) use ($verAgenda): string {
    $servico = $verAgenda ? '<a href="' . e(url("admin/agenda/{$m['id']}")) . '">' . e($m['servico']) . '</a>' : '<strong>' . e($m['servico']) . '</strong>';
    $nota = $m['nota'] === null ? '' : '<p class="utente-nota">' . icone('star') . '<span>' . e(t('unidade.nota', ['n' => $m['nota']])) . ($m['comentario'] === null ? '' : ': ' . e($m['comentario'])) . '</span></p>';

    return '<li><p class="utente-quando">' . e(date('d/m/Y', (int) strtotime($m['data']))) . '<small>' . e(substr($m['hora'], 0, 5)) . '</small></p>'
        . '<p class="fila-quem">' . $servico . ($m['para'] === null ? '' : '<small>' . e(t('dependentes.para', ['nome' => $m['para']])) . '</small>') . '<small>' . e($m['posto']) . '</small><small>' . e($m['codigo']) . '</small></p>'
        . componente('estado-marcacao', ['estado' => EstadoMarcacao::from($m['estado'])]) . $nota . '</li>';
};
?>
<a class="gestao-voltar" href="<?= e(url('admin/utentes')) ?>"><?= icone('chevron-left') ?><?= e(t('admin.utentes')) ?></a>
<div class="utente">
  <div>
<?php if ($suspensa || $bloqueada): ?>
    <section class="inicio-avisos utente-aviso"<?= $bloqueada ? ' data-grave' : '' ?> aria-label="<?= e(t('admin.estado')) ?>">
<?php if ($bloqueada): ?>
      <div>
        <p><strong><?= e(t('utente.esta_bloqueada')) ?></strong><?php if ($u['motivo_bloqueio'] !== null): ?> <?= e(t('utente.motivo_bloqueio', ['motivo' => $u['motivo_bloqueio']])) ?><?php endif ?></p>
<?php if ($podeBloquear): ?>
        <?= componente('button', ['texto' => t('utente.desbloquear'), 'tamanho' => 'sm', 'variante' => 'outline', 'atributos' => $abrir('desbloquear', 'utente.desbloquear_titulo')]) ?>
<?php endif ?>
      </div>
<?php endif ?>
<?php if ($suspensa): ?>
      <div>
        <p><strong><?= e(t('utente.conta_suspensa', ['data' => $dia($u['suspenso_ate'])])) ?>.</strong> <?= e(t('utente.suspensa_texto')) ?></p>
<?php if ($podeBloquear): ?>
        <?= componente('button', ['texto' => t('suspensao.levantar'), 'tamanho' => 'sm', 'variante' => 'outline', 'atributos' => $abrir('levantar-suspensao', 'suspensao.levantar_titulo')]) ?>
<?php endif ?>
      </div>
<?php endif ?>
    </section>
<?php endif ?>
    <section class="quadro">
      <div class="utente-topo">
        <?= componente('iniciais', ['nome' => $u['nome_completo']]) ?>
        <div><h2><?= e($u['nome_completo']) ?></h2><?= componente('estado-conta', ['u' => $u]) ?></div>
<?php if ($podeBloquear && (!$bloqueada || $global)): ?>
        <button type="button" class="btn" data-variant="outline" data-size="icon" popovertarget="menu-utente" aria-label="<?= e(t('agenda.mais', ['codigo' => $u['nome_completo']])) ?>"><?= icone('ellipsis-vertical') ?></button>
        <div id="menu-utente" class="agenda-menu" popover>
<?php if ($reenviar): ?>
          <form data-api="admin/utentes/<?= (int) $u['id'] ?>/reenviar-verificacao" data-aviso="<?= e(t('utente.reenviado')) ?>"><button type="submit"><?= icone('mail') ?><?= e(t('utente.reenviar')) ?></button></form>
<?php endif ?>
<?php if (!$bloqueada): ?>
          <button type="button"<?= atributos($abrir('bloquear', 'utente.bloquear_titulo', 'form-bloquear')) ?>><?= icone('ban') ?><?= e(t('utente.bloquear')) ?></button>
<?php endif ?>
<?php if ($global): ?>
          <button type="button" data-perigo<?= atributos($abrir('anonimizar', 'utente.eliminar_titulo', 'form-eliminar')) ?>><?= icone('trash-2') ?><?= e(t('utente.eliminar')) ?></button>
<?php endif ?>
        </div>
<?php endif ?>
      </div>
      <dl class="utente-numeros">
<?php foreach ($numeros as $chave => $valor): ?>
        <div><dt><?= e(t($chave)) ?></dt><dd><?= e($valor) ?></dd></div>
<?php endforeach ?>
      </dl>
    </section>
<?php if ($proximas !== []): ?>
    <section class="quadro" aria-labelledby="proximas">
      <h2 id="proximas"><?= e(t('utente.proximas')) ?></h2>
      <ol class="utente-marcacoes"><?= implode('', array_map($linha, $proximas)) ?></ol>
    </section>
<?php endif ?>
    <section class="quadro" aria-labelledby="passadas">
      <div class="quadro-topo"><h2 id="passadas"><?= e(t('marcacao.historico')) ?></h2><?php if ($u['totais']['marcacoes'] > 50): ?><p><?= e(t('utente.ultimas')) ?></p><?php endif ?></div>
<?php if ($passadas === []): ?>
      <p class="quadro-vazio"><?= e(t($proximas === [] ? 'utente.sem_marcacoes' : 'utente.sem_historico')) ?></p>
<?php else: ?>
      <ol class="utente-marcacoes"><?= implode('', array_map($linha, array_slice($passadas, 0, 8))) ?></ol>
<?php if (count($passadas) > 8): ?>
      <details class="utente-mais"><summary><?= e(t('utente.ver_mais', ['n' => count($passadas) - 8])) ?></summary><ol class="utente-marcacoes"><?= implode('', array_map($linha, array_slice($passadas, 8))) ?></ol></details>
<?php endif ?>
<?php endif ?>
    </section>
  </div>
  <section class="quadro" aria-labelledby="dados">
    <h2 id="dados"><?= e(t('utente.dados')) ?></h2>
    <dl class="utente-dados">
<?php foreach ($dados as $chave => [$valor, $nota, $ligacao]): ?>
      <div><dt><?= e(t($chave)) ?></dt><dd><?= $ligacao === null ? e($valor) : '<a href="' . e($ligacao) . '">' . e($valor) . '</a>' ?><?php if ($nota !== null): ?><small><?= e($nota) ?></small><?php endif ?></dd></div>
<?php endforeach ?>
    </dl>
    <p class="quadro-nota"><?= e(t('utente.auditoria')) ?></p>
  </section>
</div>
<?php if ($podeBloquear): ?>
<?= componente('dialogo-formulario', ['id' => 'form-motivo', 'campos' => $motivo]) ?>
<?= componente('dialogo-formulario', ['id' => 'form-bloquear', 'campos' => '<p>' . e(t('utente.bloquear_texto')) . '</p>' . $motivo, 'botao' => t('utente.bloquear')]) ?>
<?php if ($global): ?>
<?= componente('dialogo-formulario', ['id' => 'form-eliminar', 'campos' => '<p>' . e(t('utente.eliminar_texto')) . '</p>' . $motivo, 'botao' => t('utente.eliminar'), 'perigo' => true]) ?>
<?php endif ?>
<?php endif ?>
<script type="module" src="<?= e(asset('js/core/menu.js')) ?>"></script>
