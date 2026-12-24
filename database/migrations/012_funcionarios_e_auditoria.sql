-- RF-59: balcões que a pessoa pode abrir. Sem nenhum, pode abrir todos os dos seus postos.
CREATE TABLE funcionario_balcoes (
  funcionario_id BIGINT UNSIGNED NOT NULL, balcao_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (funcionario_id, balcao_id),
  CONSTRAINT fk_fb_funcionario FOREIGN KEY (funcionario_id) REFERENCES funcionarios(id),
  CONSTRAINT fk_fb_balcao FOREIGN KEY (balcao_id) REFERENCES balcoes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE funcionarios ADD UNIQUE KEY uq_funcionarios_numero (numero_mecanografico);

-- RF-67: consulta por pessoa
ALTER TABLE auditoria ADD KEY idx_aud_actor (actor_tipo, actor_id, criado_em);
