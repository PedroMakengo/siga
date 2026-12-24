# 16 — Vários tipos de estabelecimento, e as clínicas

> **Estado em 24/12/2026:** fases A, B e C feitas, com as fotografias actuais do SIGA. Antes de receber pacientes reais falta a validação dos textos legais por um jurista (16.4).

**Um só SIGA.** Há um endereço, uma base de dados e uma conta por pessoa. Dentro dele cabem postos públicos, clínicas, salões, restaurantes e outros estabelecimentos. O que muda de um para outro são os serviços. Nas clínicas há ainda a escolha do médico e os cuidados com os dados de saúde.

Até 24/12/2026 cada clínica era uma instalação à parte (`NEGOCIO=clinica`). Isso acabou.

## 16.1 O que se aproveita

Contas, vagas, reserva temporária, confirmação, reagendamento, cancelamento, lembretes, faltas, check-in por QR, senhas, painel, métricas, relatórios, perfis e auditoria.

Correspondência dos conceitos:

| No SIGA | Na clínica |
|---|---|
| Entidade | Grupo ou empresa |
| Posto | Clínica (ou unidade) |
| Balcão | Consultório |
| Serviço | Consulta ou exame |
| Categoria | Especialidade |
| Utente | Paciente |
| Atendente | Médico ou técnico |

## 16.2 Fase A — Tipo de negócio

- **RF-68** — Cada estabelecimento e cada categoria de serviços tem um **tipo**: serviços públicos, saúde, beleza, restaurantes, banca e seguros, oficinas ou outros. A lista está em `config/tipos.php`. Um estabelecimento só presta serviços do seu tipo, e o tipo não muda enquanto tiver serviços.
- **RF-69** — O utente filtra por tipo na página Estabelecimentos, na página Serviços e no primeiro passo da marcação. Só aparecem os tipos que têm estabelecimentos.
- **RF-70** — O site e as mensagens usam palavras que servem a todos. Um tipo pode ter palavras suas em `lang/tipos/<tipo>.php`, só com as chaves que mudam: servem às páginas de um estabelecimento desse tipo e a quem só trabalha nesse tipo. Hoje só a saúde as tem.
- **RF-71** — A demonstração (`seed --demo`) traz três postos, três clínicas, um salão e um restaurante.

As regras de dados de saúde seguem o tipo do estabelecimento (`de_saude()`), nunca a instalação. Coluna `tipo` em `postos` e `categorias_servico`, na migração `018_tipos_de_estabelecimento.sql`.

## 16.3 Fase B — Médicos

### Requisitos

- **RF-72** — Ficha do profissional: nome, especialidade, número da Ordem, fotografia, consultas que faz, clínicas onde trabalha e, se tiver acesso ao SIGA, a conta de funcionário.
- **RF-73** — Horário semanal por profissional e por clínica, dentro do horário da clínica. Ausências e férias usam os bloqueios existentes (RN-22), com aviso aos pacientes.
- **RF-74** — No assistente, depois da consulta e da clínica, o paciente escolhe um médico ou **"O primeiro disponível"**. As consultas sem médico obrigatório, como as análises, saltam este passo.
- **RF-75** — A Agenda filtra por médico. O médico vê só a sua agenda.
- **RF-76** — A senha do paciente com marcação é chamada pelo seu médico. As senhas sem médico continuam na fila comum.
- **RF-77** — Métricas e relatórios por médico.

### Regras

- **RN-23 — Um médico, um paciente de cada vez.** Duas marcações activas do mesmo médico nunca se sobrepõem, mesmo que sejam de consultas ou clínicas diferentes.
- **RN-24 — O primeiro disponível** é atribuído ao médico com menos marcações nesse dia. Em caso de empate, ao de menor número interno. O paciente vê o nome antes de confirmar.
- **RN-25 — Trocar de médico** depois de marcado: só a clínica o pode fazer, para um médico que faça a mesma consulta e esteja livre. O paciente é avisado.
- O limite semanal (RN-01) passa a 0, sem limite, nas consultas da clínica. Já é configurável por serviço.

### Dados

| Tabela | Conteúdo |
|---|---|
| `profissionais` | nome, especialidade, numero_ordem, fotografia, funcionario_id (opcional), activo |
| `profissional_servicos` | profissional_id, servico_id |
| `horarios_profissional` | profissional_id, posto_id, dia_semana, hora_inicio, hora_fim |
| `servicos` | mais `com_profissional` (0 por omissão) |
| `vagas` | mais `profissional_id` (0 = sem médico), que entra na chave `uq_vaga` |
| `marcacoes`, `bloqueios` | mais `profissional_id` (opcional) |

### Porque é que a RN-23 precisa de cuidado

Hoje a capacidade de uma hora é o número de balcões que fazem o serviço, contado serviço a serviço. Um médico que faça "Consulta geral" e "Consulta de rotina" teria uma vaga em cada uma à mesma hora, e podiam ser as duas marcadas.

Por isso, ao reservar, reagendar ou trocar de médico, a transacção tranca primeiro a linha do profissional e procura outra marcação activa que se sobreponha, incluindo reservas por expirar. A lista de horas livres esconde também essas horas, mas é a transacção que garante a regra.

### Como ficou

- **Vagas.** Cada médico tem as suas, com um lugar por hora: o horário dele cruzado com o da clínica. O tecto diário e a quota dos sem-marcação são repartidos pelos médicos. Uma consulta com `com_profissional = 1` e sem médicos não tem vagas.
- **Ordem das trancas.** Utente, serviço, posto, médico e, por fim, as vagas por número. É sempre a mesma, para dois pedidos não ficarem à espera um do outro.
- **O primeiro disponível.** O paciente vê o nome em cada hora. Se esse médico for ocupado entretanto, fica com outro que esteja livre à mesma hora e vê o nome novo ao confirmar.
- **Fila.** O médico chama os seus pacientes em qualquer consultório que abra. Das senhas sem médico, só chama as das consultas que faz, e o ecrã diz quais são nesse consultório. As análises precisam de alguém da equipa sem ficha de médico. Se o médico não tiver conta no SIGA, os pacientes dele ficam na fila do consultório, para outra pessoa os chamar.
- **Agenda.** Quem tem ficha de médico vê só as suas marcações, a não ser que o perfil também permita cancelá-las, como o do gestor.
- **Quem gere.** Os dados de um médico só são alterados por quem gere todas as clínicas onde ele trabalha. O horário numa clínica é alterado por quem gere essa clínica.
- **Fotografias.** Ficam em `storage/fotografias`, cortadas em quadrado e gravadas de novo pelo servidor, o que apaga os dados escondidos no ficheiro.
- **Desactivar** um médico só é possível sem marcações futuras.
- **Limitação.** A ocupação por consulta conta o mesmo tempo do médico em cada consulta que ele faz, por isso o total da clínica fica abaixo do real. A ocupação por médico é a correcta.

## 16.4 Fase C — Dados de saúde

Os dados de saúde são dados sensíveis na Lei 22/11. Antes de uma clínica usar o SIGA com pacientes reais:

- **RF-78** *(feito na fase A)* — O SMS e o assunto do email não dizem a especialidade nem o nome da consulta. Só a clínica, a data, a hora e o código.
- **RF-79** — O painel da sala de espera mostra a senha e o consultório, nunca o nome do paciente nem a consulta.
- **RF-80** — As observações do paciente só são vistas pela recepção da clínica e pelo médico da marcação. Quem as abre fica na auditoria.
- **RF-81** — Consentimento próprio para dados de saúde, à parte dos termos.
- **RF-82** — Marcação para um filho ou outra pessoa a cargo. Sem isto não há pediatria.

Os textos legais e o enquadramento junto da Agência de Protecção de Dados são validados por um jurista. **Continua por fazer.**

**Como ficou:**

- **Ecrãs públicos.** O painel, o acompanhamento da senha no telemóvel e o ecrã de auto-atendimento não dizem o nome nem a consulta marcada.
- **Observações.** O texto só sai do servidor quando alguém carrega em **Ver as observações**, e fica na auditoria. Vêem-nas quem faz check-in nessa clínica e o médico da marcação; sem médico marcado, quem estiver a atender o paciente. O gestor central e o administrador não. Saem também da agenda e dos relatórios.
- **Consentimento.** Pede-se na primeira marcação numa clínica, e não no registo. Sem ele não se marca numa clínica, nem pelo telefone; nos outros estabelecimentos não é preciso. Retira-se em **Segurança**, depois de canceladas as marcações por atender em clínicas.
- **Pessoas a cargo.** Até 15 por conta, juntadas na área do paciente, ao confirmar ou na recepção. A idade mínima é a do paciente. Sem documento próprio, usa-se o do responsável. O limite semanal conta por conta, e não por pessoa.
- **Direitos.** A exportação e a eliminação da conta incluem as pessoas a cargo.

Tabelas e colunas na migração `017_dados_de_saude.sql`: `dependentes`, `marcacoes.dependente_id` e `utentes.consentiu_saude_em`.

## 16.5 O que fica fora

- Processo clínico, receitas, resultados de exames e diagnósticos. O SIGA marca e chama; não guarda informação clínica.
- Triagem de urgências.
- Seguros e pagamentos. Podem vir depois, com o pagamento online já previsto na [Fase 2](14-plano-de-entregas.md).

## 16.6 Critérios de aceitação

| # | Critério |
|---|---|
| CA-C1 | Com a mesma conta, um utente marca num posto, numa clínica e num salão, no mesmo endereço |
| CA-C2 | Nenhum estabelecimento pode prestar serviços de outro tipo |
| CA-C3 | Vinte pedidos ao mesmo tempo para o mesmo médico e hora, em duas consultas diferentes, dão uma só marcação |
| CA-C4 | Um médico de férias não aparece com horas livres, e as marcações dele entram no tratamento de conflitos |
| CA-C5 | O médico só chama os seus pacientes e as senhas sem médico das consultas que faz |
| CA-C6 | Nenhum SMS nem ecrã público mostra a consulta marcada |

## 16.7 Pontos por confirmar

Cada um tem uma proposta por omissão, usada no resto do documento.

1. **Uma instalação por clínica, ou várias clínicas na mesma plataforma?** Decidido em 24/12/2026: todos os estabelecimentos no mesmo SIGA.
2. **O paciente pode escolher o médico?** Proposta: sim, com "O primeiro disponível" como primeira opção.
3. **O registo continua a pedir o documento de identificação?** Proposta: sim, evita processos trocados na recepção.
4. **Os sem-marcação são aceites?** Proposta: sim, na fila comum, como hoje.
