# 02 — Requisitos

Prioridade (MoSCoW): **M** = obrigatório no MVP · **S** = devia ter · **C** = pode ter · **W** = fica para depois.

## 2.1 Requisitos funcionais — Portal do utente

| ID | Requisito | Prio | Regras |
|----|-----------|------|--------|
| RF-01 | O visitante cria conta com nome completo, tipo e n.º de documento, data de nascimento, email, telemóvel, senha e aceitação dos termos/política de privacidade | M | RN-10, RN-11 |
| RF-02 | O sistema envia um link de verificação de email (válido 24 h). A conta só marca depois de verificada | M | RN-11 |
| RF-03 | Verificação do telemóvel por código SMS de 6 dígitos | S | RN-11 |
| RF-04 | Login com email + senha, "lembrar-me", bloqueio temporário após 5 tentativas falhadas | M | RNF-10 |
| RF-05 | Recuperação de senha por email (token de uso único, válido 60 min) | M | |
| RF-06 | O utente edita o perfil. A alteração do n.º de documento exige confirmação por senha e fica na auditoria | M | RN-12 |
| RF-07 | O visitante consulta o catálogo: postos (morada, mapa, horário, contactos) e serviços (descrição, documentos necessários, duração, custo indicativo) | M | |
| RF-08 | Assistente de marcação em passos: posto → serviço → data → hora → revisão → confirmação | M | RN-01…RN-08 |
| RF-09 | O calendário mostra só os dias com vagas. Os dias sem vagas, feriados e fins-de-semana (se fechados) aparecem desactivados | M | RN-05 |
| RF-10 | Ao escolher uma hora, a vaga fica **reservada temporariamente** durante 10 min enquanto o utente confirma | M | RN-07 |
| RF-11 | Antes de confirmar, o sistema valida a regra de 1 marcação por serviço por semana e mostra a marcação em conflito, com opção de a cancelar | M | RN-01, RN-02 |
| RF-12 | Após confirmar: código da marcação (ex.: `LDA-2612-7F3K`), QR code, comprovativo em PDF e email de confirmação | M | |
| RF-13 | "As minhas marcações": lista de próximas e anteriores, com filtros por estado | M | |
| RF-14 | Cancelar uma marcação (com motivo opcional), até ao limite de antecedência | M | RN-03 |
| RF-15 | Reagendar = escolher nova data/hora para a mesma marcação, sem passar pelo limite semanal duas vezes | M | RN-04 |
| RF-16 | O utente indica no passo de revisão que leu a lista de documentos necessários | S | |
| RF-17 | Lista de espera: se não houver vagas na semana, o utente pode pedir aviso quando abrir uma vaga | C | |
| RF-18 | Check-in remoto por geolocalização ("Estou a chegar") | W | |
| RF-19 | Avaliação do atendimento (1–5 estrelas + comentário) enviada após o atendimento | S | |
| RF-20 | Instalação como PWA (manifest + service worker) e funcionamento em ecrãs de 360 px | M | RNF-05 |

## 2.2 Requisitos funcionais — Fila e atendimento

| ID | Requisito | Prio |
|----|-----------|------|
| RF-30 | Check-in na recepção pela leitura do QR code ou pelo código da marcação | M |
| RF-31 | Ao fazer check-in o sistema gera a senha (ex.: `A015` — letra do serviço + sequência diária) | M |
| RF-32 | Emissão de senha para presencial sem marcação (walk-in), dentro da quota diária do serviço | M |
| RF-33 | O atendente vê a fila do(s) serviço(s) do seu balcão e chama a próxima senha | M |
| RF-34 | Ordem de chamada: marcados com hora vencida primeiro, depois prioritários, depois walk-in (ver RN-20) | M |
| RF-35 | Acções no balcão: chamar, rechamar, iniciar, terminar (resultado: concluído / documentação incompleta / reencaminhado), ausente | M |
| RF-36 | Transferir uma senha para outro serviço/balcão | S |
| RF-37 | Painel de chamada para TV (página em ecrã inteiro, actualizada por AJAX, com som) | M |
| RF-38 | Pausa do atendente (com motivo), contada nas métricas | S |
| RF-39 | Aparelho de senhas à entrada: check-in com o QR e senha sem marcação, sem ajuda da recepção | S |

## 2.3 Requisitos funcionais — Backoffice

| ID | Requisito | Prio |
|----|-----------|------|
| RF-50 | CRUD de entidades/organismos (ex.: Ministério X) e postos (nome, código, província, município, morada, coordenadas, contactos, fuso) | M |
| RF-51 | CRUD de serviços: nome, código/letra da senha, categoria, duração (min), documentos necessários, custo indicativo, idade mínima, regra de limite semanal (ver RN-01), activo/inactivo | M |
| RF-52 | Associar serviços a postos, com capacidade própria por posto | M |
| RF-53 | Horário de funcionamento por posto e dia da semana (vários intervalos, ex.: 08:00–12:30 e 13:30–15:30) | M |
| RF-54 | Balcões por posto e serviços que cada balcão atende | M |
| RF-55 | Bloqueios: feriados nacionais/locais, fecho do posto, pausas, indisponibilidade de um balcão | M |
| RF-56 | Gerar a disponibilidade (vagas) para um período, a partir do horário, dos balcões e da duração do serviço | M |
| RF-57 | Ao bloquear um dia com marcações, o sistema lista as afectadas e notifica os utentes com link para reagendar | M |
| RF-58 | Quota de walk-in por serviço/posto (% ou n.º de senhas por dia) | M |
| RF-59 | Gestão de funcionários: dados, perfil, postos e balcões a que tem acesso | M |
| RF-60 | Perfis e permissões (RBAC) configuráveis | M |
| RF-61 | Agenda do posto (vista dia/semana) com filtros e pesquisa por código, nome ou n.º de documento | M |
| RF-62 | Marcação feita pelo funcionário em nome de um utente (atendimento telefónico/presencial) | S |
| RF-63 | Gestão de utentes: pesquisar, ver histórico, bloquear/desbloquear conta, ver faltas | M |
| RF-64 | Dashboard de métricas e relatórios (ver [10](10-metricas-e-relatorios.md)) | M |
| RF-65 | Modelos de email/SMS editáveis com variáveis | S |
| RF-66 | Parâmetros globais (antecedência mínima/máxima, tempo de reserva temporária, limite de faltas, etc.) | M |
| RF-67 | Registo de auditoria consultável e exportável | M |

## 2.4 Requisitos não funcionais

| ID | Requisito |
|----|-----------|
| RNF-01 | **Desempenho**: páginas em < 2 s em 4G; endpoints AJAX de disponibilidade em < 300 ms (p95) |
| RNF-02 | **Concorrência**: 0 marcações duplicadas na mesma vaga com 500 pedidos simultâneos (teste de carga) |
| RNF-03 | **Disponibilidade**: 99,5 % mensal no portal do utente |
| RNF-04 | **Escalabilidade**: 50 postos, 200 balcões, 20 000 marcações/dia sem mudar a arquitectura |
| RNF-05 | **Responsivo / mobile-first**: 360 px a 1920 px. PWA instalável |
| RNF-06 | **Acessibilidade**: WCAG 2.1 AA (contraste, teclado, labels, foco visível) |
| RNF-07 | **Compatibilidade**: últimas 2 versões de Chrome, Edge, Firefox, Safari; Android 9+ |
| RNF-08 | **Internacionalização**: textos em ficheiros de tradução (`lang/pt.php`) desde o início |
| RNF-09 | **Auditoria**: todas as acções de escrita no backoffice e as mudanças de estado das marcações ficam registadas (quem, quando, IP, antes/depois) |
| RNF-10 | **Segurança**: OWASP Top 10, senhas com Argon2id/bcrypt, CSRF em todos os POST, rate limiting (ver [11](11-seguranca-e-privacidade.md)) |
| RNF-11 | **Privacidade**: conformidade com a Lei n.º 22/11 (Protecção de Dados Pessoais, Angola) |
| RNF-12 | **Cópias de segurança**: diárias, retenção de 30 dias, teste de reposição mensal |
| RNF-13 | **Manutenibilidade**: PSR-12, PSR-4, cobertura de testes ≥ 70 % nos serviços de domínio |
| RNF-14 | **Observabilidade**: logs estruturados (Monolog), página de saúde `/health` |

## 2.5 Histórias de utilizador principais

1. **Como utente**, quero marcar hora para renovar o passaporte no posto mais perto, para não ter de fazer fila de madrugada.
2. **Como utente**, quero receber um lembrete na véspera, para não me esquecer.
3. **Como utente**, quero cancelar a marcação de quinta e marcar para sexta, mesmo sendo o mesmo serviço na mesma semana.
4. **Como recepcionista**, quero ler o QR code do utente e dar-lhe a senha num segundo.
5. **Como atendente**, quero chamar a próxima pessoa com um clique e ver o que ela vem tratar.
6. **Como gestor de posto**, quero fechar o posto num dia de greve e que todos os marcados sejam avisados.
7. **Como gestor central**, quero comparar o tempo médio de espera entre postos para decidir onde reforçar pessoal.
