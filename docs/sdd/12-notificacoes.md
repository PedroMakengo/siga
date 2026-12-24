# 12 — Notificações

## 12.1 Canais

| Canal | Implementação | MVP |
|-------|---------------|-----|
| Email | PHPMailer via SMTP (ou API do fornecedor) | ✅ obrigatório |
| SMS | `SmsCanal`: POST em JSON com chave, com endereço e nomes dos campos no `.env` (`SMS_*`); modo `log` em desenvolvimento. Se o fornecedor (D8) pedir outro formato, só muda essa classe | ✅ |
| Push (PWA) | Web Push | Fase 2 |
| WhatsApp | API oficial | Fase 2 |

Todas as mensagens passam pela tabela `notificacoes` (fila) e são enviadas pelo cron `notificacoes:enviar`: até 5 tentativas com espera crescente (1, 5, 15, 60, 240 min). A falha de um envio nunca impede uma marcação.

O PDF e o .ics são criados no envio, com a data em vigor. Um lembrete por enviar é apagado se a marcação já passou, foi cancelada ou mudou de data.

## 12.2 Eventos e modelos

| Chave | Quando | Email | SMS |
|-------|--------|:-----:|:---:|
| `conta_verificar_email` | Registo | ✅ | — |
| `conta_criada_posto` | Conta criada, ou email acrescentado, por um funcionário (RF-62). Leva o link para definir a senha, válido 24 h | ✅ | — |
| `conta_otp` | Verificação do telemóvel | — | ✅ |
| `conta_recuperar_senha` | Pedido de recuperação | ✅ | — |
| `marcacao_confirmada` | Confirmação | ✅ (com PDF + .ics) | ✅ |
| `marcacao_reagendada` | Reagendamento | ✅ | ✅ |
| `marcacao_cancelada_utente` | Cancelamento pelo utente | ✅ | — |
| `marcacao_cancelada_posto` | Bloqueio / fecho (RN-22) | ✅ | ✅ |
| `marcacao_movida_posto` | Movida automaticamente (RN-22) | ✅ | ✅ |
| `marcacao_lembrete` | 24 h antes | ✅ | ✅ |
| `marcacao_falta` | Marcada como falta | ✅ | — |
| `conta_suspensa` | 3.ª falta (RN-06) | ✅ | ✅ |
| `avaliacao_pedido` | 1 h depois do atendimento | ✅ | — |
| `agenda_do_dia` | Todos os dias às 06:00, aos gestores de posto (PDF) | ✅ | — |
| `exportacao_pronta` | Relatório grande concluído | ✅ | — |
| `funcionario_boas_vindas` | Criação de funcionário | ✅ | — |
| `funcionario_acesso_reposto` | Reposição do acesso, com nova senha provisória | ✅ | — |

## 12.3 Exemplos de texto

**SMS — confirmação** (todos os SMS: até 160 caracteres e sem acentos, para custarem um só; por isso não levam o serviço nem os documentos, que estão no link):
```
SIGA: Marcacao {{codigo}}: {{data}} as {{hora}}, {{posto}}. Ver ou cancelar: {{link_marcacao}}
```

**SMS — lembrete**:
```
SIGA: Lembrete - {{data}} as {{hora}}, {{posto}}. Chegue 10 min antes. Cancelar: {{link_marcacao}}
```

O endereço do site (`APP_URL`) e o nome do posto, somados, têm de ficar até 70 caracteres. Acima disso, a confirmação passa a contar como 2 SMS.

**Email — confirmação** (assunto: *"Marcação confirmada — {{servico}}, {{data}} às {{hora}}"*): saudação, cartão com código, data/hora, posto com morada e link para o mapa, lista de documentos, QR, botões "Ver marcação" e "Cancelar", notas sobre a tolerância e as faltas.

## 12.4 Edição dos textos (RF-65)

Os textos editam-se em **Mensagens** (`/admin/modelos`, permissão `modelos.gerir`). Os originais e as variáveis de cada mensagem estão em `config/modelos.php`; o `seed` copia para a base de dados os que faltarem.

- As mudanças valem para as mensagens criadas a partir daí. As que já estão na fila seguem com o texto antigo.
- Só se aceitam as variáveis que o sistema preenche nessa mensagem. O link, o código ou a senha não podem faltar no texto nem aparecer no assunto.
- As mensagens com variáveis obrigatórias (acesso à conta e alerta de login bloqueado) não se podem desligar.
- Limites: assunto até 150 caracteres, email até 5000, SMS até 480. A pré-visualização conta os SMS com dados de exemplo: 160 caracteres cada, ou 70 se houver letras fora do alfabeto GSM (`ã`, `ç`, `ê`…).
- O teste vai só para o email ou telemóvel de quem o pede, até 10 por hora, e segue pela fila.
- Alterar e repor ficam na auditoria, com o texto de antes e de depois.

Variáveis disponíveis nas mensagens de marcação: `{{nome}}`, `{{codigo}}`, `{{servico}}`, `{{posto}}`, `{{morada}}`, `{{data}}`, `{{hora}}`, `{{documentos}}`, `{{link_marcacao}}`, `{{suspenso_ate}}`, `{{link_marcar}}` (dias livres do mesmo serviço e posto), `{{data_anterior}}`, `{{hora_anterior}}`, `{{faltas}}`, `{{faltas_limite}}`.
