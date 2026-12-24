# 09 — Fila e atendimento no posto

## 9.1 Fluxo no posto

```
Utente chega ──► Aparelho de senhas, à entrada
                   ├─ Tem marcação: lê o QR ou escreve os últimos 4 caracteres ─► Senha A015 (CONFIRMADA → EM_FILA)
                   ├─ Não tem marcação: escolhe o serviço (se houver quota) ────► Senha C032
                   └─ Chegou cedo ou tarde, não acha o código, precisa de ajuda ─► Recepção ─► Senha
                                            │
              Pediu prioridade ──► a recepção confirma ou recusa
                                            │
                                            ▼
                         Painel TV mostra "A015 → Balcão 3" (som)
                                            │
                        Atendente: Iniciar ─► (EM_ATENDIMENTO) ─► Terminar
                                                                  ├─ CONCLUIDA
                                                                  ├─ INCOMPLETA (falta documento)
                                                                  └─ TRANSFERIDA (outro serviço/balcão)
                        3 chamadas sem resposta ─► AUSENTE
```

### Senhas
- Formato: `letra_senha` do serviço + sequência diária de 3 dígitos (`A001`…`A999`). Prefixo `P` opcional para prioritários se o posto o quiser na configuração.
- Sequência gerada com `sequencias_senha` + `SELECT … FOR UPDATE` (sem repetidos com duas recepções em simultâneo).
- O talão impresso tem: senha, serviço, hora de emissão, n.º de pessoas à frente, tempo estimado e QR para acompanhar no telemóvel (`/fila/{token}`: "Faltam 4 pessoas").

### Check-in
- Permitido desde **60 min antes** até **15 min depois** da hora marcada (parâmetros).
- Antes da janela: aviso "Chegou cedo. Volte às 09:00" (o recepcionista pode forçar).
- Depois da tolerância: a marcação já está `FALTOU`. O recepcionista pode emitir walk-in com prioridade (RN-06).
- Marcação de outro posto ou outro dia: erro claro com os dados correctos.

## 9.2 Ecrã do atendente

```
Balcão 3  Posto de Luanda                     ● Disponível  [Pausa] [Fechar]
┌──────────────────────────────────────┐ ┌──────────────────────────────┐
│ ● Em atendimento   05:12 previsto: 15│ │ Em espera (12)     Hoje: 18  │
│ ▬▬▬▬▬▬▬▬▬▬────────────────────       │ │ A016  Rui Neto       há 4 min│
│ A015                                 │ │ A017  Ana Bela       há 2 min│
│ Maria J. Domingos                    │ │ B003  prioritário   há 11 min│
│ Renovação de BI, marcada para 09:15  │ │ C032  sem marcação  há 25 min│
│ Documentos: [x] BI anterior          │ │ …                            │
│ [            Concluir  F            ]│ └──────────────────────────────┘
│ [Falta documentação] [Transferir]    │
└──────────────────────────────────────┘
```

- **Abrir:** os balcões aparecem com quem os tem abertos. O último usado neste computador já vem escolhido.
- **Uma acção principal de cada vez:** chamar, iniciar ou concluir. As outras ficam por baixo, mais discretas.
- **Teclas:** espaço chama a próxima, `I` inicia, `R` chama outra vez, `F` conclui.
- **Tempo:** mostra a duração prevista do serviço e muda de cor quando a passa. Só serve de orientação.
- **Documentos:** a lista vem de `servicos.documentos_necessarios`. É uma ajuda para conferir e não fica gravada. Em **Falta documentação**, os que não foram conferidos vêm marcados e são guardados em `senhas.resultado_obs`.

- Actualização da fila por polling (5 s) com ETag.
- "Chamar próxima" é atómico: `UPDATE senhas SET estado='CHAMADA', balcao_id=? WHERE id=? AND estado='EM_ESPERA'`, para dois atendentes não chamarem a mesma senha.
- Algoritmo de RN-20 em `FilaService::proxima(balcao)`: considera só os serviços do balcão. Ordem: marcados com hora ≤ agora → prioritários → walk-in, com o rácio de equidade.
- Rechamar até 3 vezes. À 3.ª, o botão "Ausente" fica em destaque.

## 9.3 Painel TV (`/painel/{codigo_posto}?token=…`)

- Página em ecrã inteiro, fundo escuro, letras grandes (legíveis a 10 m).
- Topo: última chamada em destaque (`A015 → Balcão 3`), som "ding" + leitura por voz opcional (Web Speech API, pt-PT).
- O destaque só mostra uma senha enquanto está a ser chamada. Quando é atendida ou marcada como ausente, passa para as anteriores.
- Lista das últimas 6 chamadas, relógio com segundos, mensagens institucionais rotativas.
- Polling a cada 3 s. Reconecta sozinho se a rede falhar. Sem dados pessoais no ecrã (só senha e balcão).

### Como ficou no S6

- **Números:** todas as senhas usam a letra do serviço, sem os prefixos `P` e `W`. A sequência é por posto, dia e letra, porque dois serviços podem ter a mesma letra.
- **Lugar na fila:** conta a hora marcada ou, para quem chegou depois dela, a hora de chegada. Quem tem marcação e chegou cedo só é chamado antes da hora se não houver mais ninguém.
- **Rácio:** por cada 4 marcados seguidos (editável por posto) passa um prioritário ou alguém sem marcação.
- **Quota sem marcação:** é a parte da capacidade do dia que não é marcada online. As senhas transferidas e as de quem chegou atrasado a uma marcação não a gastam.
- **Check-in cedo:** a janela é o parâmetro `checkin_antecedencia_min` (60 minutos).
- **Ausente:** só depois de três chamadas. Conta como falta (RN-06).
- **Transferência:** a pessoa recebe uma senha nova e mantém o lugar. A ligação do talão antigo passa a mostrar a nova.
- **Balcão ocupado:** se um colega se esqueceu de o fechar, pode ser ocupado depois de confirmar, mas não enquanto tiver uma senha activa.
- **Pausas:** cada linha de `sessoes_balcao` é um intervalo, aberto ou em pausa.

## 9.4 Tempos registados (base das métricas)

| Marca temporal | Origem |
|----------------|--------|
| `marcacoes.data + hora` | hora marcada |
| `senhas.emitida_em` | check-in / emissão walk-in |
| `senhas.chamada_em` | 1.ª chamada |
| `senhas.inicio_atendimento_em` | Iniciar |
| `senhas.fim_atendimento_em` | Concluir / Incompleto |
| `sessoes_balcao` | abertura, pausas, fecho do balcão |

- **Tempo de espera** = `chamada_em − max(emitida_em, hora_marcada)` para marcados (não se penaliza o posto por quem chegou cedo) e `chamada_em − emitida_em` para walk-in.
- **Tempo de atendimento** = `fim_atendimento_em − inicio_atendimento_em`.
- **Pontualidade** = % de marcados chamados até 10 min depois da hora marcada.

## 9.5 Aparelho de senhas (`/aparelho/{codigo_posto}?token=…`)

Ecrã táctil à entrada do posto (RF-39). As pessoas servem-se sozinhas, e a recepção fica livre para quem precisa dela. Um posto sem aparelho funciona só com a recepção.

| Situação | Aparelho | Recepção |
|----------|----------|----------|
| Marcação a horas, ou dentro da tolerância | Dá a senha | Também pode dar |
| Perdeu o talão | Ler o mesmo código mostra a mesma senha | Segunda via, na fila |
| Sem marcação, com quota | Dá a senha | Também pode dar |
| Chegou cedo, tarde, noutro dia ou noutro posto | Explica e manda à recepção | Decide |
| Atendimento prioritário | A pessoa só o pede | Confirma ou recusa |

- **Ecrãs:** início, código, serviço, confirmação e senha. Volta ao início 45 segundos depois do último toque, ou 15 segundos depois de mostrar a senha.
- **Leitor de QR:** um leitor USB funciona como teclado e é aceite em qualquer ecrã.
- **Dados pessoais:** nunca aparecem nem são enviados ao aparelho. O nome e o documento só se vêem na recepção.
- **Impressão:** o endereço com `imprimir=1` imprime o talão de 80 mm. Para não abrir a janela de impressão, o Chrome é aberto com `--kiosk --kiosk-printing`. Sem impressora, a pessoa guarda o número ou lê o QR com o telemóvel.
- **Endereço:** é gerado no separador **Aparelho de senhas** do posto e mostrado uma única vez. Não abre o painel da TV, nem o do painel abre o aparelho.
- **Sinal:** o aparelho dá sinal a cada 15 segundos. Sem sinal há mais de 90 segundos, a recepção é avisada. Sem ligação, o próprio aparelho mostra "fora de serviço".
- **Limites:** 30 códigos e 20 senhas por minuto em cada posto.
