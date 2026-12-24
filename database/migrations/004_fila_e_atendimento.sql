-- SDD 05, "Modelo de dados". Não alterar depois de aplicada: criar uma migração nova.

CREATE TABLE senhas (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  posto_id        BIGINT UNSIGNED NOT NULL,
  servico_id      BIGINT UNSIGNED NOT NULL,
  data            DATE NOT NULL,
  numero          VARCHAR(8) NOT NULL,                     -- A015
  sequencia       SMALLINT UNSIGNED NOT NULL,
  tipo            ENUM('MARCACAO','WALKIN') NOT NULL,
  prioritario     TINYINT(1) NOT NULL DEFAULT 0,
  marcacao_id     BIGINT UNSIGNED NULL UNIQUE,
  nome_walkin     VARCHAR(150) NULL,
  estado          ENUM('EM_ESPERA','CHAMADA','EM_ATENDIMENTO','CONCLUIDA','INCOMPLETA',
                       'AUSENTE','TRANSFERIDA','CANCELADA') NOT NULL DEFAULT 'EM_ESPERA',
  balcao_id       BIGINT UNSIGNED NULL,
  funcionario_id  BIGINT UNSIGNED NULL,
  n_chamadas      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  emitida_em      DATETIME NOT NULL,                       -- = check-in
  chamada_em      DATETIME NULL,                           -- 1.ª chamada
  inicio_atendimento_em DATETIME NULL,
  fim_atendimento_em    DATETIME NULL,
  resultado_obs   VARCHAR(500) NULL,
  UNIQUE KEY uq_senha_dia (posto_id, data, numero),
  KEY idx_fila (posto_id, data, estado, servico_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sequencias_senha (
  posto_id BIGINT UNSIGNED NOT NULL, servico_id BIGINT UNSIGNED NOT NULL, data DATE NOT NULL,
  ultimo SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (posto_id, servico_id, data)                 -- incrementado com SELECT … FOR UPDATE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sessoes_balcao (                              -- quem está em que balcão, pausas
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  funcionario_id BIGINT UNSIGNED NOT NULL, balcao_id BIGINT UNSIGNED NOT NULL,
  inicio DATETIME NOT NULL, fim DATETIME NULL,
  estado ENUM('DISPONIVEL','EM_PAUSA','FECHADO') NOT NULL DEFAULT 'DISPONIVEL',
  motivo_pausa VARCHAR(100) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE avaliacoes (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  marcacao_id BIGINT UNSIGNED NULL UNIQUE, senha_id BIGINT UNSIGNED NULL,
  nota TINYINT UNSIGNED NOT NULL CHECK (nota BETWEEN 1 AND 5),
  comentario VARCHAR(500) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
