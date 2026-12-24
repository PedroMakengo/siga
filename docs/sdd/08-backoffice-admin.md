# 08 — Backoffice (admin)

Rota base: `/admin`. É uma área separada do portal do utente: tabela `funcionarios` própria, cookie de sessão próprio (`siga_staff`) e 2FA (TOTP) obrigatório para o perfil Administrador.

Layout (estilo do *dashboard* do shadcn): barra lateral recolhível com os módulos, cabeçalho com o **selector de posto** (para quem tem vários), pesquisa global (código da marcação / n.º de documento) e menu do utilizador. Em tablet, a barra lateral passa a `Sheet`.

## 8.1 Perfis e permissões (RBAC)

| Permissão | Admin | Gestor central | Gestor posto | Recepção | Atendente |
|-----------|:-----:|:-----:|:-----:|:-----:|:-----:|
| `dashboard.ver` | ✅ | ✅ (todos) | ✅ (o seu posto) | — | — |
| `agenda.ver` | ✅ | ✅ | ✅ | ✅ | ✅ (o seu serviço) |
| `marcacoes.criar_por_utente` (RF-62) | ✅ | — | ✅ | ✅ | — |
| `marcacoes.cancelar` | ✅ | — | ✅ | ✅ | — |
| `fila.checkin`, `fila.walkin` | ✅ | — | ✅ | ✅ | — |
| `fila.atender` | ✅ | — | ✅ | — | ✅ |
| `postos.gerir` | ✅ | — | ✏️ só o seu (horários, balcões) | — | — |
| `servicos.gerir` | ✅ | — | — | — | — |
| `bloqueios.gerir` | ✅ | — | ✅ | — | — |
| `funcionarios.gerir` | ✅ | — | ✅ (recepção/atendentes do seu posto) | — | — |
| `utentes.ver` / `utentes.bloquear` | ✅ | ✅ / — | ✅ / ✅ | ✅ / — | — |
| `metricas.ver`, `relatorios.exportar` | ✅ | ✅ | ✅ | — | — |
| `parametros.gerir`, `perfis.gerir`, `modelos.gerir` | ✅ | — | — | — | — |
| `auditoria.ver` | ✅ | ✅ | — | — | — |

Âmbito: os perfis `POSTO` só vêem dados dos postos em `funcionario_postos`. Esta regra é aplicada no **repositório** (filtro obrigatório `posto_id IN (...)`), não só na interface.

## 8.2 Módulos e ecrãs

**Estrutura comum:** menu ao lado que se recolhe até ficar só com os ícones (a escolha fica guardada no browser) e um topo estreito com o título, o tema e a conta. No telemóvel, o menu abre por cima da página. É a mesma estrutura da área do utente. Quem não tem `dashboard.ver` começa no seu ecrã: Recepção, Balcão ou Agenda.

### Dashboard (`/admin`)
Cartões KPI de hoje + gráfico da semana + "Agora no posto" (em espera, balcões abertos, espera actual). Detalhe em [10](10-metricas-e-relatorios.md).

### Agenda (`/admin/agenda`)
- Vista **Dia:** os dias da semana com o número de marcações de cada um (sem as canceladas) e a lista por ordem de hora. Hoje, uma linha mostra a hora actual.
- Vista **Semana:** ocupação por hora, com cores e o total de cada dia. No telemóvel abre no dia de hoje.
- Filtros: posto e serviço, que se aplicam ao escolher, e estado, com o número de marcações de cada um. Pesquisa por código, nome ou documento.
- Em cada linha: **Check-in** à vista. Reagendar, comprovativo e cancelar (com motivo) ficam no menu. O nome abre o detalhe, com o histórico.
- Botão **Nova marcação** (RF-62): pesquisa o utente por documento ou cria uma conta mínima. A RN-01 aplica-se da mesma forma.

### Recepção (`/admin/recepcao`)
Trata de quem não se serviu no [aparelho de senhas](09-fila-e-atendimento.md#95-aparelho-de-senhas-aparelhocodigo_postotoken).
- **Com marcação:** campo com foco automático para o leitor de QR ou para escrever o código. Mostra os dados, avisa se a pessoa chegou cedo ou tarde, e Enter emite a senha.
- **Sem marcação:** serviço, com as senhas que restam (RN-21), nome opcional e prioridade (RN-20).
- **Pedidos de prioridade** feitos no aparelho, no topo da página: dar ou recusar.
- **Em espera:** a fila ao vivo (5 s), com o tempo de espera. Permite dar ou tirar a prioridade e ver o talão outra vez.
- **Por chegar:** as marcações de hoje que ainda não fizeram check-in. **Chegou** abre a marcação sem precisar do código.
- Procura pelo nome nas duas listas, e estado do aparelho no topo.

### Balcão (`/admin/balcao`)
Ver [09 — Fila e atendimento](09-fila-e-atendimento.md#92-ecrã-do-atendente).

### Postos (`/admin/postos`)
- Lista com pesquisa, filtro por província e contagem por estado. Um posto inactivo mostra o que falta para abrir (horário, serviços, balcões) e o botão que o activa. O horário mostra o total de horas e uma barra por dia; as vagas mostram a ocupação de cada dia. Formulário em `Tabs`: **Dados** · **Horário** (dias da semana com vários intervalos, botão "Copiar para todos os dias úteis") · **Serviços** (activar no posto, quota walk-in) · **Balcões** (número, serviços que atende) · **Parâmetros locais**.
- Botão **Gerar vagas** (de/até) com pré-visualização: "Vão ser criadas 1 240 vagas em 22 dias".

### Serviços (`/admin/servicos`)

- Lista com pesquisa, filtro por categoria e contagem por estado. A ficha mostra uma amostra do que o utente vê, actualizada enquanto se escreve, e os postos onde o serviço se presta.
- Campos de RF-51. Editor da lista de documentos necessários (adicionar/remover/reordenar).
- Secção **Regras de marcação**: limite por semana (por omissão 1), intervalo mínimo em dias, permite walk-in, idade mínima.
- Ao mudar a duração de um serviço com vagas já geradas: aviso "As vagas futuras sem marcações vão ser regeneradas".

### Bloqueios e feriados (`/admin/bloqueios`)
- Lista separada em **Em curso** e **Marcados**. O formulário tem períodos rápidos (próxima hora, resto de hoje, amanhã). Os feriados vêem-se por ano, com o próximo assinalado; só o administrador os altera.
- Criar bloqueio: posto, serviço (opcional), balcão (opcional), início/fim, motivo.
- Antes de gravar: **pré-visualização do impacto** (n.º de marcações afectadas, lista) e escolha da acção (RN-22: cancelar e notificar / mover para a vaga mais próxima).
- Calendário de feriados nacionais pré-carregado, com feriados provinciais.

### Utentes (`/admin/utentes`)
- Pesquisa por nome, documento, email, telemóvel. Filtros com contagem: suspensas e bloqueadas. Sem pesquisa nem filtro não lista ninguém. Na lista, documento e telemóvel aparecem ocultos.
- Ficha: dados, próximas marcações, histórico, faltas, avaliações. Se a conta estiver suspensa ou bloqueada, um aviso no topo traz o motivo e a acção que o resolve.
- Acções: bloquear/desbloquear, levantar suspensão (com motivo na auditoria), reenviar verificação, anonimizar (pedido de eliminação).

### Funcionários e perfis (`/admin/funcionarios`, `/admin/perfis`)
- CRUD com perfil e postos. Senha inicial gerada e enviada por email, com mudança obrigatória no 1.º login.
- Lista com pesquisa, filtros de perfil e posto, e contagem de activos e inactivos. Cada linha mostra o balcão aberto, a senha provisória por mudar e a última entrada.
- Na ficha, os balcões aparecem por baixo de cada posto escolhido. **Repor acesso** e **Desactivar conta** estão no menu.
- Perfis: um de cada vez, com as permissões agrupadas como o menu e o número de alterações por guardar. **Comparar** mostra a matriz de todos, só para consulta.

### Configurações (`/admin/configuracoes`)
- Parâmetros (tabela de [03 §3.3](03-regras-de-negocio.md#33-parâmetros-configuráveis-tabela-parametros)) por assunto, com descrição, botão para voltar ao valor de origem e lista dos postos com outro valor. Uma linha de tempo mostra o efeito numa marcação. Reduzir o tempo de guarda dos dados pessoais pede confirmação.
- Gateway SMS e SMTP (testar envio).
- Ecrãs de painel TV: gerar token/URL por posto.

### Mensagens (`/admin/modelos`)
- Lista por assunto (marcações, conta do utente, funcionários), com um botão por canal que mostra se está desligado ou alterado.
- Textos dos emails e SMS: editor com variáveis, pré-visualização, contagem de SMS, envio de teste a quem edita e reposição do original. Regras em [12 §12.4](12-notificacoes.md).

### Auditoria (`/admin/auditoria`)
- Lista por dia, filtrável (actor, assunto, acção, período). Cada linha abre com os campos antes e depois, com nomes em vez de números, e leva ao registo e ao seu histórico. Exportação CSV com os dados completos em JSON.

## 8.3 Padrões de interface do backoffice

- Tabelas com paginação no servidor (AJAX), ordenação, filtros guardados na URL e exportação.
- Formulários em `Dialog` para entidades pequenas (balcão, feriado) e em página para as grandes (posto, serviço).
- Toda a eliminação é uma desactivação, com `AlertDialog` de confirmação.
- Feedback: `Toast` em sucesso, erros de validação junto dos campos (422).
- Atalhos de teclado no balcão: `Espaço` = chamar próxima, `R` = rechamar, `F` = terminar.

## 8.4 Estado em 22/12/2026

Todos os módulos obrigatórios estão entregues. As contas suspensas passaram a ser um filtro de **Utentes**. Também estão feitos, com prioridade S, a marcação pelo funcionário (RF-62) e os modelos de mensagem editáveis (RF-65).

Decisões tomadas ao fazer os últimos cinco:

- **Agenda:** a pesquisa procura em todos os dias do posto. Quem só atende e tem balcões atribuídos vê apenas os serviços desses balcões. Cancelar e reagendar pedem `marcacoes.cancelar`, não têm prazo e não gastam os reagendamentos do utente. A RN-01 e a janela de marcação mantêm-se. Ao cancelar indica-se quem pediu, e disso depende a mensagem enviada. O check-in abre a **Recepção** já com a marcação.
- **Nova marcação:** a pessoa procura-se em todas as contas, mas só pelo documento completo, e cada procura fica na auditoria. O email é opcional: sem ele não há login, e os SMS levam o telefone do posto em vez do link. Quem já tem email só o pode mudar por si. A RN-01 e a janela mantêm-se; a suspensão por faltas e a verificação do email só limitam quem marca online.
- **Funcionários:** um gestor de posto só gere pessoas dos seus postos, com perfis que não gerem funcionários. Ninguém altera o próprio perfil nem se desactiva. Desactivar ou repor o acesso termina as sessões.
- **Balcões atribuídos:** sem nenhum, a pessoa pode abrir todos os dos seus postos.
- **Perfis:** o Administrador é fixo. Ninguém altera o próprio perfil nem dá permissões que não tem. As permissões de serviços, parâmetros, perfis, modelos e auditoria só podem ser dadas a perfis de todos os postos.
- **Auditoria:** só leitura. Sem datas mostra os últimos 7 dias. A exportação vai até 20 000 registos e fica ela própria registada.
