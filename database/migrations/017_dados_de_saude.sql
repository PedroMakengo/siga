-- Dados de saúde (SDD 16 §16.4, RF-81 e RF-82). Fora das clínicas, nada disto é usado: tudo fica a NULL.
ALTER TABLE utentes
  ADD COLUMN consentiu_saude_em DATETIME NULL AFTER aceitou_termos_em;

-- Filhos e outras pessoas a cargo de quem tem conta. Quem as junta dá o consentimento por elas.
CREATE TABLE dependentes (
  id                BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  utente_id         BIGINT UNSIGNED NOT NULL,                -- o responsável
  nome_completo     VARCHAR(150) NOT NULL,
  data_nascimento   DATE NOT NULL,
  parentesco        ENUM('FILHO','MENOR','PAIS','CONJUGE','OUTRO') NOT NULL,
  tipo_documento_id TINYINT UNSIGNED NULL,                   -- uma criança pode ainda não ter documento
  numero_documento  VARCHAR(30) NULL,
  consentiu_em      DATETIME NOT NULL,
  removido_em       DATETIME NULL,                           -- fica enquanto houver marcações dela
  criado_em         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_dep_utente (utente_id, removido_em),
  CONSTRAINT fk_dep_utente FOREIGN KEY (utente_id) REFERENCES utentes(id),
  CONSTRAINT fk_dep_tipo FOREIGN KEY (tipo_documento_id) REFERENCES tipos_documento(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NULL = a marcação é para o próprio
ALTER TABLE marcacoes
  ADD COLUMN dependente_id BIGINT UNSIGNED NULL AFTER utente_id,
  ADD CONSTRAINT fk_marc_dep FOREIGN KEY (dependente_id) REFERENCES dependentes(id);
