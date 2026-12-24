# 01 — Visão e âmbito

## 1.1 Problema

- Os postos de atendimento (registo civil, identificação, passaportes, serviços consulares, finanças, etc.) recebem enchentes de manhã cedo. As pessoas fazem fila de madrugada sem garantia de serem atendidas.
- A procura não é conhecida com antecedência, por isso o posto não consegue ajustar balcões nem pessoal.
- Os gestores não têm números fiáveis: quantas pessoas foram atendidas, quanto tempo esperaram, quantas faltaram, que balcão rende mais.
- Há quem marque várias vezes o mesmo serviço (açambarcamento de vagas, revenda de vagas por intermediários).

## 1.2 Objectivos

| # | Objectivo | Indicador de sucesso |
|---|-----------|----------------------|
| O1 | Distribuir a procura ao longo do dia/semana | ≥ 70 % dos atendimentos com marcação após 6 meses |
| O2 | Reduzir o tempo de espera no posto | Tempo médio de espera (check-in → chamada) ≤ 20 min |
| O3 | Acabar com a marcação abusiva | 0 utentes com > 1 marcação activa por serviço/semana (regra RN-01) |
| O4 | Dar métricas aos gestores | Dashboard em tempo real por posto, serviço, balcão e funcionário |
| O5 | Reduzir faltas | Taxa de não comparência ≤ 15 % com lembretes automáticos |

## 1.3 Actores

| Actor | Descrição | Canal |
|-------|-----------|-------|
| **Visitante** | Pessoa sem sessão. Consulta serviços, postos, documentos necessários e disponibilidade geral | Web/PWA |
| **Utente** | Cidadão registado e com conta verificada. Marca, consulta, reagenda e cancela | Web/PWA |
| **Atendente** | Funcionário de balcão. Chama senhas, regista início/fim do atendimento e o resultado | Backoffice (balcão) |
| **Recepcionista** | Faz o check-in dos utentes à chegada e emite senhas para presenciais sem marcação | Backoffice (recepção) / quiosque |
| **Gestor de estabelecimento** | Gere horários, balcões, pessoal e bloqueios do seu posto. Vê as métricas do posto | Backoffice |
| **Gestor central** | Vê as métricas de todos os postos (ou de uma província/região) | Backoffice |
| **Administrador** | Configura o sistema: postos, serviços, perfis, parâmetros, modelos de notificação | Backoffice |
| **Sistema** | Tarefas agendadas (cron): lembretes, marcação de faltas, libertação de vagas, agregação de métricas | CLI |

## 1.4 Âmbito do MVP (Fase 1)

**Portal do utente**
- Registo com email + telemóvel, verificação de email, login, recuperação de senha.
- Perfil do utente (nome, documento de identificação, NIF opcional, data de nascimento, contactos).
- Catálogo público de serviços e postos, com documentos necessários e duração.
- Assistente de marcação: **Posto → Serviço → Data → Hora → Confirmação**.
- "As minhas marcações": ver, imprimir/descarregar comprovativo com QR code, reagendar, cancelar.
- Regra RN-01: **1 marcação activa por serviço por semana por conta**.

**Backoffice**
- Gestão de postos, serviços, horários de funcionamento, feriados/bloqueios, balcões, funcionários e perfis.
- Agenda do dia por posto, check-in, fila, chamada ao balcão e painel de chamada (TV).
- Senhas para presenciais sem marcação (walk-in), com quota configurável.
- Dashboard de métricas e exportação para Excel/CSV/PDF.
- Registo de auditoria.

**Notificações**: email (obrigatório) e SMS (via gateway configurável), lembrete 24 h antes.

## 1.5 Fora do MVP (fases seguintes)

- Aplicação móvel nativa (Android/iOS). No MVP o "mobile" é uma **PWA** responsiva e instalável. A API JSON fica pronta para uma app nativa mais tarde.
- Autenticação forte com o sistema nacional de identidade (equivalente ao Autenticação.gov).
- Pagamento de emolumentos online (Multicaixa Express / referência de pagamento).
- Previsão de procura com IA e sugestão automática de número de balcões.
- Marcação por terceiros (procurador/representante) e marcações de grupo/família.
- Integração com WhatsApp e chatbot.
- Multi-idioma (pt / en / fr). O MVP fica preparado (ficheiros de tradução), mas só sai em português.

## 1.6 Pressupostos e restrições

- Alojamento em servidor Linux com Apache/Nginx, PHP 8.2+ e MySQL 8 (desenvolvimento em XAMPP).
- Sem framework PHP pesada: MVC próprio + Composer, como nos projectos anteriores da equipa.
- Sem build de React: a interface usa HTML renderizado no servidor + Tailwind + componentes shadcn em HTML puro (ver [04 — Arquitectura](04-arquitectura.md#45-interface-tailwind--shadcn)).
- Multi-entidade: o mesmo sistema deve servir qualquer tipo de negócio (repartição pública, embaixada, banco, clínica). "Posto" é o termo genérico para o local de atendimento.
