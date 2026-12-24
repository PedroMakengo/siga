-- SDD 05, "Modelo de dados". Não alterar depois de aplicada: criar uma migração nova.

CREATE TABLE vagas (
  id          BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  posto_id    BIGINT UNSIGNED NOT NULL,
  servico_id  BIGINT UNSIGNED NOT NULL,
  data        DATE NOT NULL,
  hora_inicio TIME NOT NULL,
  hora_fim    TIME NOT NULL,
  capacidade  SMALLINT UNSIGNED NOT NULL,                 -- balcões disponíveis − reserva walk-in
  ocupadas    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  bloqueada   TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_vaga (posto_id, servico_id, data, hora_inicio),
  KEY idx_vagas_disp (posto_id, servico_id, data, bloqueada),
  CONSTRAINT chk_ocupadas CHECK (ocupadas <= capacidade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
