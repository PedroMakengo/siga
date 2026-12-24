<?php
/**
 * Painel do utente (SDD 07 §7.5): a próxima marcação, o que levar e o que ficou para trás.
 *
 * @var array<string, mixed> $utente
 * @var string $momento manha | tarde | noite
 * @var array<string, mixed>|null $proxima
 * @var array{dias: int, quando: string, percurso: float}|null $prazo
 * @var string|null $qr
 * @var array{token: string, estado: array<string, mixed>}|null $senha
 * @var list<array<string, mixed>> $outras
 * @var list<array<string, mixed>> $anteriores
 * @var array<string, mixed>|null $porAvaliar
 * @var list<array<string, mixed>> $servicos
 */
use App\Shared\Enums\EstadoMarcacao;

$documentos = $qr === null ? [] : json_decode($proxima['documentos_necessarios'] ?? '[]', true);
$suspenso = $utente['suspenso_ate'];
$reservada = array_values(array_filter($outras, static fn (array $m): bool => $m['estado'] === EstadoMarcacao::Reservada->value))[0] ?? null;
$outras = array_values(array_filter($outras, static fn (array $m): bool => $m['estado'] !== EstadoMarcacao::Reservada->value));
$aviso = static fn (string $icone, string $texto, ?string $caminho = null, string $accao = ''): string => '<div class="aviso-linha">' . icone($icone) . '<p>' . e($texto) . '</p>'
    . ($caminho === null ? '' : '<a href="' . e(url($caminho)) . '">' . e($accao) . icone('arrow-right') . '</a>') . '</div>';
?>
<h1 class="conta-titulo"><?= e(t("conta.ola_{$momento}", ['nome' => explode(' ', (string) $utente['nome_completo'])[0]])) ?></h1>
<?php if ($suspenso !== null && strtotime((string) $suspenso) > time()): ?>
<?= $aviso('ban', t('conta.suspensa', ['data' => date('d/m/Y', (int) strtotime((string) $suspenso))]), 'ajuda', t('conta.saber_mais')) ?>
<?php endif ?>
<?php if ($reservada !== null): ?>
<?= $aviso('clock', t('conta.por_confirmar', ['servico' => $reservada['servico']]), 'marcar?marcacao=' . (int) $reservada['id'], t('marcacoes.continuar')) ?>
<?php endif ?>

<?= componente('viagem', ['m' => $proxima, 'prazo' => $prazo, 'qr' => $qr, 'senha' => $senha, 'primeira' => $anteriores === [], 'momento' => $momento]) ?>

<div class="conta-grelha">
<?php if ($documentos !== [] || $servicos !== [] || $outras !== []): ?>
  <div class="conta-pilha">
<?php if ($documentos !== []): ?>
  <section class="quadro" aria-labelledby="levar" data-levar="<?= (int) $proxima['id'] ?>">
    <div class="quadro-topo">
      <h2 id="levar"><?= e(t('conta.levar')) ?></h2>
      <p data-conta-levar data-texto="<?= e(t('conta.levar_conta')) ?>" data-pronto="<?= e(t('conta.levar_pronto')) ?>" role="status"></p>
    </div>
    <div class="levar-barra" aria-hidden="true"><span></span></div>
    <ul class="lista-levar">
<?php foreach ($documentos as $documento): ?>
      <li><label><input type="checkbox"><span class="levar-caixa" aria-hidden="true"><?= icone('check') ?></span><span><?= e($documento) ?></span></label></li>
<?php endforeach ?>
    </ul>
    <p class="quadro-nota"><?= e(t('conta.levar_nota')) ?></p>
  </section>
<?php elseif ($servicos !== []): ?>
  <section class="quadro" aria-labelledby="tratar">
    <div class="quadro-topo"><h2 id="tratar"><?= e(t('conta.tratar')) ?></h2><a href="<?= e(url('servicos')) ?>"><?= e(t('conta.todos_servicos')) ?></a></div>
    <ul class="atalhos">
<?php foreach ($servicos as $s): ?>
      <li><a href="<?= e(url('marcar') . '?servico=' . (int) $s['id']) ?>"><strong><?= e($s['nome']) ?></strong><span><?= e(t("tipo.{$s['tipo']}") . ' · ' . t('servico.minutos', ['n' => (int) $s['duracao_min']])) ?></span><?= icone('arrow-right') ?></a></li>
<?php endforeach ?>
    </ul>
  </section>
<?php endif ?>
<?php if ($outras !== []): ?>
    <section class="quadro" aria-labelledby="depois">
      <div class="quadro-topo"><h2 id="depois"><?= e(t('conta.depois')) ?></h2><a href="<?= e(url('conta/marcacoes')) ?>"><?= e(t('conta.ver_todas')) ?></a></div>
      <ul class="agenda-curta">
<?php foreach (array_slice($outras, 0, 3) as $m): ?>
        <li><a href="<?= e(url("conta/marcacoes/{$m['id']}")) ?>"><?= componente('dia-bloco', ['data' => $m['data']]) ?><span><strong><?= e($m['servico']) ?></strong><span><?= e(substr($m['hora'], 0, 5) . ', ' . $m['posto']) ?></span><?php if (($m['dependente_id'] ?? null) !== null): ?><span><?= e(t('dependentes.para', ['nome' => $m['nome_snapshot']])) ?></span><?php endif ?></span><?= icone('arrow-right') ?></a></li>
<?php endforeach ?>
      </ul>
    </section>
<?php endif ?>
  </div>
<?php endif ?>
  <div class="conta-pilha">
<?php if ($porAvaliar !== null): ?>
<?= $aviso('star', t('conta.por_avaliar', ['servico' => $porAvaliar['servico']]), "conta/marcacoes/{$porAvaliar['id']}", t('conta.avaliar')) ?>
<?php endif ?>
    <section class="quadro" aria-labelledby="antes">
      <div class="quadro-topo"><h2 id="antes"><?= e(t('conta.antes')) ?></h2><?php if ($anteriores !== []): ?><a href="<?= e(url('conta/marcacoes/anteriores')) ?>"><?= e(t('conta.ver_todas')) ?></a><?php endif ?></div>
<?php if ($anteriores === []): ?>
      <p class="quadro-vazio"><?= e(t('conta.antes_vazio')) ?></p>
<?php else: ?>
      <ul class="agenda-curta">
<?php foreach ($anteriores as $m): ?>
        <li><a href="<?= e(url("conta/marcacoes/{$m['id']}")) ?>"><?= componente('dia-bloco', ['data' => $m['data']]) ?><span><strong><?= e($m['servico']) ?></strong><span><?= e($m['posto']) ?></span></span><?= componente('estado-marcacao', ['estado' => EstadoMarcacao::from($m['estado'])]) ?></a></li>
<?php endforeach ?>
      </ul>
<?php endif ?>
    </section>
<?php if ($utente['telemovel_verificado_em'] === null): ?>
    <?= $aviso('smartphone', t('conta.telemovel_falta'), 'conta/perfil#telemovel', t('conta.verificar')) ?>
<?php endif ?>
  </div>
</div>
<script type="module" src="<?= e(asset('js/conta/inicio.js')) ?>"></script>
