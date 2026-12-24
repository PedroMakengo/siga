# 13 — Testes e critérios de aceitação

## 13.1 Estratégia

| Nível | Ferramenta | Foco |
|-------|-----------|------|
| Unitários | PHPUnit | Services de domínio: `MarcacaoService`, `DisponibilidadeService`, `FilaService`, cálculo de semana ISO, regras RN-xx |
| Integração | PHPUnit + BD de testes (MySQL, transacção revertida por teste) | Repositórios, índices únicos, transacções, endpoints da API |
| Concorrência | Script PHP/k6 com pedidos paralelos | RNF-02: a mesma vaga e a mesma regra semanal sob carga |
| E2E | Playwright (ou testes manuais guiados no MVP) | Registo → marcação → check-in → atendimento |
| Acessibilidade | axe DevTools / Lighthouse | WCAG 2.1 AA nas páginas do utente |
| Segurança | OWASP ZAP (baseline), `composer audit` | Antes de cada entrega |
| Carga | k6 | 500 utilizadores simultâneos no calendário/horas, p95 < 300 ms |

## 13.2 Casos de teste críticos — RN-01 (1 marcação por serviço por semana)

| ID | Cenário | Resultado esperado |
|----|---------|--------------------|
| T-01 | Utente sem marcações marca BI na semana 51 | ✅ 201, `ordem_semanal = 1` |
| T-02 | Com BI confirmado na sem. 51, tenta BI noutro dia da sem. 51 | ❌ 409 `LIMITE_SEMANAL_ATINGIDO` com os dados da marcação existente |
| T-03 | Igual a T-02 mas noutro posto | ❌ 409 |
| T-04 | Cancela a 1.ª e marca de novo na sem. 51 | ✅ 201 |
| T-05 | BI na sem. 51 e Passaporte na sem. 51 | ✅ ambos |
| T-06 | BI no domingo 20/12 (sem. 51) e BI na segunda 21/12 (sem. 52) | ✅ ambos (semanas diferentes) |
| T-07 | Semana que atravessa o ano: 31/12/2026 e 02/01/2027 | Mesma semana ISO (2026-W53) → ❌ a 2.ª |
| T-08 | 2 pedidos simultâneos de confirmação para dias diferentes da mesma semana | Exactamente 1 sucesso, 1 × 409 |
| T-09 | Marcação CONCLUIDA na sem. 51, tenta nova na sem. 51 | ❌ 409 |
| T-10 | Marcação EXPIRADA (reserva não confirmada) na sem. 51 | ✅ pode marcar |
| T-11 | Reagendar de terça para sexta da mesma semana | ✅ (não conta duas vezes) |
| T-12 | Reagendar da sem. 51 para a sem. 52 onde já tem outra marcação do serviço | ❌ 409 |
| T-13 | Serviço com `limite_semanal = 2` | 2 ✅, 3.ª ❌ |
| T-14 | Serviço com `limite_semanal = 0` | Sem limite |
| T-15 | Marcação feita pelo funcionário (RF-62) que viola a regra | ❌ 409 (a regra vale também no backoffice) |
| T-16 | Posto cancela a marcação (RN-22) | Semana liberta, não conta como falta |

## 13.3 Outros casos críticos

- **Vagas**: 50 pedidos paralelos para uma vaga com capacidade 2 → exactamente 2 marcações. `ocupadas` nunca passa de `capacidade`.
- **Reserva temporária**: expira aos 10 min e a vaga volta a aparecer. Confirmar depois de expirar → 409 `RESERVA_EXPIRADA`.
- **Janela**: marcar para daqui a 23 h → 409 `FORA_DA_JANELA`. D+31 → não aparece.
- **Faltas**: 3 faltas em 90 dias → conta suspensa, 403 `CONTA_SUSPENSA` ao marcar. O gestor levanta → volta a marcar.
- **Senhas**: 2 recepções a emitir ao mesmo tempo → sequências sem repetidos.
- **Chamar próxima**: 2 atendentes em simultâneo → senhas diferentes.
- **Segurança**: utente A pede `/marcacoes/{id}` do utente B → 404. POST sem CSRF → 419. Gestor do posto X vê dados do posto Y → 403/vazio.

## 13.4 Critérios de aceitação por módulo (resumo)

| Módulo | CA |
|--------|----|
| Registo/login | CA-01 conta criada e verificada por email em < 2 min; CA-02 duplicados de documento/email/telemóvel recusados com mensagem clara |
| Marcação | CA-03 marcação completa em ≤ 4 ecrãs e < 90 s num telemóvel; CA-04 RN-01 cumprida em todos os casos de 13.2; CA-05 email + SMS de confirmação em < 2 min |
| Gestão de marcações | CA-06 cancelar/reagendar em ≤ 3 cliques, respeitando prazos |
| Fila | CA-07 check-in por QR em < 3 s; CA-08 painel TV mostra a chamada em ≤ 5 s |
| Admin | CA-09 um posto novo configurado (horário, serviços, balcões, vagas) em < 15 min; CA-10 bloqueio com marcações notifica todos os afectados |
| Métricas | CA-11 os KPIs do dashboard batem com uma contagem manual de um dia de teste; CA-12 exportação XLSX abre sem erros |
| Não funcionais | CA-13 Lighthouse ≥ 90 (desempenho/acessibilidade) no portal; CA-14 ZAP sem alertas altos |

## 13.5 Resultados (22/12/2026)

| Verificação | Resultado |
|-------------|-----------|
| PHPUnit | 280 testes, todos a passar |
| Acessibilidade (axe, WCAG 2.1 A/AA, 360 px, claro e escuro) | 0 violações nas páginas do portal e do backoffice verificadas |
| CA-11 | Os indicadores batem com a contagem manual do dia de teste |
| CA-12 | Os ficheiros são abertos e lidos pelos testes. Falta abrir um no Excel |
| CA-13 Lighthouse | Desempenho 97 a 100 e acessibilidade 100 em `/`, `/postos`, `/entrar` e `/ajuda` |
| Carga, 500 utilizadores | **Meta por confirmar.** Sem erros, mas p95 entre 600 ms e 1,6 s numa máquina de desenvolvimento com o processador esgotado, que corria também a base de dados e o gerador de carga. Um pedido isolado demora cerca de 30 ms. Repetir em staging com `tests/carga` |
| `npm audit` | 0 vulnerabilidades |
| `composer audit` | Por correr: sem acesso ao Packagist. Corre no CI |
| CA-14 OWASP ZAP | **Por correr** em staging |
