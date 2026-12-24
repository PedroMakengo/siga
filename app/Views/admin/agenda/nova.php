<?php
/**
 * RF-62, segundo passo: serviço, dia e hora para a pessoa já identificada.
 *
 * @var array<string, mixed> $utente
 * @var string $referencia
 * @var array<int, string> $postos
 * @var int $posto
 * @var array<int, string> $servicos
 * @var int|null $servico
 * @var list<array{id: int, nome: string, especialidade: ?string, fotografia: ?string}> $medicos
 * @var array<string, mixed>|null $existente marcação que já tem deste serviço
 * @var bool $abrirExistente é de um dos postos deste funcionário
 * @var list<array<string, mixed>> $dependentes e $tipos de documento: só nas clínicas
 * @var array<int, string> $tipos
 * @var bool $criada a conta acabou de ser criada
 */
use App\Modules\Marcacao\Services\MarcacaoNoPostoService;
use App\Shared\Formatos;

$suspensa = $utente['suspenso_ate'] !== null && strtotime($utente['suspenso_ate']) > time();
$uuid = bin2hex(random_bytes(16));
$chave = implode('-', [substr($uuid, 0, 8), substr($uuid, 8, 4), substr($uuid, 12, 4), substr($uuid, 16, 4), substr($uuid, 20)]);
$origens = ['' => t('filtro.escolha')];
foreach (MarcacaoNoPostoService::ORIGENS as $origem) {
    $origens[$origem] = t("agenda.origem_{$origem}");
}
?>
<a class="gestao-voltar" href="<?= e(url("admin/agenda?posto_id={$posto}")) ?>"><?= icone('chevron-left') ?><?= e(t('admin.agenda')) ?></a>
<div class="agenda-nova assistente">
<?php if ($criada): ?>
  <?= componente('alert', ['titulo' => t('nova.criada'), 'tipo' => 'sucesso']) ?>
<?php endif ?>
  <section class="quadro grid gap-3">
    <div class="agenda-quem">
    <div>
      <h2><?= e($utente['nome_completo']) ?></h2>
      <p class="text-sm text-muted-foreground"><span class="font-mono"><?= e(Formatos::documentoOculto($utente['numero_documento'])) ?></span> · <?= e(t('campo.telemovel')) ?> <span class="font-mono"><?= e(Formatos::telemovelOculto($utente['telemovel'])) ?></span></p>
    </div>
    <div class="flex flex-wrap gap-2">
<?php if ($utente['email'] === null): ?>
      <?= componente('button', ['texto' => t('nova.acrescentar_email'), 'variante' => 'outline', 'tamanho' => 'sm', 'icone' => 'mail', 'atributos' => ['data-abrir' => 'form-email', 'data-api' => 'admin/agenda/nova/email', 'data-titulo' => t('nova.acrescentar_email')]]) ?>
<?php endif ?>
<?php if ($saude): ?>
      <?= componente('button', ['texto' => t('dependentes.juntar'), 'variante' => 'outline', 'tamanho' => 'sm', 'icone' => 'user-plus', 'atributos' => ['data-abrir' => 'form-dependente', 'data-api' => 'admin/agenda/nova/dependente', 'data-titulo' => t('dependentes.juntar')]]) ?>
<?php endif ?>
      <?= componente('button', ['texto' => t('nova.outra_pessoa'), 'variante' => 'outline', 'tamanho' => 'sm', 'href' => url("admin/agenda/nova?posto_id={$posto}")]) ?>
    </div>
    </div>
<?php if ($suspensa): ?>
    <?= componente('alert', ['titulo' => t('nova.suspensa', ['data' => date('d/m/Y', (int) strtotime($utente['suspenso_ate']))]), 'texto' => t('nova.suspensa_texto'), 'tipo' => 'aviso']) ?>
<?php endif ?>
<?php if ($utente['email'] === null): ?>
    <?= componente('alert', ['titulo' => t('utente.sem_email'), 'texto' => t('nova.sem_email_texto')]) ?>
<?php endif ?>
  </section>

  <section class="quadro passo">
  <form class="flex flex-wrap items-end gap-3">
    <input type="hidden" name="utente" value="<?= e($referencia) ?>">
<?php if (count($postos) > 1): ?>
    <div class="max-w-64"><?= componente('campo', ['nome' => 'posto_id', 'etiqueta' => t('campo.posto'), 'valor' => $posto, 'opcoes' => $postos]) ?></div>
<?php else: ?>
    <input type="hidden" name="posto_id" value="<?= $posto ?>">
<?php endif ?>
    <div class="max-w-80"><?= componente('campo', ['nome' => 'servico_id', 'etiqueta' => t('metricas.servico'), 'valor' => $servico, 'opcoes' => ['' => t('filtro.escolha')] + $servicos]) ?></div>
    <?= componente('button', ['texto' => t('nova.ver_horas'), 'variante' => $servico === null ? 'primary' : 'outline', 'atributos' => ['type' => 'submit']]) ?>
  </form>
<?php if ($servicos === []): ?>
  <?= componente('alert', ['titulo' => t('nova.sem_servicos'), 'tipo' => 'aviso']) ?>
<?php endif ?>
<?php if ($existente !== null): ?>
  <?= componente('alert', ['titulo' => t('nova.ja_tem'), 'texto' => t('nova.ja_tem_texto', ['data' => Formatos::dia($existente['data']), 'hora' => substr($existente['hora'], 0, 5), 'posto' => $existente['posto']]), 'tipo' => 'aviso']) ?>
<?php if ($abrirExistente): ?>
  <?= componente('button', ['texto' => t('nova.abrir'), 'variante' => 'outline', 'tamanho' => 'sm', 'href' => url("admin/agenda/{$existente['id']}")]) ?>
<?php endif ?>
<?php endif ?>
<?php if ($servico !== null): ?>
  <?= componente('escolha-medico', ['medicos' => $medicos]) ?>
  <?= componente('calendario', ['posto' => $posto, 'servico' => $servico, 'base' => 'admin/agenda', 'utente' => $referencia]) ?>
<?php endif ?>
  </section>
</div>

<?php if ($utente['email'] === null): ?>
<?= componente('dialogo-formulario', ['id' => 'form-email', 'campos' => '<p class="text-sm text-muted-foreground">' . e(t('nova.acrescentar_email_texto')) . '</p><input type="hidden" name="utente" value="' . e($referencia) . '">'
    . componente('campo', ['nome' => 'email', 'etiqueta' => t('campo.email'), 'tipo' => 'email', 'atributos' => ['autocomplete' => 'off', 'maxlength' => 150, 'required' => true]])]) ?>
<?php endif ?>
<?php if ($saude): ?>
<?= componente('dialogo-formulario', ['id' => 'form-dependente', 'botao' => t('dependentes.juntar'), 'campos' => '<input type="hidden" name="utente" value="' . e($referencia) . '">' . componente('dependente-campos', ['prefixo' => 'nova', 'tipos' => $tipos, 'consente' => true])]) ?>
<?php endif ?>
<?php if ($servico !== null): ?>
<dialog id="form-marcar" class="dialog" aria-labelledby="form-marcar-titulo">
  <form data-api="admin/agenda/nova" data-idempotencia="<?= e($chave) ?>" novalidate>
    <header>
      <h2 id="form-marcar-titulo"><?= e(t('nova.confirmar_titulo', ['nome' => $utente['nome_completo']])) ?></h2>
      <p><?= e($servicos[$servico]) ?>, <?= e($postos[$posto]) ?><br><strong class="text-foreground first-letter:uppercase" data-quando></strong></p>
    </header>
    <section class="-m-1 grid min-h-0 gap-5 overflow-y-auto p-1">
      <input type="hidden" name="utente" value="<?= e($referencia) ?>">
      <input type="hidden" name="vaga_id">
<?php if ($dependentes !== []): ?>
      <?= componente('campo', ['nome' => 'dependente_id', 'etiqueta' => t('dependentes.para_quem'), 'opcoes' => ['' => $utente['nome_completo']] + array_column($dependentes, 'nome_completo', 'id')]) ?>
<?php elseif ($saude): ?>
      <div data-campo="dependente_id"><div role="alert" data-erro class="text-sm text-destructive empty:hidden"></div></div>
<?php endif ?>
      <?= componente('campo', ['nome' => 'origem', 'etiqueta' => t('nova.origem'), 'opcoes' => $origens]) ?>
      <?= componente('campo', ['nome' => 'observacoes', 'etiqueta' => t('confirmar.observacoes'), 'linhas' => 2, 'ajuda' => t('nova.observacoes_ajuda'), 'atributos' => ['maxlength' => 500]]) ?>
<?php if ($saude && $utente['consentiu_saude_em'] === null): ?>
      <?= componente('caixa', ['nome' => 'consente_saude', 'html' => e(t('saude.consentiu'))]) ?>
<?php endif ?>
    </section>
    <p role="alert" data-mensagem class="text-destructive empty:hidden"></p>
    <footer>
      <button type="button" class="btn" data-variant="outline" data-fechar><?= e(t('agenda.voltar')) ?></button>
      <button type="submit" class="btn"><?= e(t('nova.marcar')) ?></button>
    </footer>
  </form>
</dialog>
<script type="module" src="<?= e(asset('js/admin/nova.js')) ?>"></script>
<?php endif ?>
