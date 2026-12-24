<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Services;

use App\Core\Database;
use App\Modules\Notificacoes\Canais\Canal;
use App\Modules\Notificacoes\Canais\EmailCanal;
use App\Modules\Notificacoes\Canais\SmsCanal;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/** Fila de envios (SDD 12 §12.1): as mensagens são guardadas aqui e enviadas pelo cron. */
final class NotificacaoService
{
    private const ESPERAS_MIN = [1, 5, 15, 60, 240];

    /** Levam um link, um código ou uma senha: o texto é apagado assim que a mensagem sai. */
    private const SENSIVEIS = ['conta_verificar_email', 'conta_recuperar_senha', 'conta_otp', 'conta_criada_posto', 'funcionario_boas_vindas', 'funcionario_acesso_reposto'];

    public function __construct(
        private readonly Database $db,
        private readonly EmailCanal $email,
        private readonly SmsCanal $sms,
        private readonly ConteudoMarcacao $marcacoes,
        private readonly LoggerInterface $log,
    ) {
    }

    /**
     * Sem destino não faz nada: um utente pode não ter email.
     *
     * @param array<string, string> $variaveis
     * @param string|null $unica se já houver uma mensagem com esta chave, não junta outra
     */
    public function enfileirar(
        string $modelo,
        string $canal,
        string $destino,
        array $variaveis,
        ?int $utente = null,
        ?int $marcacao = null,
        ?string $unica = null,
    ): void {
        if ($destino === '') {
            return;
        }
        $linha = $this->db->linha('SELECT assunto, corpo, activo FROM modelos_notificacao WHERE chave = ? AND canal = ?', [$modelo, $canal]);
        if ($linha === null) {
            throw new RuntimeException("Falta o modelo de notificação {$modelo} ({$canal}). Corra `php bin/console seed`.");
        }
        if ((int) $linha['activo'] !== 1) {
            return;
        }

        $this->db->executar(
            'INSERT INTO notificacoes (canal, destino, modelo_chave, utente_id, marcacao_id, chave_unica, assunto, corpo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE id = id',
            [$canal, $destino, $modelo, $utente, $marcacao, $unica, mb_substr(self::preencher((string) $linha['assunto'], $variaveis), 0, 150), self::preencher((string) $linha['corpo'], $variaveis)],
        );
    }

    /** Uma mensagem já escrita, para experimentar um modelo. Não leva anexos. */
    public function enfileirarTeste(string $canal, string $destino, string $assunto, string $corpo): void
    {
        $this->db->inserir('notificacoes', ['canal' => $canal, 'destino' => $destino, 'modelo_chave' => 'teste', 'assunto' => mb_substr($assunto, 0, 150), 'corpo' => $corpo]);
    }

    /** Troca cada {{variável}} pelo seu valor. As que não conhece ficam como estão. @param array<string, string> $variaveis */
    public static function preencher(string $texto, array $variaveis): string
    {
        $trocas = [];
        foreach ($variaveis as $nome => $valor) {
            $trocas['{{' . $nome . '}}'] = $valor;
        }

        return strtr($texto, $trocas);
    }

    /** @return array{enviadas: int, falhadas: int} */
    public function enviarPendentes(int $maximo = 100): array
    {
        $contas = ['enviadas' => 0, 'falhadas' => 0];
        // Os endereços .test não existem: ficam na fila, à vista em /_dev/mensagens, em vez de voltarem como erro.
        $semInventados = $this->email->saiMesmo() ? "AND NOT (canal = 'EMAIL' AND destino LIKE '%.test')" : '';
        $pendentes = $this->db->linhas(
            "SELECT id, canal, destino, modelo_chave, marcacao_id, chave_unica, assunto, corpo, tentativas FROM notificacoes
              WHERE estado = 'PENDENTE' AND (proxima_tentativa_em IS NULL OR proxima_tentativa_em <= NOW()) {$semInventados}
              ORDER BY id LIMIT " . $maximo,
        );

        foreach ($pendentes as $n) {
            // Reserva a mensagem: se dois crons correrem ao mesmo tempo, só um a envia.
            $tentativa = (int) $n['tentativas'];
            $reservada = $this->db->executar(
                "UPDATE notificacoes SET tentativas = tentativas + 1, proxima_tentativa_em = NOW() + INTERVAL ? MINUTE
                  WHERE id = ? AND estado = 'PENDENTE' AND tentativas = ?",
                [self::ESPERAS_MIN[$tentativa] ?? 240, $n['id'], $tentativa],
            )->rowCount() === 1;
            if (!$reservada || $this->descartarLembrete($n)) {
                continue;
            }

            try {
                $this->canal((string) $n['canal'])->enviar((string) $n['destino'], (string) $n['assunto'], (string) $n['corpo'], $this->anexos($n));
                $this->db->executar(
                    "UPDATE notificacoes SET estado = 'ENVIADA', enviada_em = NOW(), erro = NULL, corpo = ? WHERE id = ?",
                    [in_array($n['modelo_chave'], self::SENSIVEIS, true) ? '' : $n['corpo'], $n['id']],
                );
                $contas['enviadas']++;
            } catch (Throwable $erro) {
                $this->db->executar(
                    "UPDATE notificacoes SET erro = ?, estado = IF(tentativas >= ?, 'FALHOU', 'PENDENTE') WHERE id = ?",
                    [mb_substr($erro->getMessage(), 0, 500), count(self::ESPERAS_MIN), $n['id']],
                );
                $this->log->warning('Falhou o envio de uma notificação', ['id' => $n['id'], 'erro' => $erro->getMessage()]);
                $contas['falhadas']++;
            }
        }

        return $contas;
    }

    /**
     * Um lembrete atrasado de uma marcação que já passou, foi cancelada ou mudou de data só ia confundir.
     *
     * @param array<string, mixed> $n
     */
    private function descartarLembrete(array $n): bool
    {
        if ($n['modelo_chave'] !== 'marcacao_lembrete' || $this->marcacoes->lembreteAindaVale((int) $n['marcacao_id'], (string) $n['chave_unica'])) {
            return false;
        }
        $this->db->executar('DELETE FROM notificacoes WHERE id = ?', [$n['id']]);

        return true;
    }

    /**
     * Sem os anexos, o email ainda leva tudo o que é preciso e o link para o comprovativo.
     *
     * @param array<string, mixed> $n
     * @return array<string, array{string, string}>
     */
    private function anexos(array $n): array
    {
        try {
            return $this->marcacoes->anexos((string) $n['modelo_chave'], (string) $n['canal'], $n['marcacao_id'] === null ? null : (int) $n['marcacao_id'], (string) $n['chave_unica']);
        } catch (Throwable $erro) {
            $this->log->error('Não foi possível criar os anexos', ['id' => $n['id'], 'excepcao' => $erro]);

            return [];
        }
    }

    private function canal(string $canal): Canal
    {
        return $canal === 'EMAIL' ? $this->email : $this->sms;
    }
}
