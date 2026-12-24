-- Médicos e marcação por médico (SDD 16 §16.3, RF-72 a RF-77). Fora das clínicas, nada disto é usado: tudo fica a 0 ou NULL.
CREATE TABLE profissionais (
  id             BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  nome           VARCHAR(150) NOT NULL,                      -- como o paciente o vê: "Dr.ª Ana Kiala"
  especialidade  VARCHAR(100) NULL,
  numero_ordem   VARCHAR(30) NULL UNIQUE,
  fotografia     CHAR(32) NULL,                              -- nome do ficheiro em storage/fotografias
  funcionario_id BIGINT UNSIGNED NULL UNIQUE,                -- conta com que atende, se tiver acesso ao SIGA
  activo         TINYINT(1) NOT NULL DEFAULT 1,
  criado_em      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_prof_func FOREIGN KEY (funcionario_id) REFERENCES funcionarios(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE profissional_servicos (
  profissional_id BIGINT UNSIGNED NOT NULL,
  servico_id      BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (profissional_id, servico_id),
  KEY idx_ps_servico (servico_id),
  CONSTRAINT fk_prs_prof FOREIGN KEY (profissional_id) REFERENCES profissionais(id),
  CONSTRAINT fk_prs_serv FOREIGN KEY (servico_id) REFERENCES servicos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE horarios_profissional (
  id              BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
  profissional_id BIGINT UNSIGNED NOT NULL,
  posto_id        BIGINT UNSIGNED NOT NULL,
  dia_semana      TINYINT UNSIGNED NOT NULL,                 -- 1 = segunda … 7 = domingo (ISO)
  hora_inicio     TIME NOT NULL,
  hora_fim        TIME NOT NULL,
  KEY idx_hprof (posto_id, profissional_id, dia_semana),
  CONSTRAINT fk_hprof_prof FOREIGN KEY (profissional_id) REFERENCES profissionais(id),
  CONSTRAINT fk_hprof_posto FOREIGN KEY (posto_id) REFERENCES postos(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE servicos
  ADD COLUMN com_profissional TINYINT(1) NOT NULL DEFAULT 0 AFTER permite_walkin;

-- 0 = sem médico. Não é NULL porque num índice único o MySQL aceitaria duas vagas iguais.
ALTER TABLE vagas
  ADD COLUMN profissional_id BIGINT UNSIGNED NOT NULL DEFAULT 0 AFTER servico_id,
  DROP INDEX uq_vaga,
  ADD UNIQUE KEY uq_vaga (posto_id, servico_id, data, hora_inicio, profissional_id);

ALTER TABLE marcacoes
  ADD COLUMN profissional_id BIGINT UNSIGNED NULL AFTER servico_id,
  ADD KEY idx_marc_prof (profissional_id, data, estado),
  ADD CONSTRAINT fk_marc_prof FOREIGN KEY (profissional_id) REFERENCES profissionais(id);

ALTER TABLE bloqueios
  ADD COLUMN profissional_id BIGINT UNSIGNED NULL AFTER balcao_id,
  ADD CONSTRAINT fk_bloq_prof FOREIGN KEY (profissional_id) REFERENCES profissionais(id);
