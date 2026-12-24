-- Textos dos SMS com menos de 160 caracteres, para cada aviso custar um só SMS.
-- Só muda os que ainda têm o texto original: compara letra a letra, para não apagar o que foi editado no backoffice.
UPDATE modelos_notificacao SET corpo = 'SIGA: Marcacao {{codigo}}: {{data}} as {{hora}}, {{posto}}. Ver ou cancelar: {{link_marcacao}}'
  WHERE chave = 'marcacao_confirmada' AND canal = 'SMS' AND corpo COLLATE utf8mb4_bin = 'SIGA: Marcacao {{codigo}} confirmada. {{servico}}, {{data}} as {{hora}}, {{posto}}. Ver ou cancelar: {{link_marcacao}}';
UPDATE modelos_notificacao SET corpo = 'SIGA: Marcacao {{codigo}} mudou para {{data}} as {{hora}}, {{posto}}. Ver: {{link_marcacao}}'
  WHERE chave = 'marcacao_reagendada' AND canal = 'SMS' AND corpo COLLATE utf8mb4_bin = 'SIGA: Marcacao {{codigo}} mudou para {{data}} as {{hora}}. {{servico}}, {{posto}}. Ver: {{link_marcacao}}';
UPDATE modelos_notificacao SET corpo = 'SIGA: O posto cancelou a marcacao {{codigo}} de {{data}} as {{hora}}. Desculpe. Marcar outra: {{link_marcar}}'
  WHERE chave = 'marcacao_cancelada_posto' AND canal = 'SMS' AND corpo COLLATE utf8mb4_bin = 'SIGA: O posto cancelou a sua marcacao {{codigo}} de {{data}} as {{hora}}. Pedimos desculpa. Marque outra data: {{link_marcar}}';
UPDATE modelos_notificacao SET corpo = 'SIGA: O posto mudou a marcacao {{codigo}} para {{data}} as {{hora}}. Desculpe. Mudar ou cancelar: {{link_marcacao}}'
  WHERE chave = 'marcacao_movida_posto' AND canal = 'SMS' AND corpo COLLATE utf8mb4_bin = 'SIGA: O posto mudou a sua marcacao {{codigo}} para {{data}} as {{hora}}. Pedimos desculpa. Mudar ou cancelar: {{link_marcacao}}';
UPDATE modelos_notificacao SET corpo = 'SIGA: Lembrete - {{data}} as {{hora}}, {{posto}}. Chegue 10 min antes. Cancelar: {{link_marcacao}}'
  WHERE chave = 'marcacao_lembrete' AND canal = 'SMS' AND corpo COLLATE utf8mb4_bin = 'SIGA: Lembrete - {{data}} as {{hora}}, {{servico}}, {{posto}}. Chegue 10 min antes. Nao pode ir? Cancele: {{link_marcacao}}';
