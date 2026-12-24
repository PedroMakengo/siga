-- SDD 05, "Modelo de dados". Não alterar depois de aplicada: criar uma migração nova.

CREATE TABLE perfis (
  id SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome VARCHAR(60) NOT NULL UNIQUE,                        -- Administrador, Gestor central, Gestor de posto, Recepcionista, Atendente
  ambito ENUM('GLOBAL','POSTO') NOT NULL DEFAULT 'POSTO'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE permissoes (
  id SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  chave VARCHAR(80) NOT NULL UNIQUE,                       -- postos.gerir, fila.chamar, metricas.ver ...
  descricao VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE perfil_permissoes (perfil_id SMALLINT UNSIGNED, permissao_id SMALLINT UNSIGNED,
  PRIMARY KEY (perfil_id, permissao_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE funcionario_postos (funcionario_id BIGINT UNSIGNED, posto_id BIGINT UNSIGNED,
  PRIMARY KEY (funcionario_id, posto_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE modelos_notificacao (
  id SMALLINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  chave VARCHAR(60) NOT NULL, canal ENUM('EMAIL','SMS') NOT NULL,
  assunto VARCHAR(150) NULL, corpo TEXT NOT NULL,          -- com variáveis {{nome}}, {{data}}…
  activo TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_modelo (chave, canal)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE notificacoes (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  canal ENUM('EMAIL','SMS') NOT NULL, destino VARCHAR(150) NOT NULL,
  modelo_chave VARCHAR(60) NOT NULL, marcacao_id BIGINT UNSIGNED NULL, utente_id BIGINT UNSIGNED NULL,
  assunto VARCHAR(150) NULL, corpo TEXT NOT NULL,
  estado ENUM('PENDENTE','ENVIADA','FALHOU') NOT NULL DEFAULT 'PENDENTE',
  tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0, proxima_tentativa_em DATETIME NULL,
  erro VARCHAR(500) NULL, enviada_em DATETIME NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif_fila (estado, proxima_tentativa_em),
  UNIQUE KEY uq_notif_lembrete (marcacao_id, modelo_chave, canal)   -- evita lembrete duplicado
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE parametros (
  chave VARCHAR(60) NOT NULL, posto_id BIGINT UNSIGNED NOT NULL DEFAULT 0,  -- 0 = global
  valor VARCHAR(255) NOT NULL, descricao VARCHAR(255) NULL,
  PRIMARY KEY (chave, posto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auditoria (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  actor_tipo ENUM('UTENTE','FUNCIONARIO','SISTEMA') NOT NULL, actor_id BIGINT UNSIGNED NULL,
  accao VARCHAR(80) NOT NULL,                              -- marcacao.cancelada, servico.actualizado…
  entidade VARCHAR(60) NOT NULL, entidade_id BIGINT UNSIGNED NULL,
  dados_antes JSON NULL, dados_depois JSON NULL,
  ip VARBINARY(16) NULL, user_agent VARCHAR(255) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_aud (entidade, entidade_id), KEY idx_aud_data (criado_em)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE metricas_diarias (                             -- pré-agregado para o dashboard
  data DATE NOT NULL, posto_id BIGINT UNSIGNED NOT NULL, servico_id BIGINT UNSIGNED NOT NULL,
  vagas_oferecidas INT UNSIGNED NOT NULL DEFAULT 0,
  marcacoes INT UNSIGNED NOT NULL DEFAULT 0,
  canceladas INT UNSIGNED NOT NULL DEFAULT 0,
  faltas INT UNSIGNED NOT NULL DEFAULT 0,
  walkins INT UNSIGNED NOT NULL DEFAULT 0,
  atendidos INT UNSIGNED NOT NULL DEFAULT 0,
  incompletos INT UNSIGNED NOT NULL DEFAULT 0,
  espera_media_seg INT UNSIGNED NULL, espera_p90_seg INT UNSIGNED NULL,
  atendimento_medio_seg INT UNSIGNED NULL,
  avaliacao_media DECIMAL(3,2) NULL,
  PRIMARY KEY (data, posto_id, servico_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE idempotencia (
  chave CHAR(36) PRIMARY KEY, resposta JSON NOT NULL, criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
