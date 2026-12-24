-- Chaves que o DDL do SDD não escreve, mas que a convenção de 05 §5.1 pede (RESTRICT em todas).
-- Ficam aqui no fim porque algumas tabelas referem outras criadas mais tarde.

ALTER TABLE tokens
  ADD CONSTRAINT fk_tokens_utente      FOREIGN KEY (utente_id)      REFERENCES utentes(id),
  ADD CONSTRAINT fk_tokens_funcionario FOREIGN KEY (funcionario_id) REFERENCES funcionarios(id);

ALTER TABLE bloqueios
  ADD CONSTRAINT fk_bloq_posto   FOREIGN KEY (posto_id)   REFERENCES postos(id),
  ADD CONSTRAINT fk_bloq_servico FOREIGN KEY (servico_id) REFERENCES servicos(id),
  ADD CONSTRAINT fk_bloq_balcao  FOREIGN KEY (balcao_id)  REFERENCES balcoes(id),
  ADD CONSTRAINT fk_bloq_autor   FOREIGN KEY (criado_por) REFERENCES funcionarios(id);

ALTER TABLE balcao_servicos
  ADD CONSTRAINT fk_bs_balcao  FOREIGN KEY (balcao_id)  REFERENCES balcoes(id),
  ADD CONSTRAINT fk_bs_servico FOREIGN KEY (servico_id) REFERENCES servicos(id);

ALTER TABLE vagas
  ADD CONSTRAINT fk_vagas_posto   FOREIGN KEY (posto_id)   REFERENCES postos(id),
  ADD CONSTRAINT fk_vagas_servico FOREIGN KEY (servico_id) REFERENCES servicos(id);

ALTER TABLE marcacoes
  ADD CONSTRAINT fk_marc_funcionario FOREIGN KEY (criado_por_funcionario_id) REFERENCES funcionarios(id);

ALTER TABLE marcacao_historico
  ADD CONSTRAINT fk_mh_marcacao FOREIGN KEY (marcacao_id) REFERENCES marcacoes(id);

ALTER TABLE senhas
  ADD CONSTRAINT fk_senhas_posto       FOREIGN KEY (posto_id)       REFERENCES postos(id),
  ADD CONSTRAINT fk_senhas_servico     FOREIGN KEY (servico_id)     REFERENCES servicos(id),
  ADD CONSTRAINT fk_senhas_marcacao    FOREIGN KEY (marcacao_id)    REFERENCES marcacoes(id),
  ADD CONSTRAINT fk_senhas_balcao      FOREIGN KEY (balcao_id)      REFERENCES balcoes(id),
  ADD CONSTRAINT fk_senhas_funcionario FOREIGN KEY (funcionario_id) REFERENCES funcionarios(id);

ALTER TABLE sequencias_senha
  ADD CONSTRAINT fk_seq_posto   FOREIGN KEY (posto_id)   REFERENCES postos(id),
  ADD CONSTRAINT fk_seq_servico FOREIGN KEY (servico_id) REFERENCES servicos(id);

ALTER TABLE sessoes_balcao
  ADD CONSTRAINT fk_sb_funcionario FOREIGN KEY (funcionario_id) REFERENCES funcionarios(id),
  ADD CONSTRAINT fk_sb_balcao      FOREIGN KEY (balcao_id)      REFERENCES balcoes(id);

ALTER TABLE avaliacoes
  ADD CONSTRAINT fk_aval_marcacao FOREIGN KEY (marcacao_id) REFERENCES marcacoes(id),
  ADD CONSTRAINT fk_aval_senha    FOREIGN KEY (senha_id)    REFERENCES senhas(id);

ALTER TABLE perfil_permissoes
  ADD CONSTRAINT fk_pp_perfil    FOREIGN KEY (perfil_id)    REFERENCES perfis(id),
  ADD CONSTRAINT fk_pp_permissao FOREIGN KEY (permissao_id) REFERENCES permissoes(id);

ALTER TABLE funcionarios
  ADD CONSTRAINT fk_func_perfil FOREIGN KEY (perfil_id) REFERENCES perfis(id);

ALTER TABLE funcionario_postos
  ADD CONSTRAINT fk_fp_funcionario FOREIGN KEY (funcionario_id) REFERENCES funcionarios(id),
  ADD CONSTRAINT fk_fp_posto       FOREIGN KEY (posto_id)       REFERENCES postos(id);

ALTER TABLE notificacoes
  ADD CONSTRAINT fk_notif_marcacao FOREIGN KEY (marcacao_id) REFERENCES marcacoes(id),
  ADD CONSTRAINT fk_notif_utente   FOREIGN KEY (utente_id)   REFERENCES utentes(id);

ALTER TABLE metricas_diarias
  ADD CONSTRAINT fk_met_posto   FOREIGN KEY (posto_id)   REFERENCES postos(id),
  ADD CONSTRAINT fk_met_servico FOREIGN KEY (servico_id) REFERENCES servicos(id);
