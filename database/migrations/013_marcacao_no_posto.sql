-- RF-62: quem marca pelo posto pode não ter email. Sem email não há login; os avisos seguem por SMS.
ALTER TABLE utentes MODIFY email VARCHAR(150) NULL;
