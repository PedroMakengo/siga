# 05 — Modelo de dados

## 5.1 Diagrama entidade-relação (resumo)

```
entidades 1──N postos 1──N balcoes N──N servicos (balcao_servicos)
                 │                         │
                 ├──N horarios_posto       ├──N posto_servicos (capacidade, quota walk-in, activo)
                 ├──N bloqueios            │
                 └──N vagas N──────────────┘
                        │1
                        │N
utentes 1──N marcacoes N──1 servicos
                │1
                │1
              senhas N──1 balcoes ; senhas N──1 funcionarios (atendente)

funcionarios N──1 perfis N──N permissoes ; funcionarios N──N postos (funcionario_postos)
notificacoes N──1 marcacoes ; auditoria ; parametros ; feriados ; metricas_diarias ; avaliacoes 1──1 marcacoes
```

Convenções: `id BIGINT UNSIGNED AUTO_INCREMENT`, `criado_em`/`actualizado_em` `DATETIME`, nomes em português, `snake_case`, `utf8mb4_unicode_ci`, InnoDB, chaves estrangeiras com `ON DELETE RESTRICT` (nada se apaga em cascata: usa-se `activo = 0`).

## 5.2 DDL (MySQL 8)

### Utentes e autenticação

```sql
CREATE TABLE tipos_documento (
  id            TINYINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  codigo        VARCHAR(20)  NOT NULL UNIQUE,          -- BI, PASSAPORTE, CARTAO_RESIDENTE
  nome          VARCHAR(80)  NOT NULL,
  regex_validacao VARCHAR(120) NULL,
  activo        TINYINT(1)   NOT NULL DEFAULT 1
);

CREATE TABLE utentes (
  id                    BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome_completo         VARCHAR(150) NOT NULL,
  tipo_documento_id     TINYINT UNSIGNED NOT NULL,
  numero_documento      VARCHAR(30)  NOT NULL,
  nif                   VARCHAR(20)  NULL,
  data_nascimento       DATE         NOT NULL,
  genero                ENUM('M','F','O') NULL,
  email                 VARCHAR(150) NULL,               -- só fica vazio nas contas criadas no posto (RF-62)
  telemovel             VARCHAR(20)  NOT NULL,           -- formato E.164: +244923000000
  senha_hash            VARCHAR(255) NOT NULL,
  email_verificado_em   DATETIME NULL,
  telemovel_verificado_em DATETIME NULL,
  prioritario           TINYINT(1) NOT NULL DEFAULT 0,   -- declarado; confirmado na recepção
  suspenso_ate          DATETIME NULL,                    -- RN-06
  faltas_desde          DATETIME NULL,                    -- só contam as faltas depois da última suspensão
  estado                ENUM('ACTIVO','BLOQUEADO','ELIMINADO') NOT NULL DEFAULT 'ACTIVO',
  tentativas_login      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueado_login_ate   DATETIME NULL,
  aceitou_termos_em     DATETIME NOT NULL,
  ultimo_login_em       DATETIME NULL,
  criado_em             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_em        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_utentes_email (email),
  UNIQUE KEY uq_utentes_telemovel (telemovel),
  UNIQUE KEY uq_utentes_documento (tipo_documento_id, numero_documento),   -- RN-10
  CONSTRAINT fk_utentes_tipodoc FOREIGN KEY (tipo_documento_id) REFERENCES tipos_documento(id)
);

CREATE TABLE tokens (                                   -- verificação de email, reset de senha, OTP SMS
  id          BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  utente_id   BIGINT UNSIGNED NULL,
  funcionario_id BIGINT UNSIGNED NULL,
  tipo        ENUM('VERIFICAR_EMAIL','RESET_SENHA','OTP_SMS') NOT NULL,
  token_hash  CHAR(64) NOT NULL,                         -- SHA-256; o token em claro nunca é guardado
  expira_em   DATETIME NOT NULL,
  usado_em    DATETIME NULL,
  tentativas  TINYINT UNSIGNED NOT NULL DEFAULT 0,
  criado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tokens_hash (token_hash)
);
```

### Estrutura organizacional

```sql
CREATE TABLE entidades (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome VARCHAR(150) NOT NULL, sigla VARCHAR(20) NULL, logo VARCHAR(255) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE postos (
  id            BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  entidade_id   BIGINT UNSIGNED NOT NULL,
  codigo        VARCHAR(10)  NOT NULL UNIQUE,            -- LDA01 (usado no código da marcação)
  nome          VARCHAR(150) NOT NULL,
  provincia     VARCHAR(60)  NOT NULL,
  municipio     VARCHAR(60)  NOT NULL,
  morada        VARCHAR(255) NOT NULL,
  latitude      DECIMAL(9,6) NULL,
  longitude     DECIMAL(9,6) NULL,
  telefone      VARCHAR(20)  NULL,
  email         VARCHAR(150) NULL,
  fuso_horario  VARCHAR(40)  NOT NULL DEFAULT 'Africa/Luanda',
  painel_token_hash CHAR(64) NULL,                         -- endereço do painel da TV
  aparelho_token_hash CHAR(64) NULL,                       -- endereço do aparelho de senhas
  aparelho_visto_em DATETIME NULL,                         -- último sinal do aparelho
  racio_walkin  TINYINT UNSIGNED NOT NULL DEFAULT 4,
  activo        TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_postos_entidade FOREIGN KEY (entidade_id) REFERENCES entidades(id),
  KEY idx_postos_provincia (provincia, municipio)
);

CREATE TABLE categorias_servico (
  id SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome VARCHAR(80) NOT NULL, icone VARCHAR(40) NULL, ordem SMALLINT NOT NULL DEFAULT 0
);

CREATE TABLE servicos (
  id                   BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  categoria_id         SMALLINT UNSIGNED NOT NULL,
  codigo               VARCHAR(20)  NOT NULL UNIQUE,
  letra_senha          CHAR(1)      NOT NULL,             -- A, B, C… prefixo da senha
  nome                 VARCHAR(150) NOT NULL,
  descricao            TEXT NULL,
  documentos_necessarios JSON NULL,                       -- ["BI original","2 fotografias",...]
  duracao_min          SMALLINT UNSIGNED NOT NULL DEFAULT 15,
  custo_indicativo     DECIMAL(12,2) NULL,                -- Kz
  idade_minima         TINYINT UNSIGNED NULL,
  limite_semanal       TINYINT UNSIGNED NOT NULL DEFAULT 1,   -- RN-01 (0 = sem limite)
  intervalo_min_dias   SMALLINT UNSIGNED NOT NULL DEFAULT 0,  -- RN-09
  permite_walkin       TINYINT(1) NOT NULL DEFAULT 1,
  activo               TINYINT(1) NOT NULL DEFAULT 1,
  criado_em            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_em       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_servicos_categoria FOREIGN KEY (categoria_id) REFERENCES categorias_servico(id)
);

CREATE TABLE posto_servicos (
  posto_id         BIGINT UNSIGNED NOT NULL,
  servico_id       BIGINT UNSIGNED NOT NULL,
  quota_walkin_pct TINYINT UNSIGNED NOT NULL DEFAULT 20,  -- RN-21
  capacidade_max_dia SMALLINT UNSIGNED NULL,              -- tecto opcional
  activo           TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (posto_id, servico_id),
  CONSTRAINT fk_ps_posto   FOREIGN KEY (posto_id)   REFERENCES postos(id),
  CONSTRAINT fk_ps_servico FOREIGN KEY (servico_id) REFERENCES servicos(id)
);

CREATE TABLE horarios_posto (
  id          BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  posto_id    BIGINT UNSIGNED NOT NULL,
  dia_semana  TINYINT UNSIGNED NOT NULL,                  -- 1 = segunda … 7 = domingo (ISO)
  hora_inicio TIME NOT NULL,
  hora_fim    TIME NOT NULL,
  CONSTRAINT fk_hp_posto FOREIGN KEY (posto_id) REFERENCES postos(id),
  KEY idx_hp (posto_id, dia_semana)
);

CREATE TABLE feriados (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  data DATE NOT NULL, nome VARCHAR(100) NOT NULL,
  provincia VARCHAR(60) NULL,                             -- NULL = nacional
  UNIQUE KEY uq_feriado (data, (COALESCE(provincia, '')))   -- sem COALESCE, um feriado nacional (NULL) podia repetir-se
);

CREATE TABLE bloqueios (
  id          BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  posto_id    BIGINT UNSIGNED NOT NULL,
  servico_id  BIGINT UNSIGNED NULL,                       -- NULL = todo o posto
  balcao_id   BIGINT UNSIGNED NULL,                       -- NULL = todos os balcões
  inicio      DATETIME NOT NULL,
  fim         DATETIME NOT NULL,
  motivo      VARCHAR(255) NOT NULL,
  accao_marcacoes ENUM('CANCELAR','MOVER') NOT NULL DEFAULT 'CANCELAR',   -- RN-22
  criado_por  BIGINT UNSIGNED NOT NULL,
  criado_em   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_bloq (posto_id, inicio, fim)
);

CREATE TABLE balcoes (
  id        BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  posto_id  BIGINT UNSIGNED NOT NULL,
  numero    VARCHAR(10) NOT NULL,                         -- "Balcão 3"
  activo    TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_balcao (posto_id, numero),
  CONSTRAINT fk_balcoes_posto FOREIGN KEY (posto_id) REFERENCES postos(id)
);

CREATE TABLE balcao_servicos (
  balcao_id  BIGINT UNSIGNED NOT NULL,
  servico_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (balcao_id, servico_id)
);
```

### Vagas e marcações

```sql
CREATE TABLE vagas (
  id          BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  posto_id    BIGINT UNSIGNED NOT NULL,
  servico_id  BIGINT UNSIGNED NOT NULL,
  data        DATE NOT NULL,
  hora_inicio TIME NOT NULL,
  hora_fim    TIME NOT NULL,
  capacidade  SMALLINT UNSIGNED NOT NULL,                 -- balcões disponíveis − reserva walk-in
  capacidade_prevista SMALLINT UNSIGNED NULL,             -- a que devia ter; `capacidade` fica acima enquanto houver marcações a mais
  ocupadas    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueada   TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_vaga (posto_id, servico_id, data, hora_inicio),
  KEY idx_vagas_disp (posto_id, servico_id, data, bloqueada),
  CONSTRAINT chk_ocupadas CHECK (ocupadas <= capacidade)
);

CREATE TABLE marcacoes (
  id                 BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  codigo             VARCHAR(20) NOT NULL UNIQUE,         -- LDA01-2612-7F3K
  utente_id          BIGINT UNSIGNED NOT NULL,
  posto_id           BIGINT UNSIGNED NOT NULL,
  servico_id         BIGINT UNSIGNED NOT NULL,
  vaga_id            BIGINT UNSIGNED NOT NULL,
  data               DATE NOT NULL,
  hora               TIME NOT NULL,
  ano_semana         INT UNSIGNED NOT NULL,               -- YEARWEEK(data, 3) → 202651 (ISO, segunda a domingo)
  ordem_semanal      TINYINT UNSIGNED NULL,               -- RN-01: 1..limite; NULL se cancelada/expirada/sem limite
  estado             ENUM('RESERVADA','CONFIRMADA','EM_FILA','EM_ATENDIMENTO','CONCLUIDA',
                          'INCOMPLETA','AUSENTE','FALTOU','CANCELADA','EXPIRADA') NOT NULL,
  origem             ENUM('ONLINE','BALCAO','TELEFONE') NOT NULL DEFAULT 'ONLINE',
  expira_em          DATETIME NULL,                        -- RN-07
  reagendamentos     TINYINT UNSIGNED NOT NULL DEFAULT 0,  -- RN-04
  nome_snapshot      VARCHAR(150) NOT NULL,                -- RN-12
  documento_snapshot VARCHAR(40)  NOT NULL,
  observacoes        VARCHAR(500) NULL,
  cancelada_por      ENUM('UTENTE','POSTO','SISTEMA') NULL,
  motivo_cancelamento VARCHAR(255) NULL,
  confirmada_em      DATETIME NULL,
  checkin_em         DATETIME NULL,
  cancelada_em       DATETIME NULL,
  criado_por_funcionario_id BIGINT UNSIGNED NULL,
  idempotency_key    CHAR(36) NULL UNIQUE,
  criado_em          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_limite_semanal (utente_id, servico_id, ano_semana, ordem_semanal),   -- ⭐ RN-01
  KEY idx_marc_utente (utente_id, estado, data),
  KEY idx_marc_agenda (posto_id, data, estado),
  KEY idx_marc_expira (estado, expira_em),
  CONSTRAINT fk_marc_utente  FOREIGN KEY (utente_id)  REFERENCES utentes(id),
  CONSTRAINT fk_marc_posto   FOREIGN KEY (posto_id)   REFERENCES postos(id),
  CONSTRAINT fk_marc_servico FOREIGN KEY (servico_id) REFERENCES servicos(id),
  CONSTRAINT fk_marc_vaga    FOREIGN KEY (vaga_id)    REFERENCES vagas(id)
);

CREATE TABLE marcacao_historico (                       -- linha do tempo de estados (também alimenta métricas)
  id            BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  marcacao_id   BIGINT UNSIGNED NOT NULL,
  estado_de     VARCHAR(20) NULL,
  estado_para   VARCHAR(20) NOT NULL,
  data_hora_de  DATETIME NULL,                           -- preenchido nos reagendamentos
  data_hora_para DATETIME NULL,
  actor_tipo    ENUM('UTENTE','FUNCIONARIO','SISTEMA') NOT NULL,
  actor_id      BIGINT UNSIGNED NULL,
  criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mh (marcacao_id)
);
```

### Fila e atendimento

```sql
CREATE TABLE senhas (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  posto_id        BIGINT UNSIGNED NOT NULL,
  servico_id      BIGINT UNSIGNED NOT NULL,
  data            DATE NOT NULL,
  numero          VARCHAR(8) NOT NULL,                     -- A015
  token           CHAR(32) NOT NULL UNIQUE,                -- /fila/{token}
  sequencia       SMALLINT UNSIGNED NOT NULL,
  tipo            ENUM('MARCACAO','WALKIN') NOT NULL,
  origem          ENUM('RECEPCAO','APARELHO') NOT NULL DEFAULT 'RECEPCAO',
  prioritario     TINYINT(1) NOT NULL DEFAULT 0,
  prioridade_pedida TINYINT(1) NOT NULL DEFAULT 0,          -- pedida no aparelho, por confirmar
  marcacao_id     BIGINT UNSIGNED NULL UNIQUE,
  nome_walkin     VARCHAR(150) NULL,
  estado          ENUM('EM_ESPERA','CHAMADA','EM_ATENDIMENTO','CONCLUIDA','INCOMPLETA',
                       'AUSENTE','TRANSFERIDA','CANCELADA') NOT NULL DEFAULT 'EM_ESPERA',
  balcao_id       BIGINT UNSIGNED NULL,
  funcionario_id  BIGINT UNSIGNED NULL,
  n_chamadas      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  emitida_em      DATETIME NOT NULL,                       -- = check-in
  ordem_em        DATETIME NOT NULL,                       -- lugar na fila (RN-20)
  chamada_em      DATETIME NULL,                           -- 1.ª chamada
  ultima_chamada_em DATETIME NULL,
  inicio_atendimento_em DATETIME NULL,
  fim_atendimento_em    DATETIME NULL,
  resultado_obs   VARCHAR(500) NULL,
  transferida_de  BIGINT UNSIGNED NULL,                    -- senha anterior
  UNIQUE KEY uq_senha_dia (posto_id, data, numero),
  KEY idx_fila (posto_id, data, estado, servico_id)
);

CREATE TABLE sequencias_senha (
  posto_id BIGINT UNSIGNED NOT NULL, data DATE NOT NULL, letra CHAR(1) NOT NULL,
  ultimo SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (posto_id, data, letra)                      -- por letra: dois serviços podem ter a mesma
);

CREATE TABLE sessoes_balcao (                              -- quem está em que balcão, pausas
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  funcionario_id BIGINT UNSIGNED NOT NULL, balcao_id BIGINT UNSIGNED NOT NULL,
  inicio DATETIME NOT NULL, fim DATETIME NULL,
  estado ENUM('DISPONIVEL','EM_PAUSA','FECHADO') NOT NULL DEFAULT 'DISPONIVEL',
  motivo_pausa VARCHAR(100) NULL,
  aberta TINYINT GENERATED ALWAYS AS (IF(fim IS NULL, 1, NULL)) VIRTUAL,
  UNIQUE KEY uq_sb_balcao (balcao_id, aberta), UNIQUE KEY uq_sb_funcionario (funcionario_id, aberta)
);

CREATE TABLE avaliacoes (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  marcacao_id BIGINT UNSIGNED NULL UNIQUE, senha_id BIGINT UNSIGNED NULL,
  nota TINYINT UNSIGNED NOT NULL CHECK (nota BETWEEN 1 AND 5),
  comentario VARCHAR(500) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
```

### Backoffice, notificações, auditoria, métricas

```sql
CREATE TABLE perfis (
  id SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome VARCHAR(60) NOT NULL UNIQUE,                        -- Administrador, Gestor central, Gestor de estabelecimento, Recepcionista, Atendente, Médico
  ambito ENUM('GLOBAL','POSTO') NOT NULL DEFAULT 'POSTO'
);
CREATE TABLE permissoes (
  id SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  chave VARCHAR(80) NOT NULL UNIQUE,                       -- postos.gerir, fila.chamar, metricas.ver ...
  descricao VARCHAR(150) NOT NULL
);
CREATE TABLE perfil_permissoes (perfil_id SMALLINT UNSIGNED, permissao_id SMALLINT UNSIGNED,
  PRIMARY KEY (perfil_id, permissao_id));

CREATE TABLE funcionarios (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome VARCHAR(150) NOT NULL, email VARCHAR(150) NOT NULL UNIQUE, telemovel VARCHAR(20) NULL,
  numero_mecanografico VARCHAR(30) NULL,
  perfil_id SMALLINT UNSIGNED NOT NULL,
  senha_hash VARCHAR(255) NOT NULL,
  dois_fatores_secret VARCHAR(64) NULL,                    -- TOTP (obrigatório para Administrador)
  deve_mudar_senha TINYINT(1) NOT NULL DEFAULT 1,
  tentativas_login TINYINT UNSIGNED NOT NULL DEFAULT 0, bloqueado_login_ate DATETIME NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  ultimo_login_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE funcionario_postos (funcionario_id BIGINT UNSIGNED, posto_id BIGINT UNSIGNED,
  PRIMARY KEY (funcionario_id, posto_id));

CREATE TABLE modelos_notificacao (
  id SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  chave VARCHAR(60) NOT NULL, canal ENUM('EMAIL','SMS') NOT NULL,
  assunto VARCHAR(150) NULL, corpo TEXT NOT NULL,          -- com variáveis {{nome}}, {{data}}…
  activo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_modelo (chave, canal)
);
CREATE TABLE notificacoes (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  canal ENUM('EMAIL','SMS') NOT NULL, destino VARCHAR(150) NOT NULL,
  modelo_chave VARCHAR(60) NOT NULL, marcacao_id BIGINT UNSIGNED NULL, utente_id BIGINT UNSIGNED NULL,
  chave_unica VARCHAR(80) NULL,                            -- ex.: lembrete:<id>:<data> <hora>:<canal>
  assunto VARCHAR(150) NULL, corpo TEXT NOT NULL,
  estado ENUM('PENDENTE','ENVIADA','FALHOU') NOT NULL DEFAULT 'PENDENTE',
  tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0, proxima_tentativa_em DATETIME NULL,
  erro VARCHAR(500) NULL, enviada_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_fila (estado, proxima_tentativa_em),
  KEY idx_notif_marcacao (marcacao_id),
  UNIQUE KEY uq_notif_chave (chave_unica)                  -- um lembrete por data marcada
);
CREATE TABLE tarefas (                                     -- último período em que cada tarefa do cron correu
  nome VARCHAR(60) PRIMARY KEY, periodo VARCHAR(20) NOT NULL, corrida_em DATETIME NOT NULL
);

CREATE TABLE parametros (
  chave VARCHAR(60) NOT NULL, posto_id BIGINT UNSIGNED NOT NULL DEFAULT 0,  -- 0 = global
  valor VARCHAR(255) NOT NULL, descricao VARCHAR(255) NULL,
  PRIMARY KEY (chave, posto_id)
);

CREATE TABLE auditoria (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  actor_tipo ENUM('UTENTE','FUNCIONARIO','SISTEMA') NOT NULL, actor_id BIGINT UNSIGNED NULL,
  accao VARCHAR(80) NOT NULL,                              -- marcacao.cancelada, servico.actualizado…
  entidade VARCHAR(60) NOT NULL, entidade_id BIGINT UNSIGNED NULL,
  dados_antes JSON NULL, dados_depois JSON NULL,
  ip VARBINARY(16) NULL, user_agent VARCHAR(255) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_aud (entidade, entidade_id), KEY idx_aud_data (criado_em)
);

CREATE TABLE metricas_diarias (                            -- pré-agregado: somas e contagens, nunca médias
  data DATE NOT NULL, posto_id BIGINT UNSIGNED NOT NULL, servico_id BIGINT UNSIGNED NOT NULL,
  vagas_oferecidas, marcacoes, marcacoes_atendidas, faltas, ausentes, canceladas, por_atender, antecedencia_soma_dias,
  walkins, atendidos, atendidos_marcacao, incompletos, espera_n, espera_soma_seg, marcados_chamados, marcados_a_horas,
  atendimento_n, atendimento_soma_seg, avaliacoes_n, avaliacoes_soma, sem_vagas, sem_quota,   -- todas INT UNSIGNED DEFAULT 0
  PRIMARY KEY (data, posto_id, servico_id)
);

CREATE TABLE idempotencia (
  chave CHAR(36) PRIMARY KEY, resposta JSON NOT NULL, criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
```

As tabelas `sessoes` (sessões activas e "lembrar-me") e `limites_pedidos` (06 §6.8) e a coluna `funcionarios.dois_fatores_ultimo_passo` foram acrescentadas no S1: ver `database/migrations/007_sessoes_e_limites.sql`.

**Desde o S7** (`database/migrations/011_metricas.sql`): `metricas_diarias` guarda somas e contagens, porque as médias não se podem somar entre dias, serviços ou postos. Há mais cinco tabelas:

| Tabela | Conteúdo |
|--------|----------|
| `metricas_esperas` | Quantas pessoas esperaram cada número de minutos. Dá o P90 de qualquer período |
| `metricas_horas` | Marcados, sem marcação e atendidos por hora, para o mapa de calor |
| `metricas_funcionarios` | Atendidos, tempo de atendimento, ao balcão e em pausa |
| `procura_nao_satisfeita` | Contagens do K14, sem dizer quem foi |
| `exportacoes` | Relatórios grandes, feitos pelo cron |

`utentes` ganhou `motivo_bloqueio` e `anonimizado_em`.

**Desde 22/12/2026** (`database/migrations/012_funcionarios_e_auditoria.sql`): `funcionario_balcoes` (`funcionario_id`, `balcao_id`) diz que balcões cada pessoa pode abrir; sem linhas, pode abrir todos os dos seus postos. O número mecanográfico é único, e `auditoria` tem um índice por actor e data.

`013_marcacao_no_posto.sql` deixa `utentes.email` vazio. Uma marcação feita no posto guarda `origem` (`BALCAO` ou `TELEFONE`) e `criado_por_funcionario_id`.

## 5.3 Regras de integridade a lembrar

- `marcacoes.ano_semana` é calculado pela aplicação (`(int) $data->format('oW')`) e confirmado por um trigger opcional `BEFORE INSERT/UPDATE` com `YEARWEEK(NEW.data, 3)`.
- Ao passar a `CANCELADA`/`EXPIRADA`: `ordem_semanal = NULL` **e** `vagas.ocupadas = ocupadas - 1`, na mesma transacção.
- Nada se apaga fisicamente nas tabelas de negócio. Os utentes eliminados a pedido (direito ao esquecimento) são anonimizados: nome → "Utente removido", documento/email/telemóvel → hash.
- Dados de demonstração (`database/seeds`): 1 entidade, 3 postos (Luanda, Benguela, Huambo), 8 serviços, horários 08:00–15:30, 5 perfis, 1 administrador.
