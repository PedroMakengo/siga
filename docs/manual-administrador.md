# Manual do administrador

Para quem instala, configura e mantém o SIGA. O uso diário está no [manual do utilizador](manual-utilizador.md).

## 1. Pôr em produção

Precisa de PHP 8.2 ou superior (com `pdo_mysql`, `mbstring`, `gd`, `xmlwriter` e `zip`), MySQL 8 e HTTPS. O MariaDB não serve.

1. O `DocumentRoot` tem de ser a pasta `public/`. Nenhuma outra pode ser acessível pela Internet.
2. Copie `.env.example` para `.env` e preencha pelo menos:

| Variável | Valor |
|---|---|
| `APP_ENV`, `APP_DEBUG` | `production`, `false` |
| `APP_URL` | O endereço público, com `https://` |
| `APP_CHAVE` | Um texto longo e aleatório. Assina os códigos QR: se mudar, os já emitidos deixam de funcionar |
| `DB_*` | Dados do MySQL, com um utilizador só para esta base |
| `DB_PERSISTENTE` | `true`, com o `max_connections` do MySQL acima do número de processos do PHP |
| `MAIL_*`, `SMS_*` | Servidor de email e fornecedor de SMS |

3. `composer install --no-dev --optimize-autoloader`
4. `php bin/console bd:criar`, `migrar` e `seed`, **sem** `--demo`. A senha do administrador aparece uma única vez.
5. Active o OPcache.
6. Junte ao cron uma única linha, com o utilizador do servidor web:

```
* * * * * php /caminho/do/projecto/bin/console cron
```

7. Confirme que `/health` responde com `"ok": true` e ponha-o na monitorização.

Sem o cron não há emails, lembretes, faltas, vagas novas nem métricas.

## 2. Primeira entrada

Entre em `/admin/entrar`, mude a senha provisória e leia o código QR com uma aplicação de autenticação. O segundo factor é obrigatório para o Administrador e o Gestor central.

Se alguém perder a senha ou o telemóvel, abra a pessoa em **Funcionários** e escolha **Repor acesso**. Recebe por email uma senha provisória e associa de novo o telemóvel.

Se for o único Administrador a perder o acesso, use a linha de comandos:

```
php bin/console funcionario:repor pessoa@exemplo.ao
```

## 3. Configurar

Faça-o por esta ordem:

1. **Entidades**, em Postos.
2. **Categorias e serviços:** duração, documentos necessários, limite por semana e se aceita pessoas sem marcação.
3. **Postos:** dados, horário, serviços, balcões. Um posto novo nasce inactivo.
4. **Feriados**, em Bloqueios e feriados.
5. **Active o posto.** As vagas são criadas nesse momento e, depois, todos os dias.
6. **Painel TV**, no separador do posto. O endereço só é mostrado uma vez. O som da chamada sai neste painel, não no computador do balcão, e só depois de carregar em **Começar**.
7. **Aparelho de senhas**, se o posto tiver um ecrã táctil à entrada. Gere o endereço no separador do posto e abra-o nesse ecrã com o Chrome em `--kiosk --kiosk-printing`, para imprimir sem perguntar. O leitor de QR tem de funcionar como teclado e acabar com Enter.

O número de lugares online é o dos balcões menos a quota para quem vem sem marcação.

### Parâmetros

Em **Configurações**. Enquanto muda um valor, **Na prática** mostra o que acontece a uma marcação às 10:00. A seta ao lado do campo volta ao valor de origem.

Alguns podem ter outro valor em cada posto, no separador **Parâmetros** do posto. Aqui vê quais os postos que o têm.

| Parâmetro | Atenção |
|---|---|
| Antecedência mínima e máxima | Definem os dias que aparecem no calendário |
| Tolerância de atraso | Depois disso a marcação passa a falta |
| Faltas, período e suspensão | Aplicam-se às faltas seguintes. As suspensões em curso não mudam |
| Meses até as marcações ficarem sem dados pessoais | Por omissão 24. **Não se pode recuperar** o que já foi anonimizado |

### Mensagens

Em **Mensagens** pode mudar os emails e SMS que o sistema envia sozinho. Cada mensagem tem um botão por canal. Um ponto azul indica que o texto foi alterado.

1. Carregue em **Email** ou **SMS** e altere o texto. Os botões de **Inserir no texto** põem o nome, a data ou o link no sítio do cursor.
2. Veja o resultado em **Pré-visualização**. Nos SMS, repare em quantos vai pagar: letras como **ã** e **ç** reduzem cada SMS de 160 para 70 caracteres.
3. Use **Enviar-me um teste** e só depois **Guardar**.

- As mudanças valem para as próximas mensagens. As que já estão à espera de envio seguem com o texto antigo.
- Desligue **Enviar esta mensagem** se não a quiser. As que dão acesso à conta são sempre enviadas.
- **Repor o texto original**, no menu dos três pontos, volta ao texto que vem com o sistema.

## 4. Funcionários e perfis

### Criar contas

Em **Funcionários → Novo funcionário**, indique o nome, o email, o perfil e os postos. A pessoa recebe por email uma senha provisória e tem de a mudar na primeira entrada. O servidor de email tem de estar a funcionar.

- **Balcões que pode abrir:** se não marcar nenhum, pode abrir todos os dos seus postos.
- **Quem sai do posto** deve ser desactivado. As contas não se apagam, para a auditoria continuar a dizer quem fez o quê.
- Um gestor de posto cria e gere só o pessoal dos seus postos.

### Perfis

| Perfil | Vê | Faz |
|---|---|---|
| Administrador | Tudo | Tudo |
| Gestor central | Todos os postos | Só consulta |
| Gestor de estabelecimento | Os seus estabelecimentos | Horários, balcões, bloqueios, utentes, relatórios |
| Médico | A sua clínica | A sua agenda e os seus pacientes |
| Recepcionista | O seu posto | Check-in, senhas, agenda, marcar em nome de um utente |
| Atendente | O seu balcão | Atendimento |

Em **Perfis** pode criar outros e escolher as permissões de cada um: abra o perfil, marque ou desmarque e carregue em **Guardar**. **Comparar** mostra todos lado a lado. As mudanças valem de imediato, mesmo para quem já entrou. O perfil Administrador não se altera, e ninguém muda o seu próprio perfil.

### Auditoria

**Auditoria** mostra quem fez o quê, quando e de que endereço, com os dados de antes e de depois. Inclui as consultas a fichas de utentes. Carregue numa linha para ver o que mudou. **Histórico do último ano** mostra tudo o que se fez nesse registo. Filtre por período, pessoa, assunto ou acção, e exporte para CSV até 20 000 registos de cada vez. Os registos não se podem alterar no SIGA.

## 5. Métricas

São recalculadas a cada 15 minutos, e os últimos dias todas as noites, para juntar as avaliações que entretanto chegaram. Se corrigir dados à mão, recalcule o período:

```
php bin/console metricas:agregar --de=2026-12-01 --ate=2026-12-31
```

Não recalcule períodos anteriores aos meses de retenção sem necessidade. **Rede** compara os postos e assinala os que têm a primeira vaga a mais de 10 dias.

Os relatórios com mais de 50 000 linhas são feitos pelo cron. Quem os pediu recebe um email, e o ficheiro é apagado ao fim de 7 dias.

## 6. Dados pessoais

- **Pedido de eliminação:** o utente pode fazê-lo na conta dele. Se o pedir por outra via, confirme a identidade e use **Eliminar dados pessoais** na ficha. Só o Administrador o pode fazer, e não se anula.
- **Pedido de acesso:** o utente descarrega os dados em A minha conta → Segurança.
- **Retenção:** todas as noites, as marcações mais antigas do que o prazo ficam sem nome nem documento. As métricas mantêm-se.
- **Clínicas:** as pessoas a cargo seguem a conta do responsável, tanto ao descarregar como ao eliminar os dados. Em **Auditoria**, a acção **Observações da marcação abertas** diz quem leu o que o paciente escreveu. O administrador não as pode abrir.

Os textos de Termos, Privacidade, Acessibilidade e Sugestões têm de ser fornecidos pela entidade antes da abertura ao público.

## 7. Manutenção

**Actualizar.** Faça uma cópia de segurança e depois:

```
composer install --no-dev --optimize-autoloader
php bin/console migrar
php bin/console seed
```

O `seed` junta permissões, parâmetros e modelos novos, sem mexer nos existentes.

**Cópias de segurança.** O SIGA não as faz. Agende um `mysqldump --single-transaction` diário, cifrado, guardado fora do servidor durante 30 dias, e teste a reposição todos os meses. Guarde também o `.env` e, numa clínica, a pasta `storage/fotografias`.

**Pastas com escrita.** Todas as que estão em `storage`.

**Teste de carga**, em staging e a partir de outra máquina:

```
php tests/carga/preparar.php chaves.json
node tests/carga/correr.mjs https://staging.exemplo.ao chaves.json
php tests/carga/preparar.php --limpar
```

### Problemas frequentes

| Sintoma | Causa provável |
|---|---|
| Não saem emails | O cron não corre, ou `MAIL_*` está errado: confirme com `php bin/console correio:testar pessoa@exemplo.ao`. O erro de cada envio está na tabela `notificacoes` |
| O calendário não tem dias | Posto inactivo, sem horário, sem serviços, ou nenhum balcão atende o serviço |
| Muitas faltas de um dia para o outro | A recepção não está a fazer check-in |
| Métricas paradas | O cron não corre. Veja na tabela `tarefas` quando correu cada tarefa |
| «Não foi possível abrir a página» | Veja `storage/logs/siga-AAAA-MM-DD.log` pelo código do pedido |
