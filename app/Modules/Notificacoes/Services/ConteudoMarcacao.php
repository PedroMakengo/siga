<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Services;

use App\Core\Container;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Modules\Marcacao\Services\ComprovativoService;
use App\Modules\Metricas\Services\Filtro;
use App\Modules\Relatorios\Services\RelatorioService;
use App\Shared\Ambito;
use App\Shared\Enums\EstadoMarcacao;
use DateTimeImmutable;
use DateTimeZone;

/** O que um aviso precisa de saber da marcação na altura do envio, que pode ser muito depois de entrar na fila. */
final class ConteudoMarcacao
{
    private const MODELOS = ['marcacao_confirmada', 'marcacao_reagendada', 'marcacao_movida_posto'];

    public function __construct(private readonly MarcacaoRepository $marcacoes, private readonly ComprovativoService $comprovativo, private readonly Container $contentor)
    {
    }

    /** Comprovativo e calendário, com a data em vigor. @return array<string, array{string, string}> nome do ficheiro => [tipo, conteúdo] */
    public function anexos(string $modelo, string $canal, ?int $marcacao, string $chave = ''): array
    {
        if ($modelo === 'agenda_do_dia') {
            return $this->agenda($chave);
        }
        if ($canal !== 'EMAIL' || $marcacao === null || !in_array($modelo, self::MODELOS, true)) {
            return [];
        }
        $m = $this->marcacoes->porId($marcacao);
        if ($m === null || $m['estado'] !== EstadoMarcacao::Confirmada->value) {
            return [];
        }

        return [
            "{$m['codigo']}.pdf" => ['application/pdf', $this->comprovativo->pdf($m)],
            "{$m['codigo']}.ics" => ['text/calendar', $this->comprovativo->calendario($m)],
        ];
    }

    /** @param string $chave `agenda:<posto>:<data>:<funcionário>` @return array<string, array{string, string}> */
    private function agenda(string $chave): array
    {
        [, $posto, $data] = explode(':', $chave);
        $filtro = Filtro::ler(['de' => $data, 'ate' => $data, 'posto_id' => $posto], Ambito::de(['ambito' => 'GLOBAL']));
        // Só aqui, porque os relatórios dependem de serviços que também enviam notificações.
        $relatorios = $this->contentor->get(RelatorioService::class);

        return [$relatorios->nome('agenda', 'pdf', $filtro) => ['application/pdf', $relatorios->pdf('agenda', $filtro)]];
    }

    /** @param string $chave a do lembrete: `lembrete:<id>:<data> <hora>:<canal>` */
    public function lembreteAindaVale(int $marcacao, string $chave): bool
    {
        $m = $this->marcacoes->porId($marcacao);

        return $m !== null && $m['estado'] === EstadoMarcacao::Confirmada->value && str_starts_with($chave, "lembrete:{$marcacao}:{$m['data']} {$m['hora']}:")
            && new DateTimeImmutable("{$m['data']} {$m['hora']}", new DateTimeZone($m['fuso_horario'])) > new DateTimeImmutable();
    }
}
