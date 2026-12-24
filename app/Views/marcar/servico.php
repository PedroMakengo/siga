<?php
/**
 * Passo 1: três listas, cada uma depende da anterior.
 *
 * @var list<array<string, mixed>> $postos
 * @var array<string, int> $tipos para escolher primeiro o tipo; vazio se não há que escolher
 * @var string|null $tipo
 * @var array<int, ?string> $proximas
 * @var array<string, mixed>|null $posto
 * @var array<string, mixed>|null $servico
 * @var bool $recusado o posto escolhido não presta o serviço pedido
 */
use App\Shared\Formatos;

$opcoesPosto = array_map(static fn (array $p): array => [
    'valor' => $p['id'],
    'texto' => $p['nome'],
    'detalhe' => "{$p['municipio']}, {$p['provincia']}. " . match (true) {
        $p['feriado_hoje'] !== null => t('catalogo.fechado_feriado', ['feriado' => $p['feriado_hoje']]),
        $p['horario_hoje'] === null => t('catalogo.fechado_hoje'),
        default => t('catalogo.hoje', ['horario' => $p['horario_hoje']]),
    },
    'nota' => $proximas[(int) $p['id']] === null ? t('marcar.sem_vagas') : t('marcar.proxima', ['data' => Formatos::dia($proximas[(int) $p['id']])]),
    'grupo' => $tipos !== [] && $tipo === null ? t("tipo.{$p['tipo']}") : $p['provincia'],
    'latitude' => $p['latitude'],
    'longitude' => $p['longitude'],
], $postos);
$servicos = $posto['servicos'] ?? [];
$escolhido = $recusado || $posto === null ? null : $servico;
$categorias = array_values(array_unique(array_column($servicos, 'categoria')));
$comLocal = array_filter($postos, static fn (array $p): bool => $p['latitude'] !== null) !== [];
?>
<section class="quadro passo">
<?php if ($postos === []): ?>
  <?= componente('alert', ['titulo' => t('catalogo.sem_postos')]) ?>
<?php else: ?>
<?php if ($recusado): ?>
  <?= componente('alert', ['titulo' => t('marcar.sem_combinacao', ['servico' => $servico['nome']]), 'tipo' => 'aviso']) ?>
<?php elseif ($servico !== null && $posto === null): ?>
  <p><?= e(t('marcar.para_servico', ['servico' => $servico['nome']])) ?> <a class="font-medium text-primary underline underline-offset-4" href="<?= e(url('marcar')) ?>" data-passo><?= e(t('marcar.outro_servico')) ?></a></p>
<?php endif ?>
<?php if ($tipos !== []): ?>
  <div class="passo-tipos">
    <h2><?= e(t('marcar.tipo')) ?></h2>
    <?= componente('filtro-tipos', ['tipos' => $tipos, 'tipo' => $tipo, 'caminho' => 'marcar', 'passo' => true]) ?>
  </div>
<?php endif ?>
  <form id="form-passo" class="passo-campos" action="<?= e(url('marcar')) ?>" data-escolhas data-tipo="<?= e($tipo) ?>" data-erro-posto="<?= e(t('marcar.escolher_posto')) ?>" data-erro-categoria="<?= e(t('marcar.escolher_categoria')) ?>" data-erro-servico="<?= e(t('marcar.escolher_servico')) ?>" data-sem-servicos="<?= e(t('marcar.posto_sem_servicos')) ?>" data-minutos="<?= e(t('servico.minutos')) ?>" data-pedido="<?= $posto === null ? (int) ($servico['id'] ?? 0) : 0 ?>">
    <?= componente('escolha', ['nome' => 'posto', 'etiqueta' => t('marcar.posto'), 'icone' => 'map-pin', 'vazio' => t('marcar.escolher_posto'), 'espera' => '', 'opcoes' => $opcoesPosto, 'valor' => $posto['id'] ?? null]) ?>
<?php if ($comLocal): ?>
    <button type="button" class="passo-perto" data-localizar hidden data-erro="<?= e(t('marcar.localizacao_erro')) ?>" data-distancia="<?= e(t('marcar.distancia')) ?>"><?= icone('map-pin') ?><?= e(t('marcar.localizacao')) ?></button>
<?php endif ?>
    <?= componente('escolha', ['nome' => 'categoria', 'etiqueta' => t('marcar.categoria'), 'icone' => 'tag', 'vazio' => t('marcar.escolher_categoria'), 'espera' => t('marcar.primeiro_posto'), 'soJs' => true, 'valor' => $escolhido['categoria'] ?? null,
        'opcoes' => array_map(static fn (string $c): array => ['valor' => $c, 'texto' => $c], $categorias)]) ?>
    <?= componente('escolha', ['nome' => 'servico', 'etiqueta' => t('servico.titulo'), 'icone' => 'file-text', 'vazio' => t('marcar.escolher_servico'), 'espera' => t('marcar.primeiro_categoria'), 'valor' => $escolhido['id'] ?? null,
        'opcoes' => array_map(static fn (array $s): array => ['valor' => $s['id'], 'texto' => $s['nome'], 'detalhe' => t('servico.minutos', ['n' => $s['duracao_min']]), 'grupo' => $s['categoria']], $servicos)]) ?>
  </form>
<?php endif ?>
</section>
<?= $postos === [] ? '' : componente('passo-botoes', ['seguinteForm' => 'form-passo']) ?>
