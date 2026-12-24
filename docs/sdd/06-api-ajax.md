# 06 — API AJAX (JSON)

Base: `/api/v1`. Todas as rotas da API recebem e devolvem `application/json; charset=utf-8`. A sessão é por cookie (`HttpOnly`, `Secure`, `SameSite=Lax`). Todos os pedidos que alteram dados exigem o cabeçalho `X-CSRF-Token`.

> Para a futura app nativa: os mesmos endpoints, com autenticação por *Bearer token* (Fase 2). Os Services não mudam.

## 6.1 Formato de resposta

**Sucesso**
```json
{ "ok": true, "data": { ... }, "meta": { "pagina": 1, "por_pagina": 20, "total": 134 } }
```

**Erro**
```json
{
  "ok": false,
  "erro": {
    "codigo": "LIMITE_SEMANAL_ATINGIDO",
    "mensagem": "Já tem uma marcação para «Renovação de BI» nesta semana.",
    "detalhes": {
      "marcacao_conflito": { "codigo": "LDA01-2612-7F3K", "data": "2026-12-17", "hora": "09:30",
                             "posto": "Posto de Luanda — Kilamba", "pode_cancelar": true, "pode_reagendar": true }
    },
    "campos": null
  }
}
```

| HTTP | Quando | `codigo` de exemplo |
|------|--------|---------------------|
| 200/201 | Sucesso | — |
| 304 | Polling sem alterações (ETag) | — |
| 401 | Sem sessão | `NAO_AUTENTICADO` |
| 403 | Sem permissão / conta não verificada / suspensa | `SEM_PERMISSAO`, `CONTA_NAO_VERIFICADA`, `CONTA_SUSPENSA` |
| 404 | Recurso não existe ou não é do utente | `NAO_ENCONTRADO` |
| 409 | Conflito de regra de negócio | `LIMITE_SEMANAL_ATINGIDO`, `VAGA_ESGOTADA`, `RESERVA_EXPIRADA`, `FORA_DA_JANELA`, `PRAZO_CANCELAMENTO_ULTRAPASSADO`, `MAX_REAGENDAMENTOS`, `QUOTA_WALKIN_ESGOTADA` |
| 419 | Token CSRF inválido/expirado | `CSRF_INVALIDO` |
| 422 | Validação dos campos | `VALIDACAO` (com `campos: {"email": ["Email já registado"]}`) |
| 429 | Excesso de pedidos | `MUITOS_PEDIDOS` (com cabeçalho `Retry-After`) |
| 500 | Erro interno | `ERRO_INTERNO` (com `id_pedido` para procurar nos logs) |

## 6.2 Autenticação do utente

| Método | Rota | Corpo / parâmetros | Notas |
|--------|------|--------------------|-------|
| POST | `/auth/registo` | `nome_completo, tipo_documento_id, numero_documento, data_nascimento, email, telemovel, senha, senha_confirmacao, aceita_termos` | 201. Envia email de verificação |
| POST | `/auth/verificar-email` | `token` | |
| POST | `/auth/reenviar-verificacao` | `email` | Máx. 3/hora |
| POST | `/auth/otp/enviar` · `/auth/otp/validar` | `codigo` | Verificação do telemóvel (RF-03) |
| POST | `/auth/login` | `email, senha, lembrar` | Regenera o ID da sessão |
| POST | `/auth/logout` | — | |
| POST | `/auth/recuperar-senha` | `email` | Responde sempre 200 (não revela se o email existe) |
| POST | `/auth/redefinir-senha` | `token, senha, senha_confirmacao` | Termina as outras sessões |
| POST | `/auth/registo/etapa` | os campos da etapa, sem a senha | Confirma uma etapa do registo sem criar a conta. 422 com os erros; o documento também não pode existir. Etapas com documento: máx. 20/hora por IP |
| GET | `/auth/csrf` | — | Devolve um token novo (para o tratamento de 419) |

Erros próprios: `CREDENCIAIS_INVALIDAS` e `TOKEN_INVALIDO` (422), `LOGIN_BLOQUEADO` e `CONTA_BLOQUEADA` (403).

**Backoffice** (cookie `siga_staff`)

| Método | Rota | Corpo | Notas |
|--------|------|-------|-------|
| POST | `/admin/auth/login` | `email, senha` | Se o perfil exigir segundo factor, devolve `seguinte` e a sessão ainda não começa |
| POST | `/admin/auth/codigo` | `codigo` | Segundo passo (TOTP). Na primeira vez, associa a aplicação de autenticação |
| POST | `/admin/auth/senha` | `senha_actual, senha_nova, senha_confirmacao` | Obrigatório no 1.º login; até lá, o resto responde 403 `MUDAR_SENHA` |
| GET | `/admin/auth/csrf` | — | |

## 6.3 Catálogo (público)

| Método | Rota | Resposta |
|--------|------|----------|
| GET | `/catalogo/provincias` | Províncias com postos activos |
| GET | `/catalogo/postos?provincia=&municipio=&servico_id=&q=` | Lista de postos (nome, morada, coordenadas, horário de hoje) |
| GET | `/catalogo/postos/{id}` | Detalhe + serviços disponíveis no posto |
| GET | `/catalogo/servicos?categoria_id=&posto_id=&q=` | Lista de serviços |
| GET | `/catalogo/servicos/{id}` | Detalhe: duração, documentos, custo, regra de limite |

## 6.4 Disponibilidade e marcação (utente autenticado)

| Método | Rota | Descrição |
|--------|------|-----------|
| GET | `/disponibilidade/dias?posto_id=&servico_id=&mes=2026-12` | Dias do mês com estado: `disponivel`, `esgotado`, `fechado`, `fora_janela`, `limite_semanal` (com a marcação em conflito) |
| GET | `/disponibilidade/horas?posto_id=&servico_id=&data=2026-12-18` | Períodos do dia: `vaga_id`, `hora`, `fim` e `livres` (0 quando estão cheios) |
| GET | `/marcacoes/verificar-limite?servico_id=&data=` | Pré-verificação da RN-01 (usada ao escolher o serviço) |
| POST | `/marcacoes/reservar` | `vaga_id` → cria `RESERVADA`, devolve `marcacao_id`, `expira_em` (RN-07) |
| POST | `/marcacoes/{id}/confirmar` | `observacoes?`, `leu_documentos: true` + `Idempotency-Key` → `CONFIRMADA`, devolve código, URL do comprovativo, QR |
| DELETE | `/marcacoes/{id}/reserva` | Liberta a reserva temporária (botão "Voltar") |
| GET | `/marcacoes?estado=proximas\|anteriores&pagina=` | As minhas marcações |
| GET | `/marcacoes/{id}` | Detalhe + histórico de estados |
| POST | `/marcacoes/{id}/cancelar` | `motivo?` (RN-02, RN-03) |
| POST | `/marcacoes/{id}/reagendar` | `vaga_id` (RN-04) |
| GET | `/marcacoes/{id}/comprovativo.pdf` | PDF com QR (rota web, não JSON) |
| POST | `/marcacoes/{id}/avaliacao` | `nota, comentario?` (RF-19) |
| GET/PUT | `/perfil` | Ver/actualizar dados (RF-06) |
| POST | `/perfil/senha` | `senha_actual, senha_nova, senha_confirmacao` |
| POST | `/perfil/sessoes/{id}/terminar` | Termina a sessão noutro aparelho |

**Exemplo — dias disponíveis**
```json
GET /api/v1/disponibilidade/dias?posto_id=3&servico_id=7&mes=2026-12
{
  "ok": true,
  "data": {
    "dias": [
      { "data": "2026-12-16", "estado": "fora_janela" },
      { "data": "2026-12-17", "estado": "limite_semanal", "conflito": { "codigo": "LDA01-2612-7F3K", "hora": "09:30" } },
      { "data": "2026-12-21", "estado": "disponivel", "livres": 34 },
      { "data": "2026-12-25", "estado": "fechado", "motivo": "Dia de Natal" }
    ]
  }
}
```

## 6.5 Fila e atendimento (backoffice)

| Método | Rota | Permissão | Descrição |
|--------|------|-----------|-----------|
| GET | `/admin/agenda?posto_id=&data=&servico_id=&estado=&q=` | `agenda.ver` | Agenda do dia |
| POST | `/admin/checkin` | `fila.checkin` | `codigo` (QR ou digitado) → emite a senha, devolve dados para imprimir |
| POST | `/admin/senhas/walkin` | `fila.walkin` | `servico_id, nome?, prioritario` (RN-21) |
| GET | `/admin/fila?posto_id=&servico_id=` | `fila.ver` | Fila actual (com ETag) |
| POST | `/admin/balcao/abrir` · `/admin/balcao/fechar` · `/admin/balcao/pausa` | `fila.atender` | Sessão do atendente no balcão |
| POST | `/admin/balcao/chamar-proxima` | `fila.atender` | Aplica RN-20 e devolve a senha chamada |
| POST | `/admin/senhas/{id}/rechamar` · `/iniciar` · `/terminar` · `/ausente` · `/transferir` | `fila.atender` | `terminar` recebe `resultado: CONCLUIDA\|INCOMPLETA`, `obs?` |
| GET | `/painel/{codigo_posto}/estado` | público com token do ecrã | Últimas chamadas para o painel TV |

**Entregue no S6** 

| Rota | Permissão | Notas |
|------|-----------|-------|
| `POST /admin/checkin/consultar` | `fila.checkin` | `codigo, posto_id`. Devolve os dados da marcação, a `situacao` e a `accao` possível: `checkin`, `forcar`, `atrasada`, `reimprimir` ou `null`. Se for de outro posto, não devolve dados pessoais |
| `POST /admin/checkin` | `fila.checkin` | `codigo, posto_id, forcar?, prioritario?`. Repetir devolve a mesma senha |
| `POST /admin/senhas/walkin` | `fila.walkin` | `posto_id, servico_id, nome?, prioritario?`, ou `posto_id, codigo` para quem chegou depois da tolerância |
| `GET /admin/recepcao/estado?posto_id=` | `fila.checkin` | `espera`, `chegadas`, `servicos` (com as senhas que restam) e `aparelho` (`ligado`, `sem_sinal` ou null), com ETag |
| `POST /admin/senhas/{id}/prioridade` | `fila.checkin` | `prioritario`. Só para quem ainda espera |
| `GET /admin/senhas/{id}/talao` | `fila.checkin` | O talão outra vez |
| `GET /aparelho/{codigo}/estado?token=` | token do aparelho | Serviços sem marcação; serve também de sinal de que está ligado |
| `POST /aparelho/{codigo}/consultar` | token do aparelho | `token, codigo` (QR, código ou os últimos 4 caracteres) → situação, serviço e hora, sem dados pessoais |
| `POST /aparelho/{codigo}/senha` | token do aparelho | `token, codigo` ou `token, servico_id`; `prioridade?` fica por confirmar |
| `GET /admin/balcao` | `fila.atender` | Estado do balcão, com ETag. Todas as acções do atendente devolvem o mesmo |
| `POST /admin/balcao/abrir` | `fila.atender` | `balcao_id, substituir?` |
| `POST /admin/balcao/pausa` | `fila.atender` | `motivo?`, ou `retomar: true` |
| `GET /painel/{codigo}/estado?token=` | token do posto | Últimas 7 chamadas, primeiro as que ainda chamam (`activa`), com ETag |
| `GET /fila/{token}` | token da senha | Lugar na fila e tempo provável, com ETag |
| `POST/DELETE /admin/postos/{id}/aparelho` | `postos.gerir` | Gera (e mostra uma única vez) ou desliga o endereço do aparelho de senhas |
| `POST/DELETE /admin/postos/{id}/painel` | `postos.gerir` | Gera (e mostra uma única vez) ou desliga o endereço do painel |

- Erros próprios (409): `CHECKIN_RECUSADO` (com `situacao` e `accao`), `QUOTA_ESGOTADA` (com `proxima_vaga`), `BALCAO_OCUPADO` (com `pode_substituir`), `BALCAO_ABERTO`, `SEM_BALCAO_ABERTO`, `SENHA_ACTIVA`, `EM_PAUSA`, `FILA_VAZIA`, `CHAMAR_MAIS`, `CHAMADAS_ESGOTADAS`, `SEM_BALCAO`, `ESTADO_INVALIDO`. `CODIGO_DESCONHECIDO` é 404.
- Rotas web: `/admin/recepcao` (aceita `?posto_id=&codigo=`), `/admin/balcao`, `/admin/postos/{id}/painel`, `/painel/{codigo}?token=`, `/admin/postos/{id}/aparelho`, `/aparelho/{codigo}?token=` e `/fila/{token}`.

**Agenda**

| Rota | Permissão | Notas |
|------|-----------|-------|
| `GET /admin/agenda?posto_id=&data=&servico_id=&estado=&q=&pagina=` | `agenda.ver` | `posto_id` é obrigatório. Com `q` (3 letras ou mais) procura em todos os dias. O documento vem oculto |
| `GET /admin/agenda/semana?posto_id=&data=&servico_id=` | `agenda.ver` | `dias` e `horas: {"8": {"2026-12-21": {"ocupadas": 3, "lugares": 12}}}` |
| `POST /admin/agenda/{id}/cancelar` | `marcacoes.cancelar` | `pedido_por: UTENTE\|POSTO, motivo` |
| `GET /admin/agenda/{id}/dias?mes=`, `/horas?data=` | `marcacoes.cancelar` | O mesmo formato de `/disponibilidade` |
| `POST /admin/agenda/{id}/reagendar` | `marcacoes.cancelar` | `vaga_id` |
| `POST /admin/agenda/nova/utente` | `marcacoes.criar_por_utente` | `tipo_documento_id, numero_documento`. Devolve `utente`, uma referência assinada que só serve a esse funcionário e nesse dia, ou `null` se não houver conta. `409 CONTA_BLOQUEADA` |
| `POST /admin/agenda/nova/conta` | `marcacoes.criar_por_utente` | Os campos do registo, sem senha e com `email` opcional |
| `POST /admin/agenda/nova/email` | `marcacoes.criar_por_utente` | `utente, email`. Só para contas sem email |
| `GET /admin/agenda/nova/dias?mes=`, `/horas?data=` | `marcacoes.criar_por_utente` | E ainda `utente, posto_id, servico_id`. O mesmo formato de `/disponibilidade` |
| `POST /admin/agenda/nova` | `marcacoes.criar_por_utente` | `utente, vaga_id, origem: BALCAO\|TELEFONE, observacoes`, com `Idempotency-Key`. Fica logo `CONFIRMADA`. Erros: os de `/marcacoes/reservar` |

- Rotas web: `/admin/agenda?vista=dia\|semana`, `/admin/agenda/nova`, `/admin/agenda/{id}`, `/admin/agenda/{id}/reagendar` e `/admin/agenda/{id}/comprovativo.pdf`.

## 6.6 Administração

CRUD REST com o mesmo padrão (`GET` lista paginada, `GET /{id}`, `POST`, `PUT /{id}`, `POST /{id}/activar|desactivar`):

`/admin/entidades`, `/admin/postos`, `/admin/postos/{id}/horarios`, `/admin/postos/{id}/servicos`, `/admin/postos/{id}/balcoes`, `/admin/servicos`, `/admin/categorias`, `/admin/bloqueios` (com `GET /admin/bloqueios/impacto?...` para pré-visualizar as marcações afectadas), `/admin/feriados`, `/admin/vagas/gerar` (`posto_id, de, ate`), `/admin/funcionarios`, `/admin/perfis`, `/admin/utentes` (`/{id}/bloquear`, `/{id}/levantar-suspensao`), `/admin/parametros`, `/admin/modelos`, `/admin/auditoria`.

**Entregue no S2**

| Rotas | Permissão | Notas |
|-------|-----------|-------|
| `/admin/postos`, `/{id}`, `/{id}/activar\|desactivar` | `postos.gerir` | Escrita só para perfis globais. Um posto novo nasce inactivo |
| `GET/PUT /admin/postos/{id}/horarios` | `postos.gerir` | `horario: {"1": [{"inicio": "08:00", "fim": "12:30"}]}`. O PUT substitui a semana toda |
| `GET/PUT /admin/postos/{id}/servicos` | `postos.gerir` | `servicos: {"7": {"activo": true, "quota": 20, "maximo": null}}`. Só perfis globais alteram |
| `/admin/postos/{id}/balcoes`, `/{balcao}`, `/{balcao}/activar\|desactivar` | `postos.gerir` | `numero, servicos: [7, 8]` |
| `GET/PUT /admin/postos/{id}/parametros` | `parametros.gerir` | Campo vazio = valor global |
| `/admin/entidades` | `postos.gerir` | Só perfis globais |
| `/admin/servicos`, `/admin/categorias` | `servicos.gerir` | Só perfis globais. As categorias apagam-se com `DELETE`, se não tiverem serviços |
| `/admin/feriados?ano=` | `bloqueios.gerir` | Os gestores de posto só consultam. Apaga-se com `DELETE` |
| `GET/PUT /admin/parametros` | `parametros.gerir` | |

**Entregue no S3**

| Rota | Permissão | Notas |
|------|-----------|-------|
| `GET/POST /admin/bloqueios`, `DELETE /admin/bloqueios/{id}` | `bloqueios.gerir` | `posto_id, servico_id?, balcao_id?, inicio, fim, motivo`. Se deixar marcações sem lugar, responde 409 `TEM_MARCACOES` com o número, a não ser que venha `accao_marcacoes` (ver S5) |
| `POST /admin/vagas/gerar` | `postos.gerir` | `posto_id, de, ate`, até 92 dias. Com `simular: true` só conta. Devolve `criadas` (lugares), `dias`, `alteradas`, `retiradas` (horas) e `conflitos` (marcações sem lugar) |

As vagas acertam-se sozinhas quando mudam o horário, os serviços do posto, os balcões, a duração ou a admissão sem marcação de um serviço, os feriados, os bloqueios ou a janela de marcação. As horas com marcações nunca são apagadas: se deixarem de existir, ficam bloqueadas para novas marcações e a resposta traz `aviso`.

A capacidade online é `min(balcões do dia, capacidade_max_dia) × (1 − quota_walkin_pct)`, distribuída por todas as horas do dia.

Um gestor de posto recebe 404 nos postos que não são seus. Erros próprios (409): `TEM_MARCACOES`, `TEM_POSTOS`, `TEM_SERVICOS`.

**Funcionários, perfis e auditoria**

| Rota | Permissão | Notas |
|------|-----------|-------|
| `GET/POST /admin/funcionarios`, `GET/PUT /{id}` | `funcionarios.gerir` | `nome, email, telemovel?, numero_mecanografico?, perfil_id, postos: [1], balcoes: [3]`. A senha provisória segue por email |
| `POST /admin/funcionarios/{id}/activar\|desactivar\|repor-acesso` | `funcionarios.gerir` | Repor o acesso envia outra senha e apaga o segundo factor |
| `GET/POST /admin/perfis`, `PUT/DELETE /{id}` | `perfis.gerir` | Só perfis globais. `nome, ambito: GLOBAL\|POSTO`. Não se apaga um perfil em uso |
| `PUT /admin/perfis/permissoes` | `perfis.gerir` | `perfis: {"4": ["agenda.ver", "fila.checkin"]}`. Só mudam os perfis indicados |
| `GET /admin/modelos`, `PUT /{id}` | `modelos.gerir` | Só perfis globais. `assunto` (só email), `corpo`, `activo` |
| `POST /admin/modelos/{id}/previsualizar` · `/testar` · `/repor` | `modelos.gerir` | `previsualizar` e `testar` usam o `assunto` e o `corpo` enviados, sem os guardar. O teste vai só para quem o pede |
| `GET /admin/auditoria?de=&ate=&actor_tipo=&actor=&accao=&entidade=&entidade_id=` | `auditoria.ver` | Só perfis globais |
| `GET /admin/auditoria.csv` | `auditoria.ver` | Os mesmos filtros. Acima de 20 000 registos responde 422 `DEMASIADAS_LINHAS` |

## 6.7 Métricas

| Método | Rota | Descrição |
|--------|------|-----------|
| GET | `/admin/metricas/resumo?de=&ate=&posto_id=&servico_id=` | KPIs (ver [10](10-metricas-e-relatorios.md)) |
| GET | `/admin/metricas/series?indicador=espera_media&agrupar=dia\|semana\|mes` | Séries para os gráficos |
| GET | `/admin/metricas/tempo-real?posto_id=` | Em espera agora, balcões abertos, espera actual |
| GET | `/admin/metricas/ranking?por=posto\|funcionario\|servico` | Tabelas comparativas |
| GET | `/admin/relatorios/{tipo}.{xlsx\|csv\|pdf}?...` | Exportações |

**Entregue no S7**

| Rota | Permissão | Notas |
|------|-----------|-------|
| `GET /admin/metricas/resumo` · `/series` · `/ranking` | `metricas.ver` | Como acima. Período até 366 dias. O ranking por funcionário exige também `funcionarios.gerir` |
| `GET /admin/metricas/tempo-real` | `dashboard.ver` | O dia de hoje, por posto ou no conjunto dos postos |
| `GET /admin/relatorios/{tipo}.{formato}` | `relatorios.exportar` | Tipos: `agenda`, `atendimentos`, `postos`, `funcionarios`, `faltas`, `mensal`. Acima de 50 000 linhas não devolve o ficheiro: fica pedido e o cron gera-o |
| `GET /admin/relatorios/pedidos/{id}` | `relatorios.exportar` | Só para quem o pediu, durante 7 dias |
| `GET /admin/utentes`, `/{id}` | `utentes.ver` | Um gestor de posto só vê quem marcou nos seus postos. Abrir a ficha fica na auditoria |
| `POST /admin/utentes/{id}/bloquear` · `/desbloquear` · `/reenviar-verificacao` | `utentes.bloquear` | `bloquear` exige `motivo` |
| `POST /admin/utentes/{id}/anonimizar` | `utentes.bloquear` | Só perfis globais. Não se anula |
| `POST /marcacoes/{id}/avaliacao` | utente | `nota` de 1 a 5 e `comentario?`, até 7 dias depois |
| `POST /perfil/eliminar` | utente | Pede a senha |

Rotas web: `/admin/metricas`, `/admin/metricas/rede`, `/admin/relatorios`, `/admin/utentes[/{id}]`, `/conta/dados.json` e `/sem-ligacao`.

## 6.8 Limites de pedidos (rate limiting)

| Rota | Limite |
|------|--------|
| `/auth/login` | 5 por minuto por IP + email |
| `/auth/registo`, `/auth/recuperar-senha` | 3 por hora por IP |
| `/disponibilidade/*` | 60 por minuto por sessão |
| `/admin/modelos/{id}/testar` | 10 por hora por funcionário |
| `/marcacoes/reservar` | 10 por minuto por utente |
| `/aparelho/{codigo}/consultar`, `/senha` | 30 e 20 por minuto por posto |
| Restantes | 120 por minuto por sessão |

**Entregue no S4**

- Todas as rotas de `/marcacoes` da secção 6.4, menos `/avaliacao`. `/disponibilidade/dias` aceita também `marcacao_id`: a marcação que se está a reagendar não conta para o limite.
- `POST /marcacoes/reservar` devolve ainda `segundos`, para o contador não depender do relógio do aparelho. Limite: 10 pedidos por minuto e por utente, juntamente com `/reagendar`.
- `/confirmar` exige `Idempotency-Key` com um UUID. Repetir com a mesma chave devolve a mesma marcação e não envia outro aviso.
- Erros novos: `MESMA_VAGA` (409, reagendar para a hora que já tem). `VAGA_ESGOTADA` também responde quando a vaga foi retirada.
- Rotas web: `/conta` (painel do utente), `/marcar` (assistente), `/conta/marcacoes`, `/conta/marcacoes/anteriores`, `/conta/marcacoes/{id}`, `/marcacoes/{id}/comprovativo.pdf` e `/marcacoes/{id}/calendario.ics`.
- O QR contém `<código>.<assinatura>`: os primeiros 16 caracteres do HMAC-SHA256 de `qr|<código>` com `APP_CHAVE`.
- T-15 está coberto ao nível do índice único. O ecrã de marcação pelo funcionário é de um sprint seguinte.

**Entregue no S5**

| Rota | Permissão | Notas |
|------|-----------|-------|
| `GET /admin/bloqueios/impacto` | `bloqueios.gerir` | Mesmos campos do `POST`. Devolve as marcações confirmadas que perdem o lugar: `id, codigo, nome, servico, data, hora` e `destino` (`{data, hora}`, ou `null` se não houver vaga). Não grava nada |
| `POST /admin/bloqueios` | `bloqueios.gerir` | Aceita `accao_marcacoes`: `CANCELAR` ou `MOVER`. Devolve `id, canceladas, movidas` e `aviso` |
| `GET /admin/suspensoes` | `utentes.ver` | Contas suspensas neste momento. Um gestor de posto só vê quem marcou nos seus postos |
| `POST /admin/utentes/{id}/levantar-suspensao` | `utentes.bloquear` | `motivo` obrigatório, guardado na auditoria |

- Quando só parte da capacidade é bloqueada, perdem o lugar primeiro as reservas por confirmar e depois as últimas marcações a ser feitas.
- `MOVER` procura a vaga livre mais próxima no tempo, no mesmo posto e serviço, dentro da janela de marcação e sem violar a RN-01. Se não houver, cancela. Não conta como reagendamento.
