# O fluxo e os módulos do SIGA

Como o SIGA funciona do princípio ao fim, quem faz o quê e em que ecrã. A [apresentação em PowerPoint](apresentacao/siga-apresentacao.pptx) e o [vídeo](apresentacao/siga-apresentacao.mp4) (3 min 6 s) mostram este mesmo percurso.

O vídeo mostra vários tipos de estabelecimento e, como este documento, segue uma clínica do princípio ao fim. No mesmo SIGA, com o mesmo endereço e a mesma conta, há também postos públicos, salões, restaurantes e outros estabelecimentos: o fluxo é igual e só mudam os serviços.

## O percurso de uma consulta

| Etapa | Quem | O que acontece | Onde |
|---|---|---|---|
| **1. Marcar** | Paciente | Cria a conta, escolhe a clínica, a consulta, o médico, o dia e a hora. Pode marcar para um filho ou outra pessoa a seu cargo e deixar observações. A hora fica guardada 10 minutos enquanto confirma. | `/registo`, `/marcar` |
| | Recepção | Marca por quem telefona ou aparece sem conta. | `/admin/agenda/nova` |
| **2. Confirmar** | Sistema | Gera o código e o QR, envia email com PDF e SMS, e manda um lembrete 24 horas antes. O paciente pode reagendar ou cancelar. | `/conta/marcacoes` |
| **3. Chegar** | Recepção | Lê o QR ou escreve o código, confirma os dados e emite a senha. | `/admin/recepcao` |
| | Paciente | Ou tira a senha sozinho, com ou sem marcação. | `/aparelho/{clínica}` |
| **4. Esperar** | Paciente | Vê no telemóvel quantas pessoas faltam. O ecrã actualiza-se de 10 em 10 segundos. | `/fila/{código do talão}` |
| | Sala | O painel mostra as chamadas, com toque e voz. | `/painel/{clínica}` |
| **5. Ser atendido** | Médico | Chama a senha, inicia, lê as observações e conclui. Pode chamar outra vez, marcar ausente, transferir ou registar que falta um documento. | `/admin/balcao` |
| **6. Medir** | Paciente | Recebe por email um pedido de avaliação, de 1 a 5. | `/conta/marcacoes` |
| | Gestão | Vê tempos de espera, faltas, ocupação e satisfação. Descarrega os relatórios. | `/admin/metricas`, `/admin/relatorios` |

## Os estados de uma marcação

```mermaid
stateDiagram-v2
    [*] --> Reservada: escolhe a hora
    Reservada --> Confirmada: confirma
    Reservada --> Expirada: passam 10 min
    Confirmada --> Em_fila: check-in
    Confirmada --> Cancelada: paciente ou clínica
    Confirmada --> Faltou: não fez check-in a tempo
    Em_fila --> Em_atendimento: é chamada
    Em_fila --> Ausente: não responde a 3 chamadas
    Em_atendimento --> Concluida: termina
    Em_atendimento --> Incompleta: falta documentação
```

As regras completas estão em [03 — Regras de negócio](sdd/03-regras-de-negocio.md).

## Os módulos

### Do paciente

| Módulo | Endereço | Para que serve |
|---|---|---|
| Site | `/` | Consultas, clínicas, ajuda e procura de vagas |
| Conta | `/registo`, `/entrar` | Registo por etapas, verificação do email, recuperação da senha |
| Marcar | `/marcar` | O assistente de quatro passos |
| Início | `/conta` | A próxima consulta, o código QR e a lista do que levar |
| Marcações | `/conta/marcacoes` | Detalhe, comprovativo, calendário, reagendar, cancelar e avaliar |
| Dependentes | `/conta/dependentes` | As pessoas para quem também marca |
| Dados e segurança | `/conta/perfil`, `/conta/seguranca` | Contactos, senha, cópia dos dados e fecho da conta |

### Do atendimento

| Módulo | Endereço | Quem usa |
|---|---|---|
| Recepção | `/admin/recepcao` | Recepção: check-in, senhas sem marcação, prioridades |
| Consultório | `/admin/balcao` | Médico: chamar e atender |
| Painel da sala | `/painel/{clínica}` | Televisão, sem login, com um endereço próprio |
| Aparelho de senhas | `/aparelho/{clínica}` | Ecrã táctil na entrada, com um endereço próprio |

### Da gestão

| Módulo | Endereço | Para que serve |
|---|---|---|
| Início | `/admin` | O dia em directo e o que precisa de atenção |
| Agenda | `/admin/agenda` | Marcações por dia e por semana, por médico e por consulta |
| Médicos | `/admin/medicos` | Ficha, consultas e horário em cada clínica. As vagas saem daqui |
| Consultas | `/admin/servicos` | Duração, especialidade e o que levar |
| Clínicas | `/admin/postos` | Horário, consultórios, painel e aparelho |
| Bloqueios e feriados | `/admin/bloqueios` | Férias, obras e feriados, com aviso a quem já tinha marcado |
| Pacientes | `/admin/utentes` | Procura, histórico, faltas e suspensões |
| Funcionários | `/admin/funcionarios` | Contas da equipa, clínicas e consultórios |
| Perfis | `/admin/perfis` | O que cada função pode ver e fazer |
| Mensagens | `/admin/modelos` | Textos dos emails e SMS |
| Configurações | `/admin/configuracoes` | Antecedência, tolerância, faltas, lembretes e prazos |
| Auditoria | `/admin/auditoria` | Quem fez o quê e quando |
| Métricas | `/admin/metricas` | Espera, faltas, ocupação e satisfação |
| Relatórios | `/admin/relatorios` | PDF e Excel |

## Quem vê o quê

É o ponto de partida. Muda-se em Perfis.

| | Administrador | Gestor central | Gestor de clínica | Recepção | Médico |
|---|:-:|:-:|:-:|:-:|:-:|
| Início e métricas | ✅ | ✅ | a sua clínica | — | — |
| Agenda | ✅ | ✅ | a sua clínica | a sua clínica | as suas consultas |
| Recepção | ✅ | — | ✅ | ✅ | — |
| Consultório | ✅ | — | ✅ | — | ✅ |
| Pacientes | ✅ | só ver | ✅ | só ver | — |
| Médicos, funcionários e bloqueios | ✅ | — | a sua clínica | — | — |
| Consultas, perfis, mensagens e configurações | ✅ | — | — | — | — |
| Auditoria | ✅ | ✅ | — | — | — |

## Experimentar o percurso inteiro

1. Abra <http://localhost/agendamento-inteligente>.
2. As contas de cada perfil estão em `storage/contas-de-teste.md`.
3. Para poder marcar para o próprio dia, entre como administrador e ponha a antecedência mínima a 0 em Configurações.
4. Entre como paciente e marque uma consulta para hoje. Guarde o código.
5. Noutra janela, entre como recepção, escreva o código e emita a senha. Se for cedo demais, a recepção é avisada e decide.
6. Abra o painel: o endereço cria-se em Clínicas, no separador do painel. Carregue em **Começar** para ligar o som.
7. Entre como médico, abra o consultório e chame a senha.
8. Volte à conta do paciente e avalie. Os números aparecem em Métricas ao fim de 15 minutos no máximo, com o `cron` a correr.

## O que fica para depois

Estão no [plano de entregas](sdd/14-plano-de-entregas.md) como 2.ª fase e **ainda não existem**: lista de espera com aviso, check-in à distância, pagamentos, aplicação nativa, WhatsApp e avisos do browser, outras línguas e previsão da procura.
