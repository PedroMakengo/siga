-- S1 (Contas). Tabelas que o SDD pede em 07 §7.1 (sessões activas) e 06 §6.8 (limites), mas que o DDL não tinha.

CREATE TABLE sessoes (
  id             BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  utente_id      BIGINT UNSIGNED NULL,
  funcionario_id BIGINT UNSIGNED NULL,
  token_hash     CHAR(64) NOT NULL,
  lembrar        TINYINT(1) NOT NULL DEFAULT 0,
  ip             VARBINARY(16) NULL,
  user_agent     VARCHAR(255) NULL,
  criada_em      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ultima_actividade_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expira_em      DATETIME NOT NULL,
  terminada_em   DATETIME NULL,
  UNIQUE KEY uq_sessoes_token (token_hash),
  KEY idx_sessoes_expira (expira_em),
  CONSTRAINT fk_sessoes_utente      FOREIGN KEY (utente_id)      REFERENCES utentes(id),
  CONSTRAINT fk_sessoes_funcionario FOREIGN KEY (funcionario_id) REFERENCES funcionarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE limites_pedidos (
  chave     CHAR(64) PRIMARY KEY,
  contagem  INT UNSIGNED NOT NULL,
  expira_em DATETIME NOT NULL,
  KEY idx_limites_expira (expira_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Impede que o mesmo código de 6 dígitos seja usado duas vezes
ALTER TABLE funcionarios ADD COLUMN dois_fatores_ultimo_passo BIGINT UNSIGNED NULL AFTER dois_fatores_secret;
