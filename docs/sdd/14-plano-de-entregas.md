# 14 — Plano de entregas

Sprints de 2 semanas. Equipa de referência: 2 programadores full-stack PHP, 1 designer/front-end a tempo parcial, 1 analista/QA. As datas começam depois de fechadas as [decisões em aberto](15-decisoes-em-aberto.md).

## Fase 1 — MVP (≈ 14 semanas)

| Sprint | Entrega | Inclui |
|--------|---------|--------|
| S0 (1 sem.) | Fundações | Repositório, estrutura MVC, Composer, `.env`, router, BD + migrações, Tailwind + tema shadcn, componentes base, layouts utente/admin, CI com PHPUnit |
| S1 | Contas | Registo, verificação de email, login/logout, recuperação de senha, perfil; login do staff + RBAC + perfis seed; auditoria base |
| S2 | Catálogo e configuração | CRUD de entidades, postos, serviços, categorias, horários, balcões, feriados; catálogo público; parâmetros |
| S3 | Disponibilidade | Geração de vagas, bloqueios simples, endpoints de dias/horas, calendário no front-end |
| S4 | Marcação ⭐ | Assistente completo, reserva temporária, confirmação com **RN-01** (serviço + índice único), comprovativo PDF/QR, "As minhas marcações", cancelar, reagendar; testes T-01…T-16 |
| S5 | Notificações e cron | Fila de envios, email, adaptador SMS, lembretes, expirar reservas, marcar faltas, suspensões, bloqueios com impacto (RN-22) |
| S6 | Fila no posto | Recepção (check-in QR, walk-in, talão), balcão do atendente, painel TV, sequências de senha, RN-20/RN-21 |
| S7 | Métricas e fecho | Agregação, dashboards, relatórios/exportações, gestão de utentes, PWA, testes de carga/segurança/acessibilidade, correcções, manual do utilizador e do administrador |

**Marcos**
- M1 (fim de S2): demonstração do backoffice de configuração.
- M2 (fim de S4): **demonstração do fluxo completo de marcação** ao cliente. Validação da RN-01.
- M3 (fim de S6): piloto num posto (com fila real).
- M4 (fim de S7): entrada em produção do MVP.

## Fase 2 — Evolução (após piloto)

- App nativa (Android/iOS) ou app híbrida a usar a mesma API + autenticação por token.
- Autenticação forte com o sistema nacional de identidade.
- Pagamento de emolumentos (Multicaixa Express / referência).
- Web Push e WhatsApp.
- Lista de espera com aviso automático (RF-17) e check-in remoto (RF-18).
- Marcação por representante e marcações de família.
- Previsão da procura e sugestão de balcões (IA), detecção de padrões de açambarcamento.
- Multi-idioma (en, fr).
- Multi-inquilino SaaS (várias entidades independentes, domínio próprio, marca própria).

## Definição de pronto (DoD)

- Código em PSR-12, revisto por outro programador.
- Testes unitários/integração das regras novas a passar no CI.
- Sem erros na consola do browser. Funciona em 360 px e em desktop.
- Textos em `lang/pt.php`. Acções de escrita registadas na auditoria.
- Endpoints documentados em [06](06-api-ajax.md) (actualizar se mudarem).
- Demonstrado ao analista com os critérios de aceitação do módulo.

## Estado em 22/12/2026

S0 a S7 entregues, e também os módulos obrigatórios que nenhum sprint incluía: funcionários (RF-59), perfis (RF-60), agenda (RF-61) e auditoria (RF-67). Feitos também a marcação pelo funcionário (RF-62) e os modelos de mensagem editáveis (RF-65). Antes do M4 (produção) falta:

1. Textos legais, fornecedor de SMS e alojamento ([D8](15-decisoes-em-aberto.md)).
2. Em staging: teste de carga, OWASP ZAP e `composer audit`.
