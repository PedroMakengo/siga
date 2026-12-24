# 15 — Decisões em aberto

Pontos a validar com o cliente antes de começar o S1. Cada um tem uma **proposta por omissão**, que é a que está escrita no resto do SDD.

<a id="d1"></a>
### D1 — O que é "uma semana" na regra de 1 marcação por serviço?
- **(A) Proposta: semana civil ISO, segunda a domingo, pela data da marcação.** Simples de explicar ("uma por semana") e de garantir na BD.
  Efeito: é possível marcar no domingo e na segunda seguinte (2 dias seguidos, semanas diferentes).
- (B) Janela deslizante de 7 dias entre marcações do mesmo serviço (parâmetro `intervalo_min_dias = 7`). Impede marcações em dias seguidos, mas a garantia na BD fica mais complexa (só por transacção com bloqueio do utente).
- Também é possível usar as duas ao mesmo tempo (A como limite + B como intervalo mínimo).

### D2 — A regra é por serviço em todo o país, ou por serviço em cada posto?
- **Proposta: em todo o país** (a mesma pessoa não pode ter "Renovação de BI" em Luanda e em Benguela na mesma semana).

### D3 — As marcações concluídas e as faltas contam para o limite da semana?
- **Proposta: sim.** Só as canceladas e as expiradas libertam a semana. Assim, quem faltou não marca de novo na mesma semana. Alternativa: deixar marcar de novo depois de concluída (útil para "Entrega de documentos em falta").

### D4 — Verificação do telemóvel por SMS no registo é obrigatória?
- **Proposta: sim**, se houver gateway SMS contratado no arranque. Reforça a RN-10 contra contas falsas. Tem custo por SMS.

### D5 — Componentes shadcn sem React
- **Proposta: Basecoat UI** (componentes shadcn em HTML + Tailwind) para acelerar.
- Alternativa: partials PHP próprios com as classes do shadcn (sem dependência externa, mais trabalho inicial).

### D6 — Walk-in (sem marcação)
- **Proposta: permitido, com quota de 20 % por serviço/posto.** Alternativa: só com marcação (mais rígido, pode ser mal recebido no início).

### D7 — Nome, marca e domínio
- Nome de trabalho **SIGA**. Definir marca, cores do tema e domínio (ex.: `agendamento.gov.ao` ou do cliente).

### D8 — Fornecedores
- Gateway SMS, serviço de email transaccional e alojamento (servidor próprio do Estado vs. cloud).

### D9 — Mobile
- **Proposta: PWA no MVP**, app nativa na Fase 2 sobre a mesma API. Confirmar se o cliente exige presença na Play Store já no arranque.

### D10 — Antecedências e prazos
- Confirmar os valores por omissão: marcar com 24 h a 30 dias de antecedência; cancelar até 2 h antes; tolerância de 15 min; 3 faltas em 90 dias = 30 dias de suspensão.

### D11 — Outros negócios além dos serviços públicos
- **Decidido em 24/12/2026: começar pelas clínicas.** Desenho em [16](16-clinicas.md).
- **Decidido em 24/12/2026: um só SIGA**, com um endereço e uma conta para todos os tipos de estabelecimento. Acabou a instalação à parte para clínicas.
