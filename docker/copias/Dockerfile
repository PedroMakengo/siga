# A mesma versão do MySQL do docker-compose.yml, para o mysqldump ser compatível.
FROM mysql:8.4
COPY copiar.sh /usr/local/bin/siga-copiar
RUN chmod 755 /usr/local/bin/siga-copiar
ENTRYPOINT ["siga-copiar"]
CMD []
