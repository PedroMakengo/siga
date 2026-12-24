<?php
/**
 * Abertura do painel do utente: a próxima marcação como uma viagem de candongueiro até ao posto.
 * O carro está tanto mais perto quanto menos falta (js/conta/inicio.js).
 *
 * @var array<string, mixed>|null $m
 * @var array{dias: int, quando: string, percurso: float}|null $prazo
 * @var string|null $qr
 * @var array{token: string, estado: array<string, mixed>}|null $senha
 * @var bool $primeira ainda não marcou nada
 * @var string $momento manha | tarde | noite
 */
$dia = static function (string $d): string {
    [, $mes, $numero] = array_map(intval(...), explode('-', substr($d, 0, 10)));

    return "{$numero} " . t('conta.de') . ' ' . t("mes.{$mes}");
};
$semana = $m === null ? 1 : date('N', (int) strtotime($m['data']));
?>
<section class="viagem" data-momento="<?= e($momento) ?>" aria-labelledby="viagem" data-percurso="<?= e((string) ($senha !== null ? 1 : $prazo['percurso'] ?? 0)) ?>"<?= $qr !== null ? ' data-guardar="' . e(url("conta/marcacoes/{$m['id']}")) . '"' : '' ?>>
  <div class="viagem-ceu" aria-hidden="true"><span class="viagem-astro"></span><?= componente('horizonte') ?></div>
  <div class="viagem-corpo">
<?php if ($senha !== null): ?>
    <div class="viagem-texto" id="acompanhar" data-token="<?= e($senha['token']) ?>">
      <h2 id="viagem"><?= e(t('senha.titulo')) ?> <span class="viagem-senha" data-numero><?= e($senha['estado']['numero']) ?></span></h2>
      <div aria-live="polite" aria-atomic="true"><p class="viagem-situacao" data-situacao></p><p data-detalhe></p></div>
      <p><?php if ($senha['estado']['servico'] !== null): ?><span data-servico></span>, <?php endif ?><span data-posto></span></p>
      <p data-sem-ligacao role="status" hidden><?= e(t('fila.sem_ligacao')) ?></p>
      <div class="viagem-botoes"><a class="btn btn-claro" href="<?= e(url("fila/{$senha['token']}")) ?>"><?= icone('ticket') ?><?= e(t('conta.ecra_senha')) ?></a></div>
    </div>
    <?= componente('senha-dados', ['senha' => $senha['estado']]) ?>
<?php elseif ($m !== null): ?>
    <div class="viagem-texto">
      <h2 id="viagem"><?= e(match ($prazo['dias']) { 0 => t('conta.e_hoje'), 1 => t('conta.e_amanha'), default => t('conta.faltam_dias', ['n' => $prazo['dias']]) }) ?></h2>
      <p class="viagem-servico"><?= e(App\Shared\Formatos::consulta($m)) ?></p>
      <p><?= e(t('conta.dia_e_hora', ['dia' => t("dia.{$semana}") . ', ' . $dia($m['data']), 'hora' => substr($m['hora'], 0, 5)])) ?><br><?= e($m['posto']) ?><?php if (($m['dependente_id'] ?? null) !== null): ?>, <?= e(t('dependentes.para', ['nome' => $m['nome_snapshot']])) ?><?php endif ?></p>
<?php if ($prazo['dias'] === 0): ?>
      <p class="viagem-relogio" data-relogio="<?= e($prazo['quando']) ?>" data-horas="<?= e(t('conta.faltam_horas')) ?>" data-minutos="<?= e(t('conta.faltam_minutos')) ?>" hidden></p>
<?php endif ?>
      <div class="viagem-botoes">
        <a class="btn btn-claro" href="<?= e(url("conta/marcacoes/{$m['id']}")) ?>"><?= e(t('marcacoes.ver')) ?><?= icone('arrow-right') ?></a>
<?php if ($qr !== null): ?>
        <a class="viagem-ligacao" href="<?= e(url("marcacoes/{$m['id']}/comprovativo.pdf")) ?>"><?= icone('download') ?><?= e(t('marcacao.pdf')) ?></a>
        <a class="viagem-ligacao" href="<?= e(url("marcacoes/{$m['id']}/calendario.ics")) ?>"><?= icone('calendar-plus') ?><?= e(t('marcacao.calendario')) ?></a>
<?php endif ?>
      </div>
    </div>
<?php if ($qr !== null): ?>
    <button type="button" class="viagem-talao" data-abrir="codigo">
      <img src="<?= e($qr) ?>" alt="" width="240" height="240">
      <span><strong><?= e($m['codigo']) ?></strong><span><?= icone('maximize-2') ?><?= e(t('conta.mostrar_codigo')) ?></span></span>
    </button>
<?php endif ?>
<?php else: ?>
    <div class="viagem-texto">
      <h2 id="viagem"><?= e(t($primeira ? 'conta.primeira' : 'conta.sem_proxima')) ?></h2>
      <p class="viagem-resumo"><?= e(t('conta.sem_proxima_texto')) ?></p>
      <div class="viagem-botoes"><a class="btn btn-claro" href="<?= e(url('marcar')) ?>"><?= e(t('nav.marcar')) ?><?= icone('arrow-right') ?></a></div>
    </div>
<?php endif ?>
  </div>
  <div class="viagem-estrada" aria-hidden="true">
    <div class="viagem-carro" data-carro><?= componente('candongueiro') ?></div>
<?php if ($m !== null): ?>
    <div class="viagem-posto"><?= componente('edificio', ['aberto' => true]) ?></div>
<?php endif ?>
  </div>
  <div class="viagem-chao"><span class="viagem-feita" data-feita></span>
<?php if ($m !== null && $senha === null): ?>
    <p><?= e(t('conta.marcou_a', ['dia' => $dia($m['criado_em'])])) ?></p><p><?= e($dia($m['data'])) ?></p>
<?php endif ?>
  </div>
</section>
<?php if ($qr !== null): ?>
<dialog id="codigo" class="dialog codigo" aria-label="<?= e(t('marcacao.qr')) ?>">
  <div>
    <?= componente('talao-codigo', ['m' => $m, 'qr' => $qr]) ?>
    <footer><button type="button" class="btn" data-fechar autofocus><?= e(t('app.fechar')) ?></button></footer>
  </div>
</dialog>
<?php endif ?>
