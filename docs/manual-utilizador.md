# Manual do utilizador

Para quem usa o SIGA no dia-a-dia: utentes, recepção, atendentes e gestores de cada estabelecimento. A instalação e a configuração geral estão no [manual do administrador](manual-administrador.md).

## 1. Utente

### Criar conta e marcar

1. Escolha **Criar conta** e preencha os dados do seu documento. Só pode haver uma conta por documento, email e telemóvel.
2. Abra o email que recebeu e confirme o endereço. Sem isso não pode marcar. O link vale 24 horas.
3. Escolha **Marcar atendimento** e siga os quatro passos: o posto e o serviço, os documentos a levar, o dia e a hora, e a confirmação. **Anterior** volta atrás sem perder o que escolheu.
4. A hora fica reservada durante 10 minutos. Leia a lista de documentos e escolha **Confirmar marcação**.

Recebe um email com o código, o comprovativo em PDF e a data para juntar ao calendário.

Quase todos os serviços permitem uma marcação por semana, de segunda a domingo. Se já tiver uma, o sistema mostra-a e deixa mudar a data ou cancelar.

### Mudar ou cancelar

Ao entrar, o **Início** mostra a próxima marcação, o código QR e o que levar. Para a mudar, abra-a em **Marcações**. Se não puder ir, cancele a tempo: assim não conta como falta. Quem falta 3 vezes em 90 dias não pode marcar durante 30 dias.

### No dia

1. Chegue 10 minutos antes e leia o código QR no aparelho de senhas, ou mostre-o na recepção, no telemóvel ou em papel.
2. Recebe uma senha. Pode ler o código do talão para acompanhar a sua vez no telemóvel.
3. Vá ao balcão quando a senha aparecer na televisão.

O QR funciona sem Internet se abrir o **Início** uma vez com ligação, nesse telemóvel. No menu do browser pode também instalar o SIGA como aplicação.

Uma hora depois do atendimento recebe um email para o avaliar. Tem 7 dias para o fazer.

### Os seus dados

Em **Segurança**, no menu ao lado, pode mudar a senha, terminar sessões noutros aparelhos, descarregar os seus dados e eliminar a conta. Eliminar a conta cancela as marcações futuras e não se pode anular.

No computador, a seta junto ao logótipo recolhe o menu e volta a abri-lo. Para **Sair**, carregue no círculo com as suas iniciais, no canto superior direito.

## 2. Recepção

Entre em `/admin`: a **Recepção** abre logo. Quem chega tira a senha no aparelho à entrada. À recepção vêm as pessoas que chegaram cedo ou tarde, que não têm o código ou que precisam de ajuda.

- **Com marcação:** leia o QR ou escreva o código. Confirme os dados e escolha **Emitir senha**.
- **Sem marcação:** escolha o serviço. Ao lado de cada um está o número de senhas que restam.
- **Pedem atendimento prioritário:** quem o pediu no aparelho aparece no topo. Confirme com a pessoa e escolha **Dar prioridade** ou **Recusar**.
- **Em espera:** a fila do posto. A estrela dá ou tira a prioridade, e a impressora mostra o talão outra vez.
- **Por chegar:** as marcações de hoje. Se a pessoa não tiver o código, procure-a pelo nome e escolha **Chegou**.
- **Aparelho de senhas sem sinal,** no topo: o aparelho está desligado ou sem rede. Dê as senhas na recepção.
- **Atendimento prioritário:** para grávidas, pessoas com 65 anos ou mais e pessoas com deficiência.

| O ecrã diz | O que fazer |
|---|---|
| Chegou cedo | Pode emitir a senha mesmo assim, se o posto o permitir |
| Chegou depois da hora, dentro da tolerância | Emita a senha. A pessoa perde o lugar que a hora lhe dava |
| Conta como falta | Pode dar uma senha prioritária, mas a falta mantém-se |
| É para outro posto ou para outro dia | Não é possível fazer check-in. Indique o posto ou o dia certo |

**Faça sempre o check-in.** Quem não o tiver fica com falta 15 minutos depois da hora, mesmo que tenha sido atendido.

### Agenda

Em **Agenda** estão as marcações do posto, por dia ou com a ocupação da semana.

- **Alguém telefona e não sabe o código:** pesquise pelo nome ou pelo documento. A pesquisa procura em todos os dias.
- **Mudar de dia:** escolha-o na faixa da semana. O número por baixo é o de marcações.
- **Check-in:** abre a Recepção já com a marcação escolhida.
- **Outras acções:** o botão dos três pontos, em cada marcação, tem reagendar, imprimir o comprovativo e cancelar.
- **Reagendar:** escolha outro dia e outra hora. O limite de uma marcação por semana mantém-se.
- **Cancelar:** indique o motivo e quem pediu. Se foi o posto, a mensagem pede desculpa. Em nenhum dos casos conta como falta.

O utente é sempre avisado, por SMS se não tiver email. Confirme com quem está a falar antes de mudar ou cancelar.

## 3. Atendente

1. Entre em `/admin`: o **Balcão** abre logo. Escolha o seu balcão. Vê quem está nos outros.
2. **Chamar próxima** (tecla espaço) chama a senha seguinte. A ordem é decidida pelo sistema.
3. Se a pessoa não aparecer, use **Chamar outra vez** (tecla R). Depois das chamadas todas pode marcar **Ausente**.
4. **Iniciar atendimento** (tecla I) quando a pessoa chegar. Pode ir marcando os documentos que ela trouxe.
5. No fim, **Concluir** (tecla F), **Falta documentação**, onde indica os documentos em falta, ou **Transferir** para outro serviço.

Use **Fazer pausa** quando sair do balcão, e **Fechar balcão** no fim do dia. As pausas não contam para o tempo de atendimento.

## 4. Gestor de estabelecimento

### Início

Mostra o dia de hoje e actualiza-se a cada 30 segundos.

- **Precisa de atenção:** avisa quando há pessoas à espera há mais de 20 minutos, ou quando ninguém ao balcão atende um serviço que tem fila.
- **Números de hoje:** em espera, espera média, atendidos, marcados, faltas e balcões abertos.
- **Balcões:** quem está em cada um, a senha que atende e quantas já atendeu.
- **Fila por serviço:** quantas pessoas esperam e quantos balcões abertos as podem atender.

Se gere vários postos, a lista **Postos** começa pelos que têm mais gente à espera. Escolha um para ver os seus balcões.

### Métricas

Escolha um período pronto (**7 dias**, **30 dias**, **Este mês**, **Mês passado**) ou as datas, e o serviço. Os filtros aplicam-se ao escolher. Cada número é comparado com o período anterior, do mesmo tamanho, e com a meta. A explicação está por baixo do nome.

Nas tabelas, toque no título de uma coluna para ordenar. Se gere vários postos, **Comparar postos** mostra-os lado a lado, com a primeira vaga livre de cada um.

- **Espera de 90 % das pessoas:** nove em cada dez esperaram este tempo ou menos.
- **Procura sem lugar:** vezes em que alguém procurou uma vaga num dia esgotado ou não conseguiu senha.
- **Procura por dia da semana e hora:** a cor mais forte mostra quando precisa de mais balcões.

### Relatórios

Escolha o relatório, acerte as datas e descarregue em PDF, Excel ou CSV. As datas que escolher num relatório passam para os outros. Os muito grandes são preparados à parte: recebe um email e o ficheiro aparece em **Relatórios pedidos**, durante 7 dias.

Todas as manhãs às 6 horas recebe por email a **Agenda do dia** em PDF: imprima-a, para poder atender se o sistema falhar.

Os ficheiros têm dados pessoais. Guarde-os num sítio seguro e apague-os quando já não precisar.

### Funcionários

Crie as contas do pessoal do seu posto, com o perfil Recepcionista ou Atendente, e escolha os balcões que cada um pode abrir. A senha provisória segue por email. Quem a perder recebe outra com **Repor acesso**, no botão dos três pontos da ficha. A lista mostra quem está ao balcão, quem ainda não mudou a senha provisória e a última entrada de cada um. Desactive quem deixar de trabalhar no posto: perde o acesso nesse momento.

### Marcar por outra pessoa

Para quem telefona ou vai ao posto. Em **Agenda**, escolha **Nova marcação**:

1. Escreva o documento de identificação. Se a pessoa já tiver conta, passa logo ao serviço.
2. Se não tiver, preencha os dados que estão no documento e o telemóvel. O email é opcional. Antes de assinalar a caixa dos termos, explique-os à pessoa.
3. Escolha o serviço, o dia e a hora, e diga se foi pedida no posto ou por telefone.

- **O limite por semana e a antecedência mínima são os mesmos.** Se a pessoa já tiver uma marcação, o sistema mostra-a para a poder reagendar.
- **Suspensos por faltas** podem marcar no posto. Contas bloqueadas não.
- **Com email,** a pessoa recebe um link para definir a senha e passa a poder usar o portal. **Sem email,** só recebe SMS. Pode acrescentá-lo mais tarde: procure a pessoa em **Nova marcação** e escolha **Acrescentar email**.

### Utentes

Pesquise por nome, documento, email ou telemóvel. Só aparecem pessoas que já marcaram nos seus postos, e cada ficha que abre fica registada. **Suspensas por faltas** e **Bloqueadas** mostram logo essas contas.

A ficha mostra as próximas marcações, o histórico e os dados da pessoa. As acções estão no botão dos três pontos, ou no aviso do topo se a conta estiver suspensa ou bloqueada.

- **Levantar suspensão:** quando a pessoa tem uma razão válida para as faltas. O motivo é obrigatório.
- **Bloquear conta:** a pessoa deixa de poder entrar. As marcações que já tem mantêm-se.

### Fechar o posto ou um balcão

1. Em **Bloqueios e feriados**, escolha **Novo bloqueio** e indique o início e o fim, ou use um período rápido, como **Resto de hoje**.
2. Se houver marcações, o sistema mostra quais são.
3. Escolha entre movê-las para a vaga mais próxima e cancelá-las. Os utentes são avisados e não ficam com falta.

A lista separa os bloqueios em curso dos que ainda vão começar. **Levantar** volta a abrir as horas. Em **Feriados**, vê os dias fechados de cada ano e quanto falta para o próximo.

### Dados de saúde (só em clínicas)

- **Consentimento:** o paciente dá-o ao criar a conta ou na primeira marcação, e pode retirá-lo em **Segurança**. Sem ele não se marca. Ao telefone, peça-o antes de assinalar a caixa.
- **Filhos e outras pessoas a cargo:** o paciente junta-as em **Pessoas a cargo** e escolhe **Para quem é?** ao confirmar. Na recepção, use **Juntar pessoa** em **Nova marcação**. Se a criança não tiver documento, peça o do responsável.
- **Observações:** só a recepção da clínica e o médico as podem abrir, em **Ver as observações**. Cada abertura fica registada.

### Médicos (só em clínicas)

Em **Médicos**, escolha **Novo médico**, preencha os dados e assinale as consultas que faz. A seguir, defina o horário em cada clínica: **Usar o da clínica** copia o horário de abertura. Os pacientes podem marcar assim que o guardar.

- **Conta no SIGA:** com ela, o médico chama os seus pacientes e vê só a sua agenda. Crie primeiro a conta em **Funcionários**. Sem ela, outra pessoa chama por ele.
- **Férias e ausências:** em **Bloqueios e feriados**, escolha a clínica e o médico. As marcações são movidas ou canceladas, com aviso aos pacientes. Se ele trabalhar em duas clínicas, crie um bloqueio em cada uma.
- **Trocar de médico:** o paciente não o pode fazer. Abra a marcação na **Agenda**, escolha **Reagendar** e outro médico. O paciente é avisado.
- **Análises e exames:** na ficha da consulta, desligue **Marca-se com médico**.

### Serviços (administrador)

Em **Serviços**, pesquise ou escolha uma categoria. **Inactivos** mostra os que não aparecem no portal. A ficha tem os dados, os documentos e as regras de marcação; ao lado vê a senha e o resumo como ficam para o utente, e os postos onde o serviço se presta.

- **Documentos:** Enter passa ao seguinte. Se colar uma lista, cada linha fica um documento.
- **Letra da senha:** não pode repetir-se entre serviços do mesmo posto.
- **Desactivar:** está no botão dos três pontos. Só é possível se não houver marcações a partir de hoje.
- **Categorias:** a ordem no portal segue o número de cada uma. Só se apagam as que não têm serviços.

### Horário e balcões

Em **Postos**, abra o seu posto. Em **Horário**, cada dia mostra as horas abertas; o botão + junta um intervalo. Em **Vagas**, vê quantos lugares de cada dia já estão ocupados. As vagas acertam-se sozinhas quando muda o horário ou os balcões. As marcações já feitas nunca são apagadas: se ficarem fora do horário, o sistema avisa.
