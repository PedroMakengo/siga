-- O registo só pede nome, telemóvel, email e senha. O documento junta-se ao confirmar a primeira marcação,
-- e a data de nascimento só quando a consulta tem idade mínima. O índice único do documento aceita vários vazios.
ALTER TABLE utentes
  MODIFY tipo_documento_id TINYINT UNSIGNED NULL,
  MODIFY numero_documento VARCHAR(30) NULL,
  MODIFY data_nascimento DATE NULL;
