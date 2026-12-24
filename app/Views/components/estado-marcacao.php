<?php
/** @var App\Shared\Enums\EstadoMarcacao $estado */
use App\Shared\Enums\EstadoMarcacao as E;

$cor = match ($estado) {
    E::Reservada => 'text-aviso',
    E::Confirmada => 'text-sucesso',
    E::EmFila => 'text-primary',
    E::EmAtendimento => 'text-primary',
    E::Concluida => 'text-primary',
    E::Incompleta => 'text-aviso',
    E::Ausente => 'text-destructive',
    E::Faltou => 'text-destructive',
    E::Cancelada => 'text-muted-foreground',
    E::Expirada => 'text-muted-foreground',
};
?>
<span class="badge <?= $cor ?>" data-variant="outline"><?= e(t("estado.{$estado->value}")) ?></span>
