<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Services;

use App\Core\Config;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Shared\Formatos;

/** Põe na fila os avisos de uma marcação (SDD 12 §12.2). O envio é feito pelo cron, fora da transacção. */
final class AvisosMarcacao
{
    public function __construct(private readonly NotificacaoService $notificacoes, private readonly Config $config)
    {
    }

    /**
     * @param array<string, mixed> $conta linha de utentes
     * @param array<string, mixed> $marcacao linha do MarcacaoRepository
     * @param array<string, string> $mais outras variáveis do modelo
     * @param string|null $unico chave que impede repetir o mesmo aviso
     */
    public function enviar(string $modelo, array $conta, array $marcacao, array $mais = [], bool $sms = false, ?string $unico = null): void
    {
        $documentos = json_decode($marcacao['documentos_necessarios'] ?? '[]', true);
        // Quem não tem email não pode entrar no portal: em vez do link, leva o telefone do posto.
        $semEmail = ($conta['email'] ?? '') === '';
        $contacto = (string) ($marcacao['posto_telefone'] ?? $marcacao['posto']);
        $variaveis = $mais + [
            'nome' => (string) $conta['nome_completo'],
            'codigo' => (string) $marcacao['codigo'],
            'servico' => $marcacao['servico'] . (($marcacao['medico'] ?? null) === null ? '' : ', ' . t('medico.com', ['nome' => $marcacao['medico']])) . (($marcacao['dependente_id'] ?? null) === null ? '' : ' (' . t('dependentes.para', ['nome' => $marcacao['nome_snapshot']]) . ')'),
            'posto' => (string) $marcacao['posto'],
            'morada' => "{$marcacao['morada']}, {$marcacao['municipio']}",
            'data' => Formatos::dia((string) $marcacao['data']),
            'hora' => substr((string) $marcacao['hora'], 0, 5),
            'documentos' => $documentos === [] ? t('marcacao.sem_documentos') : '- ' . implode("\n- ", $documentos),
            'link_marcacao' => $semEmail ? $contacto : $this->config->get('app.url') . "/conta/marcacoes/{$marcacao['id']}",
            // Directo aos dias livres do mesmo serviço, no mesmo posto
            'link_marcar' => $semEmail ? $contacto : $this->config->get('app.url') . "/marcar?posto={$marcacao['posto_id']}&servico={$marcacao['servico_id']}",
        ];
        $utente = (int) $conta['id'];
        $this->notificacoes->enfileirar($modelo, 'EMAIL', (string) $conta['email'], $variaveis, $utente, (int) $marcacao['id'], $unico === null ? null : "{$unico}:EMAIL");
        if ($sms) {
            // Com acentos, o SMS passa a caber só 70 caracteres por mensagem.
            $simples = array_map(Formatos::semAcentos(...), $variaveis);
            $simples['data'] = date('d/m', (int) strtotime((string) $marcacao['data']));
            $this->notificacoes->enfileirar($modelo, 'SMS', (string) $conta['telemovel'], $simples, $utente, (int) $marcacao['id'], $unico === null ? null : "{$unico}:SMS");
        }
    }
}
