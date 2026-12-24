# 03 — Regras de negócio

## 3.1 Estados de uma marcação

```
                 ┌──────────── expira (10 min) ───────────┐
                 │                                        ▼
[RESERVADA] ──confirmar──► [CONFIRMADA] ──check-in──► [EM_FILA] ──chamar──► [EM_ATENDIMENTO] ──terminar──► [CONCLUIDA]
                               │   │                     │                                   └──► [INCOMPLETA] (falta documentação)
                               │   │                     └── não responde a 3 chamadas ──► [AUSENTE]
                               │   └── passou a hora + tolerância sem check-in (cron) ──► [FALTOU]
                               └── utente/posto cancela ──► [CANCELADA]
[RESERVADA] ──expira──► [EXPIRADA]
```

| Estado | Conta para o limite semanal (RN-01)? | Ocupa a vaga? |
|--------|:---:|:---:|
| `RESERVADA` | Sim | Sim (temporariamente) |
| `CONFIRMADA` | **Sim** | Sim |
| `EM_FILA`, `EM_ATENDIMENTO` | **Sim** | Sim |
| `CONCLUIDA`, `INCOMPLETA` | **Sim** (já usou a semana) | Sim |
| `FALTOU`, `AUSENTE` | **Sim** (penalização, ver RN-06) | Sim |
| `CANCELADA` | **Não** | Não (volta a ficar livre) |
| `EXPIRADA` | **Não** | Não |

## 3.2 Regras

### RN-01 — Uma marcação por serviço, por semana, por conta ⭐

> Uma conta de utente **não pode ter mais de 1 marcação para o mesmo serviço na mesma semana**. Para marcar outra vez esse serviço nessa semana, tem de **cancelar primeiro** a marcação anterior.

**Definição de "semana"** (padrão do sistema; ver [decisões em aberto](15-decisoes-em-aberto.md#d1)):
- Semana civil ISO-8601, **de segunda a domingo**, calculada pela **data da marcação** (o dia em que o utente vai ao posto), não pela data em que marcou.
- Chave da regra: `(utente_id, servico_id, ano_semana_iso)`, ex.: `(1532, 7, 202651)`.
- O serviço é o mesmo **independentemente do posto**: quem já tem "Renovação de BI" em Luanda na semana 51 não pode marcar "Renovação de BI" em Benguela na mesma semana.
- Serviços **diferentes** na mesma semana são permitidos (ex.: "Passaporte" na terça e "Registo de nascimento" na quarta).
- O parâmetro `limite_semanal` do serviço vale 1 por omissão. O administrador pode subir o valor ou desligar a regra num serviço (`0` = sem limite), por exemplo para "Entrega de documentos".

**Comportamento na interface**
1. Ao escolher posto + serviço, o sistema verifica logo se o utente já tem marcação nesse serviço. Se tiver, mostra um aviso com a data/hora da marcação existente.
2. No calendário, os dias das semanas em que o limite já está atingido aparecem desactivados, com o texto: *"Já tem uma marcação para este serviço nesta semana (Qui, 17/12 às 09:30)."*
3. O utente pode clicar em **"Cancelar a marcação anterior"** (confirmação num diálogo). A semana fica livre e o calendário é actualizado por AJAX.
4. Se o utente quer apenas mudar a data, o sistema sugere **Reagendar** (RN-04), que é mais simples.

**Garantia técnica** (não basta validar na interface)
- Validação no serviço de domínio `MarcacaoService::criar()` dentro de uma transacção com `SELECT … FOR UPDATE`.
- **Índice único na base de dados**, para que nem dois pedidos simultâneos (dois separadores, duplo clique, script) passem a regra:
  ```sql
  ordem_semanal TINYINT UNSIGNED NULL,  -- 1..limite_semanal; NULL = não conta
  UNIQUE KEY uq_limite_semanal (utente_id, servico_id, ano_semana, ordem_semanal)
  ```
  Ao criar a marcação, a aplicação grava em `ordem_semanal` o primeiro número livre entre 1 e `limite_semanal` (com `limite_semanal = 1` é sempre `1`). Ao cancelar ou expirar, grava `NULL`. Como o MySQL aceita vários `NULL` num índice único, as marcações canceladas/expiradas e os serviços sem limite não bloqueiam. Se dois pedidos tentarem a mesma ordem ao mesmo tempo, o segundo falha com erro de chave duplicada (1062), que a aplicação traduz em `LIMITE_SEMANAL_ATINGIDO`.
- Mensagem da API: `409 LIMITE_SEMANAL_ATINGIDO`, com os dados da marcação em conflito (ver [06](06-api-ajax.md)).

**Exemplos**

| Marcação existente | Nova tentativa | Resultado |
|---|---|---|
| BI — Ter 15/12 (sem. 51) CONFIRMADA | BI — Sex 18/12 (sem. 51) | ❌ Bloqueado: cancelar ou reagendar a de 15/12 |
| BI — Ter 15/12 (sem. 51) CANCELADA | BI — Sex 18/12 (sem. 51) | ✅ Permitido |
| BI — Sex 18/12 (sem. 51) CONFIRMADA | BI — Seg 21/12 (sem. 52) | ✅ Permitido (outra semana), mas ver RN-09 |
| BI — Ter 15/12 (sem. 51) CONCLUIDA | BI — Qui 17/12 (sem. 51) | ❌ Bloqueado: a semana já foi usada |
| BI — Ter 15/12 (sem. 51) CONFIRMADA | Passaporte — Ter 15/12 | ✅ Permitido (serviço diferente) |
| BI — Ter 15/12, posto Luanda | BI — Qua 16/12, posto Benguela | ❌ Bloqueado (a regra é por serviço, não por posto) |

### RN-02 — Cancelar para libertar a semana
- O cancelamento pelo utente passa a marcação a `CANCELADA`, liberta logo a vaga e a semana, e fica na auditoria.
- O cancelamento é sempre explícito (diálogo de confirmação). O sistema **nunca** cancela a marcação anterior sozinho.

### RN-03 — Antecedência para cancelar
- O utente cancela online até **2 h antes** da hora marcada (parâmetro `cancelamento_min_horas`).
- Depois desse limite, o botão fica desactivado com o texto "Contacte o posto". O funcionário ainda pode cancelar no backoffice.

### RN-04 — Reagendar
- Reagendar muda a data/hora de uma marcação `CONFIRMADA` sem criar uma nova marcação (mantém o código e o histórico).
- O reagendamento é atómico: a nova vaga é ocupada e a antiga libertada **na mesma transacção**.
- Se a nova data cair noutra semana, a regra RN-01 é verificada para essa semana (excluindo a própria marcação).
- Máximo de **2 reagendamentos** por marcação (parâmetro `max_reagendamentos`). Depois disso, só cancelando.
- Respeita o mesmo limite de antecedência de RN-03.

### RN-05 — Janela de marcação
- Antecedência mínima: **24 h** (parâmetro `antecedencia_min_horas`). Não se marca para hoje.
- Antecedência máxima: **30 dias** (parâmetro `antecedencia_max_dias`). As vagas abrem todos os dias às **00:00** para o dia D+30 (janela deslizante). Isto evita que todas as vagas do mês desapareçam no mesmo minuto.
- Só aparecem dias em que o posto está aberto, o serviço está activo nesse posto e há vagas.

### RN-06 — Faltas
- Sem check-in até **15 min** depois da hora marcada (parâmetro `tolerancia_atraso_min`), o cron passa a marcação a `FALTOU`.
- **3 faltas em 90 dias** suspendem a possibilidade de marcar online durante **30 dias** (parâmetros configuráveis). O utente é avisado por email. O gestor pode levantar a suspensão. No posto, um funcionário pode marcar por uma pessoa suspensa (RF-62).
- Ao chegar atrasado dentro da tolerância, o utente faz check-in normalmente, mas perde a prioridade de hora (entra como walk-in com prioridade de marcado).

### RN-07 — Reserva temporária
- Ao escolher a hora, cria-se uma marcação `RESERVADA` com `expira_em = agora + 10 min`.
- Se o utente não confirmar, o cron (a cada minuto) ou a próxima consulta de disponibilidade passa a `EXPIRADA` e liberta a vaga.
- Um utente só pode ter **1 reserva temporária** de cada vez. Uma nova reserva cancela a anterior.

### RN-08 — Capacidade das vagas
- Uma **vaga** = (posto, serviço, data, hora de início). Capacidade = n.º de balcões que atendem esse serviço nesse intervalo.
- As horas são geradas com passo igual à duração do serviço (ex.: 15 min → 08:00, 08:15, 08:30…).
- A capacidade pode ser reduzida pelo gestor (ex.: 1 balcão em formação) e reservada em parte para walk-in (RN-21).
- A ocupação é controlada com `vagas.ocupadas` e um `UPDATE … SET ocupadas = ocupadas + 1 WHERE id = ? AND ocupadas < capacidade` (afectou 0 linhas = esgotada).

### RN-09 — Marcações em dias seguidos (anti-açambarcamento)
- Configurável: intervalo mínimo entre duas marcações do mesmo serviço (`intervalo_min_dias`, por omissão 0 = desligado). Com 7, a regra fica "1 marcação a cada 7 dias" em vez de semana civil (ver decisão D1).

### RN-10 — Unicidade da conta
- Email único, telemóvel único, **tipo + n.º de documento único**. Isto impede alguém de criar várias contas para contornar a RN-01.
- Validação do formato do BI angolano (`^\d{9}[A-Z]{2}\d{3}$`) e do passaporte. Os formatos ficam numa tabela configurável por tipo de documento.

### RN-11 — Conta verificada
- Só contas com email verificado (e telemóvel verificado, se RF-03 estiver activo) podem marcar.
- A marcação feita por um funcionário (RF-62) não exige email verificado: foi ele que identificou a pessoa pelo documento.
- Contas não verificadas há mais de 7 dias, e sem marcações, são eliminadas pelo cron.

### RN-12 — Dados da marcação congelados
- A marcação guarda uma cópia do nome e do documento do utente na altura da marcação (`nome_snapshot`, `documento_snapshot`). Se o utente mudar o perfil, o comprovativo continua válido e a auditoria fica coerente.

### RN-20 — Ordem de chamada na fila
1. Marcados cuja hora já chegou (ordenados pela hora marcada, depois pela hora de check-in).
2. Prioritários (grávidas, idosos ≥ 65, pessoas com deficiência) — definido na recepção. No aparelho de senhas a pessoa só o pode pedir.
3. Walk-in, por ordem de emissão da senha.
- Regra de equidade: a cada **N** chamadas de marcados, 1 chamada de walk-in (parâmetro `racio_walkin`, por omissão 4:1), para que os walk-in não esperem para sempre.

### RN-21 — Quota de walk-in
- Cada serviço/posto tem uma quota diária de senhas presenciais sem marcação (ex.: 20 % da capacidade, ou 30 senhas).
- Esgotada a quota, a recepção vê "Sem senhas presenciais. Marque online." e o sistema sugere a primeira vaga disponível.

### RN-22 — Fecho do posto com marcações
- Ao criar um bloqueio sobre marcações já confirmadas, o gestor tem de escolher entre: (a) cancelar e notificar, com link prioritário para reagendar; (b) mover automaticamente para a vaga livre mais próxima e notificar.
- As marcações canceladas pelo posto **não contam** para RN-01 nem para RN-06.

## 3.3 Parâmetros configuráveis (tabela `parametros`)

| Chave | Valor por omissão | Âmbito |
|-------|-------------------|--------|
| `limite_semanal` | 1 | por serviço |
| `intervalo_min_dias` | 0 | por serviço |
| `antecedencia_min_horas` | 24 | global / posto |
| `antecedencia_max_dias` | 30 | global / posto |
| `cancelamento_min_horas` | 2 | global |
| `max_reagendamentos` | 2 | global |
| `reserva_temporaria_min` | 10 | global |
| `tolerancia_atraso_min` | 15 | global / posto |
| `faltas_limite` / `faltas_janela_dias` / `suspensao_dias` | 3 / 90 / 30 | global |
| `racio_walkin` | 4 | posto |
| `quota_walkin_pct` | 20 | por serviço no posto |
| `lembrete_horas_antes` | 24 | global |
