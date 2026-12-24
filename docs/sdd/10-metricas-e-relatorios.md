# 10 — Métricas e relatórios

Objectivo: dar ao gestor público números fiáveis para decidir onde pôr balcões e pessoas, e para prestar contas.

## 10.1 Indicadores (KPIs)

| # | Indicador | Fórmula | Meta sugerida |
|---|-----------|---------|---------------|
| K1 | Atendimentos | n.º de senhas `CONCLUIDA` + `INCOMPLETA` | — |
| K2 | % com marcação | atendidos com marcação / K1 | ≥ 70 % |
| K3 | Taxa de ocupação | marcações (excepto canceladas) / vagas oferecidas | 80–95 % |
| K4 | Taxa de não comparência | `FALTOU` / marcações confirmadas com data passada | ≤ 15 % |
| K5 | Taxa de cancelamento | `CANCELADA` / marcações criadas | — |
| K6 | Tempo médio de espera | média de (chamada − max(check-in, hora marcada)) | ≤ 20 min |
| K7 | Espera P90 | percentil 90 do mesmo tempo | ≤ 40 min |
| K8 | Tempo médio de atendimento | média de (fim − início) por serviço | vs. duração configurada |
| K9 | Pontualidade | % de marcados chamados até 10 min depois da hora | ≥ 85 % |
| K10 | Resolução à primeira | `CONCLUIDA` / (CONCLUIDA + INCOMPLETA) | ≥ 90 % |
| K11 | Produtividade do balcão | atendimentos / hora de balcão aberto (sem pausas) | — |
| K12 | Satisfação | média das avaliações (1–5) e % de respostas | ≥ 4,0 |
| K13 | Antecedência média | média de (data marcada − data da marcação) | — |
| K14 | Procura não satisfeita | tentativas sem vagas (dias esgotados consultados) + walk-in recusados por quota | tendência ↓ |
| K15 | Primeira vaga disponível | dias até à 1.ª vaga livre, por posto/serviço | ≤ 5 dias |

## 10.2 Dashboards

**Gestor de estabelecimento — "Hoje"** (actualiza a cada 30 s)
- Avisos, por esta ordem: gente à espera sem nenhum balcão aberto, serviço com fila que nenhum balcão aberto atende, esperas acima da meta de K6. Sem avisos, uma linha diz que está tudo dentro da meta.
- Cartões: marcados hoje · já atendidos · em espera agora · espera actual · faltas até agora · balcões abertos/total.
- Gráfico de barras por hora: marcados vs. atendidos vs. walk-in.
- Lista de balcões: atendente, estado (a atender / pausa / livre / fechado), atendidos hoje, tempo médio.
- Fila por serviço: pessoas à espera, espera mais longa e balcões abertos que o atendem.
- Com vários postos, em vez dos balcões e da fila: a lista dos postos, primeiro os que têm mais gente à espera.

**Gestor de estabelecimento / central — "Período"** (filtros: período, província, posto, serviço)
- Em destaque: atendimentos, espera média, faltas e satisfação. Os outros KPIs em grupos, com a explicação de cada um. Todos com a meta e o valor do período anterior (▲▼).
- Colunas: atendimentos por dia, com e sem marcação.
- Linha: espera média e P90 por dia, com a meta tracejada.
- Barras empilhadas: estados das marcações por semana.
- Mapa de calor dia da semana × hora (procura), para ajustar horários.
- Rankings: postos (espera, ocupação, satisfação), serviços (procura, faltas), funcionários (produtividade, tempo médio). O ranking de funcionários só aparece ao gestor do posto e ao administrador.

**Gestor central — "Rede"**
- Mapa com os postos coloridos pela espera média. Tabela comparativa de postos. Postos com a 1.ª vaga a mais de 10 dias (alerta de falta de capacidade).

## 10.3 Cálculo

- **Tempo real** (hoje): consultas directas a `senhas` e `marcacoes` com índices por `(posto_id, data)`.
- **Histórico**: tabela `metricas_diarias`, preenchida pelo cron `metricas:agregar` (a cada 15 min o dia corrente, às 23:59 o fecho do dia; recalculável com `--de --ate`).
- O percentil P90 é calculado em PHP sobre os tempos do dia e guardado no agregado.
- Gráficos em SVG feitos no servidor, paleta acessível, valores também numa tabela (acessibilidade).

## 10.4 Relatórios exportáveis

| Relatório | Formatos | Conteúdo |
|-----------|----------|----------|
| Agenda do dia | PDF, XLSX | Lista para o posto (impressão de contingência) |
| Atendimentos por período | XLSX, CSV | Uma linha por senha com todos os tempos |
| Desempenho por posto | PDF, XLSX | KPIs K1–K15 por posto, comparação com o período anterior |
| Desempenho por funcionário | XLSX | Atendidos, tempo médio, pausas |
| Faltas e cancelamentos | XLSX | Por serviço/posto, utentes reincidentes |
| Relatório mensal institucional | PDF | Resumo com gráficos para a direcção |

Exportações grandes (> 50 000 linhas) são geradas em segundo plano e ficam disponíveis para descarregar, com aviso quando terminarem.

No ecrã abre-se um relatório de cada vez, com atalhos de período (7 dias, 30 dias, este mês, mês passado). As datas, o posto e o serviço passam de um relatório para os outros. `/admin/relatorios#relatorio-mensal` abre já esse relatório.

## 10.5 Como ficou no S7

- **Gráficos** em SVG, feitos em PHP (`Grafico`), e não com Chart.js: os mesmos servem para o ecrã e para o PDF, sem JavaScript e com a CSP restrita.
- **XLSX** escrito por `EscritorXlsx`, linha a linha, para não carregar 50 000 linhas em memória.
- **K4** conta só `FALTOU`. Quem fez check-in e não respondeu à chamada aparece à parte, como ausente.
- **K7** é calculado ao minuto, a partir de `metricas_esperas`, para qualquer período ou conjunto de postos.
- **K11** não aparece quando se filtra por serviço: um balcão aberto serve vários.
- **K12**: pode-se avaliar até 7 dias depois. Por isso o cron volta a calcular os últimos 8 dias todas as noites.
- **K14** guarda só contagens.
- A **rede** é uma tabela comparativa. O mapa colorido não foi feito: obrigava a carregar mapas de terceiros no backoffice.
- Exportações com mais de 50 000 linhas ficam disponíveis durante 7 dias.
