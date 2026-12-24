<?php
/**
 * @var list<array<string, mixed>> $bloqueios os que ainda não acabaram, por ordem de início
 * @var list<array{id: int, nome: string, servicos: array<int, string>, balcoes: list<array<string, mixed>>, medicos: array<int, string>}> $postos
 */
$opcoes = static function (string $nome, string $etiqueta, string $todos, string $lista) use ($postos): string {
    $html = '<div class="field" data-campo="' . $nome . '"><label for="campo-' . $nome . '">' . e($etiqueta) . '</label><select class="select" id="campo-' . $nome
        . '" name="' . $nome . '" aria-describedby="campo-' . $nome . '-erro"><option value="">' . e($todos) . '</option>';
    foreach ($postos as $posto) {
        $itens = $lista !== 'balcoes' ? $posto[$lista] : array_column($posto['balcoes'], 'numero', 'id');
        foreach ($itens as $id => $texto) {
            $html .= '<option value="' . $id . '" data-posto="' . $posto['id'] . '">' . e($texto) . '</option>';
        }
    }

    return $html . '</select><div role="alert" id="campo-' . $nome . '-erro" data-erro></div></div>';
};
$agora = new DateTimeImmutable();
$grupos = ['bloqueio.em_curso' => [], 'bloqueio.marcados' => []];
foreach ($bloqueios as $b) {
    $b['de'] = new DateTimeImmutable($b['inicio']);
    $b['ate'] = new DateTimeImmutable($b['fim']);
    $grupos[$b['de'] <= $agora ? 'bloqueio.em_curso' : 'bloqueio.marcados'][] = $b;
}
// [texto, nota]: num só dia, as horas e a data; em vários, quando começa e quando acaba
$quando = static fn (DateTimeImmutable $de, DateTimeImmutable $ate): array => $de->format('Y-m-d') === $ate->format('Y-m-d')
    ? [t("dia.{$de->format('N')}") . ", {$de->format('H:i')} – {$ate->format('H:i')}", $de->format('d/m/Y')]
    : [t("dia.{$de->format('N')}") . ", {$de->format('H:i')}", t('bloqueio.ate', ['quando' => $ate->format('d/m/Y H:i')])];
?>
<div class="agenda-topo">
  <?= componente('separadores', ['etiqueta' => t('admin.bloqueios'), 'activo' => 'admin/bloqueios', 'itens' => ['admin/bloqueios' => t('bloqueio.titulo'), 'admin/feriados' => t('feriado.separador')]]) ?>
<?php if ($postos !== []): ?>
  <div class="ml-auto"><?= componente('abrir-formulario', ['dialogo' => 'form-bloqueio', 'api' => 'admin/bloqueios', 'titulo' => t('bloqueio.novo'), 'texto' => t('bloqueio.novo')]) ?></div>
<?php endif ?>
</div>
<?php if ($bloqueios === []): ?>
<section class="quadro mt-4" aria-label="<?= e(t('bloqueio.titulo')) ?>">
  <p class="fila-vazia"><?= e(t('bloqueio.nenhum')) ?></p>
</section>
<?php endif ?>
<?php foreach (array_filter($grupos) as $titulo => $linhas): ?>
<section class="quadro mt-4" aria-labelledby="<?= e(strtr($titulo, '._', '--')) ?>">
  <div class="quadro-topo"><h2 id="<?= e(strtr($titulo, '._', '--')) ?>"><?= e(t($titulo)) ?></h2><p><?= count($linhas) ?></p></div>
  <ul class="fechos">
<?php foreach ($linhas as $b): [$texto, $nota] = $quando($b['de'], $b['ate']); ?>
    <li>
      <?= componente('dia-caixa', ['data' => $b['de']]) ?>
      <p class="fila-quem"><strong><?= e(implode(', ', array_filter([$b['balcao'] === null ? null : t('balcao.balcao') . " {$b['balcao']}", $b['medico'], $b['servico']])) ?: t('bloqueio.todo_posto')) ?></strong><small><?= e($b['posto']) ?></small></p>
      <p class="fila-quem"><?= e($texto) ?><small><?= e($nota) ?></small></p>
      <p class="fila-quem fecho-motivo"><?= e($b['motivo']) ?><small><?= e($b['autor']) ?></small></p>
      <?= componente('accao', ['api' => "admin/bloqueios/{$b['id']}", 'metodo' => 'DELETE', 'texto' => t('bloqueio.levantar'), 'sobre' => $b['motivo'], 'confirmar' => 'confirmar-levantar']) ?>
    </li>
<?php endforeach ?>
  </ul>
</section>
<?php endforeach ?>
<?php if ($postos !== []): ?>
<?= componente('dialogo-formulario', ['id' => 'form-bloqueio', 'botao' => t('bloqueio.criar'), 'campos' =>
    (count($postos) === 1 ? '<input type="hidden" name="posto_id" value="' . $postos[0]['id'] . '">' : componente('campo', ['nome' => 'posto_id', 'etiqueta' => t('marcar.posto'), 'opcoes' => array_column($postos, 'nome', 'id')]))
    . '<div class="fecho-par">' . $opcoes('servico_id', t('servico.titulo'), t('bloqueio.todos_servicos'), 'servicos')
    . $opcoes('balcao_id', t('balcao.balcao'), t('bloqueio.todos_balcoes'), 'balcoes') . '</div>'
    . (array_filter(array_column($postos, 'medicos')) === [] ? '' : $opcoes('profissional_id', t('medico.medico'), t('medico.todos'), 'medicos') . '<p class="equipa-nota">' . e(t('medico.bloqueio_ajuda')) . '</p>')
    . '<div class="fecho-atalhos" role="group" aria-label="' . e(t('bloqueio.periodo')) . '">'
    . implode('', array_map(static fn (string $p): string => '<button type="button" class="btn" data-variant="outline" data-size="sm" data-periodo="' . $p . '">' . e(t("bloqueio.periodo_{$p}")) . '</button>', ['hora', 'hoje', 'amanha'])) . '</div>'
    . '<div class="fecho-par">' . componente('campo', ['nome' => 'inicio', 'etiqueta' => t('bloqueio.inicio'), 'tipo' => 'datetime-local'])
    . componente('campo', ['nome' => 'fim', 'etiqueta' => t('bloqueio.fim'), 'tipo' => 'datetime-local']) . '</div>'
    . componente('campo', ['nome' => 'motivo', 'etiqueta' => t('bloqueio.motivo'), 'ajuda' => t('bloqueio.motivo_ajuda'), 'atributos' => ['maxlength' => 255]])
    . '<input type="hidden" name="accao_marcacoes" value="">']) ?>
<dialog id="impacto" class="dialog" aria-labelledby="impacto-titulo" data-titulo="<?= e(t('bloqueio.impacto_titulo')) ?>" data-destino="<?= e(t('bloqueio.impacto_destino')) ?>"
  data-sem-destino="<?= e(t('bloqueio.impacto_sem_destino')) ?>" data-mover="<?= e(t('bloqueio.mover_ajuda')) ?>">
  <div>
    <header><h2 id="impacto-titulo"></h2><p><?= e(t('bloqueio.impacto_texto')) ?></p></header>
    <section class="-m-1 min-h-0 overflow-y-auto p-1">
      <ul class="fecho-afectadas" data-lista tabindex="0" aria-labelledby="impacto-titulo"></ul>
      <fieldset class="fecho-escolha">
        <legend><?= e(t('bloqueio.o_que_fazer')) ?></legend>
<?php foreach (['MOVER' => 'mover', 'CANCELAR' => 'cancelar'] as $valor => $chave): ?>
        <label><input type="radio" class="input" name="accao" value="<?= $valor ?>"><span><?= e(t("bloqueio.{$chave}")) ?><small data-ajuda="<?= $valor ?>"><?= $valor === 'CANCELAR' ? e(t('bloqueio.cancelar_ajuda')) : '' ?></small></span></label>
<?php endforeach ?>
      </fieldset>
    </section>
    <footer>
      <button type="button" class="btn" data-variant="outline" data-fechar><?= e(t('reagendar.voltar')) ?></button>
      <button type="button" class="btn" data-variant="destructive" data-aplicar disabled><?= e(t('bloqueio.aplicar')) ?></button>
    </footer>
  </div>
</dialog>
<?php endif ?>
<?= componente('confirmar', ['id' => 'confirmar-levantar', 'titulo' => t('bloqueio.levantar_titulo'), 'texto' => t('bloqueio.levantar_texto'), 'confirmar' => t('bloqueio.levantar'), 'voltar' => t('admin.cancelar')]) ?>
<script type="module" src="<?= e(asset('js/admin/bloqueios.js')) ?>"></script>
