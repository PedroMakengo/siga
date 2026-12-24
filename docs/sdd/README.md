# SDD — Plataforma de Gestão de Filas e Agendamento Inteligente

> **Nome de trabalho:** SIGA — Sistema Inteligente de Gestão de Atendimento
> **Versão do documento:** 0.1 (rascunho para validação)
> **Data:** 15/12/2026
> **Stack:** PHP 8.2+ (MVC + Composer) · MySQL 8 · AJAX (Fetch API/JSON) · HTML5 · Tailwind CSS · componentes no estilo shadcn

Software web e mobile (PWA) que permite ao cidadão **marcar hora** para tratar documentos num posto de atendimento, reduz as enchentes nos postos e dá aos gestores públicos **métricas de desempenho** do atendimento.

Modelo de referência: [Agendamentos Online do MNE](https://agendamentos.mne.gov.pt/pt/schedule). O fluxo interno do MNE fica atrás de login. Este SDD segue o que se vê publicamente (conta obrigatória, autenticação por email+senha ou autenticação forte, marcação por posto e serviço) e completa o resto com as práticas habituais dos sistemas de marcação consular.

## Índice

| # | Documento | Conteúdo |
|---|-----------|----------|
| 01 | [Visão e âmbito](01-visao-e-ambito.md) | Problema, objectivos, actores, âmbito do MVP e o que fica fora |
| 02 | [Requisitos](02-requisitos.md) | Requisitos funcionais (RF) e não funcionais (RNF), histórias de utilizador |
| 03 | [Regras de negócio](03-regras-de-negocio.md) | **Limite de 1 marcação por serviço por semana**, cancelamento, faltas, antecedência |
| 04 | [Arquitectura](04-arquitectura.md) | Camadas, estrutura de pastas, padrões, AJAX, shadcn com Tailwind |
| 05 | [Modelo de dados](05-modelo-de-dados.md) | Diagrama ER, tabelas, DDL MySQL, índices e restrições |
| 06 | [API AJAX](06-api-ajax.md) | Endpoints JSON, formato de resposta, erros, CSRF |
| 07 | [Portal do utente](07-portal-utente.md) | Registo, login, assistente de marcação, área "As minhas marcações" |
| 08 | [Backoffice (admin)](08-backoffice-admin.md) | Postos, serviços, horários, balcões, funcionários, perfis |
| 09 | [Fila e atendimento](09-fila-e-atendimento.md) | Check-in, senhas, chamada ao balcão, painel de TV, presencial sem marcação |
| 10 | [Métricas e relatórios](10-metricas-e-relatorios.md) | Indicadores, dashboards, exportações |
| 11 | [Segurança e privacidade](11-seguranca-e-privacidade.md) | Autenticação, autorização, OWASP, protecção de dados (Lei 22/11) |
| 12 | [Notificações](12-notificacoes.md) | Email, SMS, lembretes, modelos de mensagem |
| 13 | [Testes e aceitação](13-testes-e-aceitacao.md) | Estratégia de testes e critérios de aceitação por módulo |
| 14 | [Plano de entregas](14-plano-de-entregas.md) | Fases, sprints, definição de pronto |
| — | [Decisões em aberto](15-decisoes-em-aberto.md) | Pontos a validar com o cliente antes de codificar |
| 16 | [Tipos de estabelecimento e clínicas](16-clinicas.md) | Um só SIGA para todos, médicos e dados de saúde (feito) |

## Convenções

- **RF-xx**: requisito funcional · **RNF-xx**: requisito não funcional · **RN-xx**: regra de negócio · **CA-xx**: critério de aceitação.
- Português de Angola/Portugal (norma pré-AO onde já é usada pela equipa: "projecto", "actualizar").
- Datas em `DD/MM/AAAA` na interface, `YYYY-MM-DD` na base de dados e na API. Fuso horário: `Africa/Luanda` (configurável).
- Cada requisito aponta para as regras de negócio e os testes que o cobrem.
