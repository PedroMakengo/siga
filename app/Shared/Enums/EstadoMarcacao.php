<?php

declare(strict_types=1);

namespace App\Shared\Enums;

/** Estados de uma marcação e as passagens permitidas (SDD 03 §3.1). */
enum EstadoMarcacao: string
{
    case Reservada = 'RESERVADA';
    case Confirmada = 'CONFIRMADA';
    case EmFila = 'EM_FILA';
    case EmAtendimento = 'EM_ATENDIMENTO';
    case Concluida = 'CONCLUIDA';
    case Incompleta = 'INCOMPLETA';
    case Ausente = 'AUSENTE';
    case Faltou = 'FALTOU';
    case Cancelada = 'CANCELADA';
    case Expirada = 'EXPIRADA';

    /** RN-01: só as canceladas e as expiradas libertam a semana. */
    public function contaParaLimiteSemanal(): bool
    {
        return !in_array($this, [self::Cancelada, self::Expirada], true);
    }

    /** Hoje a vaga é libertada nos mesmos casos em que a semana o é. */
    public function ocupaVaga(): bool
    {
        return $this->contaParaLimiteSemanal();
    }

    /** Da fila só se cancela no fim do dia, se o posto não chegou a atender. Do atendimento volta-se à fila numa transferência. @return list<self> */
    public function seguintes(): array
    {
        return match ($this) {
            self::Reservada => [self::Confirmada, self::Expirada],
            self::Confirmada => [self::EmFila, self::Faltou, self::Cancelada],
            self::EmFila => [self::EmAtendimento, self::Ausente, self::Cancelada],
            self::EmAtendimento => [self::Concluida, self::Incompleta, self::EmFila],
            default => [],
        };
    }

    public function podePassarA(self $novo): bool
    {
        return in_array($novo, $this->seguintes(), true);
    }
}
