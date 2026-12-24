<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Canais;

use App\Core\Config;
use App\Core\View;
use PHPMailer\PHPMailer\PHPMailer;

final class EmailCanal implements Canal
{
    public function __construct(private readonly Config $config, private readonly View $view, private readonly MensagensLocais $local)
    {
    }

    /** Com SMTP a mensagem sai mesmo deste servidor. */
    public function saiMesmo(): bool
    {
        return $this->config->get('correio.driver') === 'smtp';
    }

    public function enviar(string $destino, string $assunto, string $corpo, array $anexos = []): void
    {
        $c = (array) $this->config->get('correio');
        if ($c['driver'] !== 'smtp') {
            $this->local->gravar('EMAIL', $destino, "{$assunto}\n\n{$corpo}" . ($anexos === [] ? '' : "\n[Anexos: " . implode(', ', array_keys($anexos)) . ']'));

            return;
        }

        $email = new PHPMailer(true);
        $email->isSMTP();
        $email->Host = $c['host'];
        $email->Port = $c['porta'];
        $email->SMTPAuth = $c['utilizador'] !== '';
        $email->Username = $c['utilizador'];
        $email->Password = $c['senha'];
        $email->SMTPSecure = $c['seguranca'];
        $email->Timeout = 15;
        $email->CharSet = PHPMailer::CHARSET_UTF8;
        $email->setFrom($c['remetente'], (string) $this->config->get('app.nome'));
        $email->addAddress($destino);
        $email->Subject = $assunto;
        $email->isHTML();
        $email->Body = $this->view->pagina('emails/mensagem', ['assunto' => $assunto, 'corpo' => $corpo, 'aplicacao' => (string) $this->config->get('app.nome')], null);
        $email->AltBody = $corpo;
        foreach ($anexos as $nome => [$tipo, $conteudo]) {
            $email->addStringAttachment($conteudo, $nome, PHPMailer::ENCODING_BASE64, $tipo);
        }
        $email->send();
    }
}
