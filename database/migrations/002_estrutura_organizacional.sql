-- SDD 05, "Modelo de dados". Não alterar depois de aplicada: criar uma migração nova.

CREATE TABLE entidades (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome VARCHAR(150) NOT NULL, sigla VARCHAR(20) NULL, logo VARCHAR(255) NULL,
  activo TINYINT(1) NOT NULL DEFAULT 1,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  racio_walkin  TINYINT UNSIGNED NOT NULL DEFAULT 4,
  activo        TINYINT(1)   NOT NULL DEFAULT 1,
  criado_em     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  actualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_postos_entidade FOREIGN KEY (entidade_id) REFERENCES entidades(id),
  KEY idx_postos_provincia (provincia, municipio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE categorias_servico (
  id SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome VARCHAR(80) NOT NULL, icone VARCHAR(40) NULL, ordem SMALLINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE posto_servicos (
  posto_id         BIGINT UNSIGNED NOT NULL,
  servico_id       BIGINT UNSIGNED NOT NULL,
  quota_walkin_pct TINYINT UNSIGNED NOT NULL DEFAULT 20,  -- RN-21
  capacidade_max_dia SMALLINT UNSIGNED NULL,              -- tecto opcional
  activo           TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (posto_id, servico_id),
  CONSTRAINT fk_ps_posto   FOREIGN KEY (posto_id)   REFERENCES postos(id),
  CONSTRAINT fk_ps_servico FOREIGN KEY (servico_id) REFERENCES servicos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE horarios_posto (
  id          BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  posto_id    BIGINT UNSIGNED NOT NULL,
  dia_semana  TINYINT UNSIGNED NOT NULL,                  -- 1 = segunda … 7 = domingo (ISO)
  hora_inicio TIME NOT NULL,
  hora_fim    TIME NOT NULL,
  CONSTRAINT fk_hp_posto FOREIGN KEY (posto_id) REFERENCES postos(id),
  KEY idx_hp (posto_id, dia_semana)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE feriados (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  data DATE NOT NULL, nome VARCHAR(100) NOT NULL,
  provincia VARCHAR(60) NULL,                             -- NULL = nacional
  -- COALESCE: num índice único simples, o MySQL aceitaria dois feriados nacionais (NULL) no mesmo dia
  UNIQUE KEY uq_feriado (data, (COALESCE(provincia, '')))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE balcoes (
  id        BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  posto_id  BIGINT UNSIGNED NOT NULL,
  numero    VARCHAR(10) NOT NULL,                         -- "Balcão 3"
  activo    TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_balcao (posto_id, numero),
  CONSTRAINT fk_balcoes_posto FOREIGN KEY (posto_id) REFERENCES postos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE balcao_servicos (
  balcao_id  BIGINT UNSIGNED NOT NULL,
  servico_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (balcao_id, servico_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
