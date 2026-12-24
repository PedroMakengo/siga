-- Um lembrete por data marcada: quem reagenda recebe outro. O índice antigo só deixava um aviso de cada tipo por marcação.
ALTER TABLE notificacoes
  ADD COLUMN chave_unica VARCHAR(80) NULL AFTER utente_id,
  ADD UNIQUE KEY uq_notif_chave (chave_unica),
  ADD KEY idx_notif_marcacao (marcacao_id),
  DROP INDEX uq_notif_lembrete;

-- Cada suspensão "gasta" as faltas que a causaram: só contam as posteriores a esta data (RN-06)
ALTER TABLE utentes ADD COLUMN faltas_desde DATETIME NULL AFTER suspenso_ate;

ALTER TABLE marcacoes ADD KEY idx_marc_estado_data (estado, data, hora);

-- Último período em que cada tarefa do cron correu
CREATE TABLE tarefas (
  nome       VARCHAR(60) PRIMARY KEY,
  periodo    VARCHAR(20) NOT NULL,
  corrida_em DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
