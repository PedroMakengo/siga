-- Capacidade que a vaga devia ter. `capacidade` pode estar acima, enquanto houver mais marcações do que balcões:
-- quando uma é cancelada, o lugar a mais desaparece em vez de ser dado a outra pessoa.
ALTER TABLE vagas ADD COLUMN capacidade_prevista SMALLINT UNSIGNED NULL AFTER capacidade;
UPDATE vagas SET capacidade_prevista = capacidade;

-- Primeira data livre de cada posto ("Próxima vaga")
ALTER TABLE vagas ADD KEY idx_vagas_proxima (posto_id, data, hora_inicio);
