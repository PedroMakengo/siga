-- Aparelho de senhas (RF-39): cada posto pode ter um endereço próprio, como o do painel da TV.
ALTER TABLE postos
  ADD COLUMN aparelho_token_hash CHAR(64) NULL,
  ADD COLUMN aparelho_visto_em DATETIME NULL;                     -- último sinal, para a recepção saber se está ligado

-- No aparelho a prioridade só se pede; quem a dá é a recepção (RN-20).
ALTER TABLE senhas
  ADD COLUMN origem ENUM('RECEPCAO','APARELHO') NOT NULL DEFAULT 'RECEPCAO' AFTER tipo,
  ADD COLUMN prioridade_pedida TINYINT(1) NOT NULL DEFAULT 0 AFTER prioritario;
