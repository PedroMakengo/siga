<?php /** Textos e estado da senha para js/fila/acompanhar.js. @var array<string, mixed> $senha */ ?>
<script type="application/json" id="textos-senha"><?= json_encode([
    'EM_ESPERA' => t('senha.faltam'), 'proxima' => t('senha.proxima'), 'falta_uma' => t('senha.falta_uma'), 'minutos' => t('senha.minutos'), 'espere' => t('senha.espere'),
    'CHAMADA' => t('senha.chamada'), 'balcao' => t('senha.balcao'), 'EM_ATENDIMENTO' => t('senha.atendimento'), 'CONCLUIDA' => t('senha.terminada'), 'INCOMPLETA' => t('senha.terminada'),
    'TRANSFERIDA' => t('senha.transferida'), 'AUSENTE' => t('senha.ausente'), 'CANCELADA' => t('senha.cancelada'),
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script type="application/json" id="estado-senha"><?= json_encode($senha, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script type="module" src="<?= e(asset('js/fila/acompanhar.js')) ?>"></script>
