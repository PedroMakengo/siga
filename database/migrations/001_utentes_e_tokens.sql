-- SDD 05, "Modelo de dados". Não alterar depois de aplicada: criar uma migração nova.

CREATE TABLE tipos_documento (
  id            TINYINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  codigo        VARCHAR(20)  NOT NULL UNIQUE,          -- BI, PASSAPORTE, CARTAO_RESIDENTE
  nome          VARCHAR(80)  NOT NULL,
  regex_validacao VARCHAR(120) NULL,
  activo        TINYINT(1)   NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE utentes (
  id                    BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome_completo         VARCHAR(150) NOT NULL,
  tipo_documento_id     TINYINT UNSIGNED NOT NULL,
  numero_documento      VARCHAR(30)  NOT NULL,
  nif                   VARCHAR(20)  NULL,
  data_nascimento       DATE         NOT NULL,
  genero                ENUM('M','F','O') NULL,
  email                 VARCHAR(150) NOT NULL,
  telemovel             VARCHAR(20)  NOT NULL,           -- formato E.164: +244923000000
  senha_hash            VARCHAR(255) NOT NULL,
  email_verificado_em   DATETIME NULL,
  telemovel_verificado_em DATETIME NULL,
  prioritario           TINYINT(1) NOT NULL DEFAULT 0,   -- declarado; confirmado na recepção
  suspenso_ate          DATETIME NULL,                    -- RN-06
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
