-- As médias não se podem somar entre dias, serviços ou postos: guardam-se as somas e as contagens.
-- A tabela ainda não era usada.
DROP TABLE metricas_diarias;
CREATE TABLE metricas_diarias (
  data DATE NOT NULL, posto_id BIGINT UNSIGNED NOT NULL, servico_id BIGINT UNSIGNED NOT NULL,
  vagas_oferecidas     INT UNSIGNED NOT NULL DEFAULT 0,
  marcacoes            INT UNSIGNED NOT NULL DEFAULT 0,   -- confirmadas, com todos os desfechos das colunas seguintes
  marcacoes_atendidas  INT UNSIGNED NOT NULL DEFAULT 0,
  faltas               INT UNSIGNED NOT NULL DEFAULT 0,   -- não fez check-in
  ausentes             INT UNSIGNED NOT NULL DEFAULT 0,   -- fez check-in e não respondeu às chamadas
  canceladas           INT UNSIGNED NOT NULL DEFAULT 0,
  por_atender          INT UNSIGNED NOT NULL DEFAULT 0,
  antecedencia_soma_dias INT UNSIGNED NOT NULL DEFAULT 0,
  walkins              INT UNSIGNED NOT NULL DEFAULT 0,
  atendidos            INT UNSIGNED NOT NULL DEFAULT 0,   -- senhas CONCLUIDA e INCOMPLETA
  atendidos_marcacao   INT UNSIGNED NOT NULL DEFAULT 0,
  incompletos          INT UNSIGNED NOT NULL DEFAULT 0,
  espera_n             INT UNSIGNED NOT NULL DEFAULT 0,
  espera_soma_seg      INT UNSIGNED NOT NULL DEFAULT 0,
  marcados_chamados    INT UNSIGNED NOT NULL DEFAULT 0,
  marcados_a_horas     INT UNSIGNED NOT NULL DEFAULT 0,
  atendimento_n        INT UNSIGNED NOT NULL DEFAULT 0,
  atendimento_soma_seg INT UNSIGNED NOT NULL DEFAULT 0,
  avaliacoes_n         INT UNSIGNED NOT NULL DEFAULT 0,
  avaliacoes_soma      INT UNSIGNED NOT NULL DEFAULT 0,
  sem_vagas            INT UNSIGNED NOT NULL DEFAULT 0,
  sem_quota            INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (data, posto_id, servico_id),
  KEY idx_metricas_posto (posto_id, data)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Quantas pessoas esperaram cada número de minutos. Permite calcular o P90 de qualquer período.
CREATE TABLE metricas_esperas (
  data DATE NOT NULL, posto_id BIGINT UNSIGNED NOT NULL, servico_id BIGINT UNSIGNED NOT NULL,
  minutos SMALLINT UNSIGNED NOT NULL, total INT UNSIGNED NOT NULL,
  PRIMARY KEY (data, posto_id, servico_id, minutos)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE metricas_horas (
  data DATE NOT NULL, posto_id BIGINT UNSIGNED NOT NULL, servico_id BIGINT UNSIGNED NOT NULL, hora TINYINT UNSIGNED NOT NULL,
  marcados INT UNSIGNED NOT NULL DEFAULT 0, walkins INT UNSIGNED NOT NULL DEFAULT 0, atendidos INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (data, posto_id, servico_id, hora)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE metricas_funcionarios (
  data DATE NOT NULL, posto_id BIGINT UNSIGNED NOT NULL, funcionario_id BIGINT UNSIGNED NOT NULL,
  atendidos INT UNSIGNED NOT NULL DEFAULT 0,
  atendimento_n INT UNSIGNED NOT NULL DEFAULT 0, atendimento_soma_seg INT UNSIGNED NOT NULL DEFAULT 0,
  aberto_seg INT UNSIGNED NOT NULL DEFAULT 0, pausa_seg INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (data, posto_id, funcionario_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- K14. Só contagens, sem dizer quem foi.
CREATE TABLE procura_nao_satisfeita (
  data DATE NOT NULL, posto_id BIGINT UNSIGNED NOT NULL, servico_id BIGINT UNSIGNED NOT NULL,
  motivo ENUM('SEM_VAGAS','SEM_QUOTA') NOT NULL, total INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (posto_id, data, servico_id, motivo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE sessoes_balcao ADD KEY idx_sb_inicio (balcao_id, inicio);

-- Relatórios grandes, feitos pelo cron
CREATE TABLE exportacoes (
  id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  funcionario_id BIGINT UNSIGNED NOT NULL,
  tipo VARCHAR(30) NOT NULL, formato VARCHAR(5) NOT NULL, filtros JSON NOT NULL,
  estado ENUM('PENDENTE','A_GERAR','PRONTA','FALHOU') NOT NULL DEFAULT 'PENDENTE',
  ficheiro VARCHAR(80) NULL,
  criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, iniciado_em DATETIME NULL, pronto_em DATETIME NULL,
  KEY idx_exportacoes_funcionario (funcionario_id, criado_em), KEY idx_exportacoes_estado (estado, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pesquisa de utentes e retenção
ALTER TABLE utentes ADD KEY idx_utentes_nome (nome_completo), ADD COLUMN motivo_bloqueio VARCHAR(255) NULL AFTER estado, ADD COLUMN anonimizado_em DATETIME NULL;
