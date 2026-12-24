# 07 — Portal do utente

Layout: cabeçalho com logótipo, "Serviços", "Postos", "Ajuda", botão **Marcar atendimento** e menu da conta (ou "Entrar / Criar conta"). Em mobile, o menu abre num `Sheet` lateral. Rodapé com Avisos legais, Política de privacidade, Acessibilidade e Sugestões/Reclamações (como no portal do MNE).

## 7.1 Mapa de páginas

| Rota | Página | Acesso |
|------|--------|--------|
| `/` | Início: capa com Luanda e procura de vagas, o que é o SIGA, quatro passos animados pelo scroll, demonstração do balcão, serviços com o que levar, mapa dos postos e perguntas | Público |
| `/servicos`, `/servicos/{slug}` | Catálogo e detalhe do serviço (documentos necessários, duração, custo, postos onde existe) | Público |
| `/postos`, `/postos/{codigo}` | Lista com filtro por província + mapa, detalhe do posto | Público |
| `/entrar` | Login | Visitante |
| `/registo` | Criar conta | Visitante |
| `/verificar-email/{token}` · `/recuperar-senha` · `/redefinir-senha/{token}` | Fluxos da conta | Visitante |
| `/marcar` | Assistente de marcação | Utente verificado |
| `/conta` | Painel do utente: próxima marcação, o que levar e atendimentos anteriores | Utente |
| `/conta/marcacoes` | As minhas marcações | Utente |
| `/conta/marcacoes/{codigo}` | Detalhe + QR + acções | Utente |
| `/conta/perfil` · `/conta/seguranca` | Dados pessoais, senha, sessões activas | Utente |
| `/ajuda` | FAQ | Público |
| `/legal`, `/privacidade`, `/acessibilidade`, `/sugestoes` | Páginas institucionais | Público |

## 7.2 Ecrã de entrada (inspirado no MNE)

Cartão central "Bem-vindo!" com:
- Texto: "Para marcar um atendimento precisa de uma conta."
- Opção 1 — **Entrar com email e senha** (formulário).
- Opção 2 — **Autenticação com o sistema nacional de identidade** (botão desactivado com a etiqueta "Brevemente", Fase 2).
- Ligações "Esqueceu-se da senha?" e "Ainda não tem conta? Registe-se".

## 7.3 Registo (`/registo`)

Formulário numa só página, em 2 grupos (`Card`):

1. **Identificação**: nome completo; tipo de documento (`Select`: BI, Passaporte, Cartão de residente); n.º do documento (validação de formato ao sair do campo, via AJAX para ver se já existe); data de nascimento; NIF (opcional).
2. **Contactos e acesso**: email; telemóvel (prefixo +244 por omissão); senha (indicador de força, mín. 8 caracteres com letras e números); confirmar senha; ✔ aceito os Termos e a Política de Privacidade.

Depois de submeter: página "Verifique o seu email", com botão "Reenviar" (cooldown de 60 s visível).

Erros de unicidade (RN-10): "Já existe uma conta com este documento. [Recuperar acesso]". Nunca revelar o email da outra conta.

## 7.4 Assistente de marcação (`/marcar`)

Quatro passos: **1** Escolher posto e serviço, **2** Documentos, **3** Data e hora, **4** Confirmar. No topo de cada um (`components/passos.php`): o nome do passo, «Próximo: …», o contador «1/4» e a barra de 4 troços (verde é feito, azul é o actual, cinzento falta), que o candongueiro percorre. Em baixo, «Anterior» e «Seguinte» (`components/passo-botoes.php`); abaixo de 1024 px ficam presos ao fundo, no lugar da barra de atalhos. Ao lado, o resumo do que já se escolheu e a caixa «Informação» com a ajuda do passo.

Os passos mudam por AJAX, sem recarregar a página. O estado fica todo no endereço, por isso o «Voltar» do browser funciona e recarregar não perde nada: sem `posto` ou `servico` é o passo 1; com os dois, o 2; com `data` ou `passo=3`, o 3; com `marcacao` (a reserva), o 4. `passo=1` volta ao primeiro com as escolhas feitas.

**Passo 1 — Posto e serviço**
- Três listas (`components/escolha.php`, `js/marcar/escolha.js`): posto, categoria e serviço. Cada uma tem pesquisa, sem ligar a acentos, e só fica activa depois da anterior. Mudar uma limpa as seguintes.
- Cada posto mostra o município, o horário de hoje e a próxima vaga. «Mostrar os mais perto de mim» ordena-os por distância.
- Com um só posto, já vem escolhido. Quem chega pela página de um serviço (`?servico=`) só vê os postos que o prestam e, ao escolher um, a categoria e o serviço ficam preenchidos.
- Teclado: setas, Enter e Esc. Sem JavaScript são listas normais do browser.

**Passo 2 — Documentos**
- Só para ler: o que levar, a duração prevista, o custo indicativo e a idade mínima, se houver.

**Passo 3 — Data e hora**
- Calendário mensal, sempre aberto, com a semana a começar na segunda. Só os dias com vaga podem ser escolhidos; tocar noutro diz porquê (fechado, esgotado, fora da janela, **limite semanal**).
- Os períodos do dia (ex.: 08:00 – 08:15) em duas colunas, por Manhã e Tarde, com «Últimas 2» quando restam 3 ou menos. Os cheios ficam visíveis, a cinzento e desactivados. Mudar o dia limpa a hora.
- Se já houver marcação para esse serviço (RN-01), um aviso com «Reagendar» e «Cancelar» essa marcação.
- «Seguinte» faz `POST /marcacoes/reservar`. Se a vaga acabou de esgotar (409 `VAGA_ESGOTADA`): notificação e actualização das horas.

**Passo 4 — Confirmar**
- «Esta hora está guardada para si durante 09:59» (RN-07). «Anterior» liberta a hora.
- Resumo: posto (com mapa), serviço, data e hora, duração, documentos, dados do utente (só leitura, com ligação ao perfil).
- «Li a lista de documentos necessários». Observações (opcional, 500 caracteres).
- **Confirmar marcação** (`Idempotency-Key`). A seguir, a página da marcação com a barra toda verde, o **código**, o QR, o comprovativo em PDF e o calendário (.ics). Seguem o email e o SMS.

## 7.5 Área do utente

Layout `layouts/conta.php`, sem o cabeçalho nem o rodapé do site: menu ao lado só com as páginas da conta (Início, Marcações, Dados pessoais, Segurança) e um topo com Serviços, Postos, Ajuda, **Marcar atendimento**, o tema e a conta (nome, email e Sair). O menu recolhe-se até ficar só com ícones; a escolha fica no aparelho (`localStorage`, `siga-menu`) e `js/core/tema.js` aplica-a antes de a página ser desenhada. Abaixo de 1024 px, o menu passa a gaveta e há uma barra de atalhos em baixo. Aspecto minimalista: títulos de 24 px, controlos de 36 a 40 px no computador e de 44 px no telemóvel. O assistente `/marcar` usa o mesmo layout. Depois de entrar, a pessoa vai para `/conta`, salvo se vinha de outra página.

### Painel (`/conta`)

- **A próxima marcação** (`components/viagem.php`): quanto falta, no fuso do posto, e o candongueiro na estrada, na proporção do tempo já passado desde que marcou. No próprio dia mostra as horas e os minutos que faltam. O código QR abre em grande.
- **Já no posto:** em vez da contagem, a senha e o lugar na fila, actualizados sozinhos (`js/fila/acompanhar.js`).
- **Sem marcações:** convite para marcar e atalhos para os serviços.
- **O que levar:** lista para assinalar, guardada só no aparelho (`localStorage`).
- As marcações seguintes, os últimos atendimentos e avisos: suspensão, reserva por confirmar, atendimento por avaliar e telemóvel por verificar.
- O service worker guarda também `/conta`, para mostrar o QR sem rede; é apagado ao sair.

### As minhas marcações (`/conta/marcacoes`)

- `Tabs`: **Próximas** · **Anteriores**.
- Cada marcação num `Card`: serviço, posto, data/hora, `Badge` de estado (Confirmada = verde, Cancelada = cinza, Faltou = vermelho, Concluída = azul).
- Acções: Ver detalhe/QR · Comprovativo PDF · **Reagendar** · **Cancelar** (com `AlertDialog`: "Tem a certeza? A vaga ficará disponível para outra pessoa."). Os botões ficam desactivados fora do prazo (RN-03), com a explicação.
- Aviso no topo se a conta estiver suspensa por faltas (RN-06), com a data de fim.
- Estado vazio: ilustração + "Ainda não tem marcações. [Marcar atendimento]".

## 7.6 Comprovativo (PDF)

Logótipo da entidade, código da marcação, QR code (conteúdo: código + assinatura HMAC, nunca dados pessoais), nome e documento (parcialmente ocultos: `00******LA042`), serviço, posto e morada, data/hora, documentos a levar, instrução "Chegue 10 minutos antes. Tolerância de 15 minutos."

## 7.7 PWA e mobile

- Manifesto com nome, ícones 192/512, `display: standalone`, cor do tema.
- Service worker: cache dos ficheiros estáticos e página offline "Sem ligação". As marcações confirmadas ficam guardadas em cache para mostrar o QR sem rede.
- Alvos de toque ≥ 44 px. Teclado numérico nos campos de telemóvel/código (`inputmode="numeric"`).

**Entregue no S7:** o service worker guarda a página `/sem-ligacao`, os ficheiros estáticos e as próximas marcações com o QR. Ao sair da conta, as marcações guardadas são apagadas do aparelho. Em **Segurança** pode-se descarregar os dados e eliminar a conta.

**Falta:** `/legal`, `/privacidade`, `/acessibilidade` e `/sugestoes`, à espera dos textos do cliente.

## Aspecto e movimento do site

- As cores são as do logótipo: azul-noite, azul e ciano; o ciano (`--destaque`) fica para a senha chamada e o progresso. O logótipo original está em `resources/img`; `logo.webp` e `logo-claro.webp` (letras brancas) saem dele. Os frisos partem dos *sona*, os desenhos cokwe na areia. Letra Archivo, guardada no projecto.
- As fotografias estão em `public/assets/img/fotos` em WebP, com os autores em `CREDITOS.txt`. São de banco de imagens: podem ser trocadas por fotografias dos postos com os mesmos nomes de ficheiro.
- O movimento está em `public/assets/js/site`. Os quatro passos são uma só linha de tempo (`passos.js`) que o scroll faz avançar e recuar. A demonstração (`demonstracao.js`) não fala com o servidor.
- O mapa dos postos (`mapa.js`) desenha os pontos num canvas e percorre os postos sozinho; tem botão para parar. O cabeçalho é transparente sobre as fotografias e passa a barra cheia ao descer, sempre alinhado com o contentor das secções. O rodapé tem o recorte de uma senha de papel e procura de postos.
- «Antes de marcar» (`historia.js`) conta cinco perguntas da ajuda por ordem, numa viagem de candongueiro. Os textos e os prazos são os mesmos da página de ajuda e vêm dos parâmetros.
- Serviços, Postos e Ajuda continuam a mesma viagem. A abertura é `components/faixa.php` (manhã, tarde ou noite) e o fim é `components/seguir.php`, que leva à página seguinte; `cenario.js` move o candongueiro com o scroll. Em Serviços, uma pasta enche-se com os documentos do serviço escolhido (`servicos.js`). Em Postos, o mapa segue a paragem que está no ecrã (`mapa.js`, `data-percorre`). Na Ajuda, cada pergunta aberta toca a sua cena (`ajuda.js`). Os desenhos estão em `components/cena.php` e o seu movimento em `cenas.js`, partilhados com a página inicial.
- Entrar, criar conta, confirmar o email e recuperar a senha usam `layouts/entrada.php`, sem cabeçalho nem rodapé: só o logótipo, que leva ao início, e o tema. O registo tem quatro etapas (nome, documento, contactos, senha), confirmadas uma a uma pelo servidor (`js/conta/registo.js`). Entrar e registar cabem no ecrã sem scroll; em ecrãs baixos encolhem os espaços e o que é dispensável. Todos os campos de senha têm o olho de a mostrar (`components/campo.php`).
- Quem pede menos movimento no sistema vê os estados finais. Sem JavaScript, os textos e as ligações continuam lá.
