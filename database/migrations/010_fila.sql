-- A sequência é por letra e não por serviço: dois serviços do mesmo posto podem ter a mesma letra.
-- A tabela ainda não era usada.
DROP TABLE sequencias_senha;
CREATE TABLE sequencias_senha (
  posto_id BIGINT UNSIGNED NOT NULL,
  data     DATE NOT NULL,
  letra    CHAR(1) NOT NULL,
  ultimo   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (posto_id, data, letra),
  CONSTRAINT fk_sequencias_posto FOREIGN KEY (posto_id) REFERENCES postos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE senhas
  ADD COLUMN token CHAR(32) NOT NULL AFTER numero,                -- endereço para acompanhar no telemóvel
  ADD COLUMN ordem_em DATETIME NOT NULL AFTER emitida_em,         -- lugar na fila (RN-20): hora marcada ou, se chegou depois, a de chegada
  ADD COLUMN ultima_chamada_em DATETIME NULL AFTER chamada_em,
  ADD COLUMN transferida_de BIGINT UNSIGNED NULL,
  ADD UNIQUE KEY uq_senha_token (token),
  ADD KEY idx_senhas_painel (posto_id, data, ultima_chamada_em),
  ADD KEY idx_senhas_balcao (balcao_id, estado),
  ADD CONSTRAINT fk_senhas_transferida FOREIGN KEY (transferida_de) REFERENCES senhas(id);

-- Cada linha é um intervalo: aberto ou em pausa. Só pode haver um por fechar em cada balcão e por funcionário.
ALTER TABLE sessoes_balcao
  ADD COLUMN aberta TINYINT GENERATED ALWAYS AS (IF(fim IS NULL, 1, NULL)) VIRTUAL,
  ADD UNIQUE KEY uq_sb_balcao (balcao_id, aberta),
  ADD UNIQUE KEY uq_sb_funcionario (funcionario_id, aberta);

ALTER TABLE postos ADD COLUMN painel_token_hash CHAR(64) NULL;
