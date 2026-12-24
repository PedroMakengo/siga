<?php
/**
 * @var array<string, mixed>|null $posto null = posto novo
 * @var array<int, string> $entidades
 */
$provincias = require dirname(__DIR__, 4) . '/config/provincias.php';
$campo = static fn (string $nome, array $mais = []): string => componente('campo', $mais + ['nome' => $nome, 'etiqueta' => t("campo.{$nome}"), 'valor' => $posto[$nome] ?? null]);
$obrigatorio = ['atributos' => ['required' => true]];
$fusos = DateTimeZone::listIdentifiers();
$seccoes = [
    'posto.identificacao' => $campo('nome', $obrigatorio)
        . $campo('tipo', ['valor' => $posto['tipo'] ?? 'publico', 'ajuda' => t('posto.tipo_ajuda'), 'opcoes' => array_combine(tipos(), array_map(static fn (string $n): string => t("tipo.{$n}"), tipos()))])
        . $campo('codigo', ['etiqueta' => t('campo.codigo_curto'), 'ajuda' => t('posto.codigo_ajuda'), 'atributos' => ['required' => true, 'maxlength' => 10, 'autocapitalize' => 'characters']])
        . $campo('entidade_id', ['opcoes' => $entidades]),
    'posto.localizacao' => $campo('provincia', ['opcoes' => ['' => t('filtro.escolha')] + array_combine($provincias, $provincias)])
        . $campo('municipio', $obrigatorio) . '<div class="posto-largo">' . $campo('morada', $obrigatorio) . '</div>'
        . $campo('latitude', ['ajuda' => t('posto.coordenadas_ajuda'), 'atributos' => ['inputmode' => 'text']]) . $campo('longitude'),
    'posto.contactos' => $campo('telefone', ['tipo' => 'tel']) . $campo('email', ['tipo' => 'email']),
    'posto.atendimento' => $campo('racio_walkin', ['tipo' => 'number', 'valor' => $posto['racio_walkin'] ?? 4, 'ajuda' => t('posto.racio_ajuda'), 'atributos' => ['min' => 1, 'max' => 50]])
        . $campo('fuso_horario', ['valor' => $posto['fuso_horario'] ?? 'Africa/Luanda', 'opcoes' => array_combine($fusos, $fusos), 'ajuda' => t('posto.fuso_ajuda')]),
];
?>
<div class="posto">
<?php if ($posto !== null): ?>
  <?= componente('posto-cabeca', compact('posto', 'separador', 'separadores', 'global', 'pronto')) ?>
<?php else: ?>
  <a class="gestao-voltar" href="<?= e(url('admin/postos')) ?>"><?= icone('chevron-left') ?><?= e(t('admin.postos')) ?></a>
<?php endif ?>
<?php if ($entidades === []): ?>
  <section class="quadro">
    <p class="fila-vazia"><?= e(t('posto.sem_entidades')) ?></p>
    <p class="text-center"><?= componente('button', ['texto' => t('entidade.titulo'), 'href' => url('admin/entidades')]) ?></p>
  </section>
<?php else: ?>
  <form class="quadro posto-form" novalidate <?= $posto === null ? 'data-api="admin/postos"' : 'data-api="admin/postos/' . (int) $posto['id'] . '" data-metodo="PUT" data-aviso="' . e(t('admin.guardado')) . '"' ?>>
<?php foreach ($seccoes as $titulo => $campos): ?>
    <section class="equipa-seccao"><h2><?= e(t($titulo)) ?></h2><div class="equipa-campos"><?= $campos ?></div></section>
<?php endforeach ?>
    <div class="equipa-enviar"><?= componente('enviar', ['texto' => t($posto === null ? 'posto.criar' : 'admin.guardar')]) ?></div>
  </form>
<?php endif ?>
</div>
