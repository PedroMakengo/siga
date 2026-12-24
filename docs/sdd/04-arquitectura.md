# 04 — Arquitectura

## 4.1 Visão geral

```
 ┌──────────────────────┐   ┌──────────────────────┐   ┌──────────────────────┐
 │ Portal do utente     │   │ Backoffice (admin)   │   │ Painel TV / Quiosque │
 │ HTML + Tailwind +    │   │ HTML + Tailwind +    │   │ HTML + polling AJAX  │
 │ shadcn + AJAX (PWA)  │   │ shadcn + AJAX        │   │                      │
 └─────────┬────────────┘   └─────────┬────────────┘   └─────────┬────────────┘
           │ HTTPS (páginas SSR + fetch JSON)                     │
 ┌─────────▼─────────────────────────────────────────────────────▼────────────┐
 │ public/index.php  →  Router  →  Middleware (sessão, CSRF, auth, RBAC,       │
 │                                  rate limit)                                │
 │   Controllers Web (devolvem HTML)      Controllers Api (devolvem JSON)      │
 │                     └──────────┬──────────┘                                 │
 │                     Services (regras de negócio: Marcacao, Disponibilidade, │
 │                     Fila, Notificacao, Metricas)                            │
 │                     Repositories (PDO, SQL explícito)                       │
 └──────────────┬──────────────────────────────┬──────────────────────────────┘
                │                              │
        ┌───────▼───────┐             ┌────────▼────────┐      ┌────────────────┐
        │ MySQL 8       │             │ Fila de envios  │─────►│ SMTP / Gateway │
        │ (InnoDB)      │             │ (tabela + cron) │      │ SMS            │
        └───────────────┘             └─────────────────┘      └────────────────┘
                ▲
        ┌───────┴────────────────────┐
        │ bin/console (cron)         │  lembretes, expirar reservas, marcar faltas,
        │                            │  gerar vagas D+30, agregar métricas
        └────────────────────────────┘
```

**Decisões**
- **Monólito modular** em PHP: um só código, módulos separados por pasta. Simples de alojar e de manter pela equipa.
- **Páginas renderizadas no servidor + AJAX** para as partes dinâmicas (calendário, horas, fila, dashboard). Sem SPA: carrega rápido em telemóveis fracos e funciona bem com SEO e acessibilidade.
- **Toda a lógica de negócio nos Services**. Os controllers Web e Api chamam os mesmos Services. Assim, uma app nativa futura usa a mesma API sem duplicar regras.
- **PDO com SQL explícito** e transacções nos pontos críticos (marcar, reagendar, check-in).

## 4.2 Stack

| Camada | Tecnologia |
|--------|------------|
| Linguagem | PHP 8.2+ (`declare(strict_types=1)`) |
| Dependências | Composer: `vlucas/phpdotenv`, `phpmailer/phpmailer`, `monolog/monolog`, `dompdf/dompdf` (comprovativos/relatórios), `endroid/qr-code`, `phpoffice/phpspreadsheet` (Excel), `nikic/fast-route` (router), `phpunit/phpunit` (dev) |
| Base de dados | MySQL 8.0 (InnoDB, `utf8mb4_unicode_ci`) |
| Front-end | HTML5, Tailwind CSS 3/4 (CLI standalone, sem Node em produção), componentes estilo shadcn, JavaScript ES2020 sem framework (módulos), Fetch API |
| Ícones | Lucide (os mesmos do shadcn), SVG inline |
| Gráficos | Chart.js (dashboard) |
| Calendário | Componente próprio (grelha mensal) com as classes do shadcn `Calendar` |
| Servidor | Apache 2.4 (XAMPP em dev) ou Nginx + PHP-FPM em produção |
| Tarefas | cron → `php bin/console <comando>` |
| PWA | `manifest.webmanifest` + `service-worker.js` (cache dos ficheiros estáticos, página offline) |

## 4.3 Estrutura de pastas

```
agendamento-inteligente/
├── app/
│   ├── Core/                    # Router, Request, Response, View, Session, Csrf, Validator, Database, Auth
│   ├── Middleware/              # AuthUtente, AuthStaff, Permissao, Csrf, RateLimit, Json
│   ├── Modules/
│   │   ├── Auth/                # registo, login, verificação, recuperação de senha
│   │   │   ├── Controllers/{Web,Api}/
│   │   │   ├── Services/
│   │   │   ├── Repositories/
│   │   │   └── Views/
│   │   ├── Catalogo/            # postos, serviços (público)
│   │   ├── Marcacoes/           # assistente, as minhas marcações, comprovativo
│   │   ├── Disponibilidade/     # geração e consulta de vagas
│   │   ├── Fila/                # check-in, senhas, balcão, painel TV
│   │   ├── Admin/               # postos, serviços, horários, bloqueios, balcões, staff, perfis, parâmetros
│   │   ├── Utentes/             # gestão de utentes no backoffice
│   │   ├── Metricas/            # dashboard, relatórios, exportações
│   │   ├── Notificacoes/        # fila de envios, modelos, canais (Email, Sms)
│   │   └── Auditoria/
│   ├── Shared/                  # Enums (EstadoMarcacao...), Exceptions de domínio, Helpers
│   └── Views/
│       ├── layouts/             # utente.php, admin.php, painel.php, email.php
│       └── components/          # button.php, card.php, dialog.php, input.php, badge.php, table.php, toast.php...
├── bin/console                  # CLI para cron
├── config/                      # app.php, database.php, permissoes.php, rotas.php
├── database/
│   ├── migrations/              # 001_create_utentes.sql ...
│   └── seeds/                   # perfis, permissões, feriados, dados de demonstração
├── lang/pt.php
├── public/                      # ÚNICA pasta exposta pelo servidor web
│   ├── index.php
│   ├── .htaccess
│   ├── assets/{css,js,img}/
│   │   └── js/
│   │       ├── core/http.js     # wrapper fetch + CSRF + tratamento de erros
│   │       ├── core/ui.js       # toast, dialog, loading
│   │       ├── marcacao/assistente.js
│   │       ├── fila/balcao.js
│   │       └── fila/painel.js
│   ├── manifest.webmanifest
│   └── service-worker.js
├── resources/css/app.css        # @tailwind + variáveis do tema shadcn
├── storage/{logs,cache,pdf}/    # fora do public
├── tests/{Unit,Integration}/
├── .env.example
├── composer.json
└── tailwind.config.js
```

## 4.4 AJAX — padrão de comunicação

- Uma função `http()` em `public/assets/js/core/http.js` faz todos os pedidos:
  - envia `X-CSRF-Token` (lido de `<meta name="csrf-token">`) e `X-Requested-With: XMLHttpRequest`;
  - envia e recebe JSON;
  - trata `401` (redirecciona para o login com `?next=`), `419` (CSRF expirado: recarrega o token), `422` (mostra erros nos campos), `409` (conflito de negócio: abre um diálogo), `429` (aviso de excesso de pedidos), `5xx` (toast genérico).
- Formato de resposta único (ver [06 — API AJAX](06-api-ajax.md)).
- Actualização em tempo quase real (fila e painel TV): **polling a cada 3–5 s** com `ETag`/`If-None-Match` para responder `304` quando nada mudou. Fica preparado para trocar por **Server-Sent Events** se o alojamento o permitir.
- Botões com estado de carregamento e bloqueio contra duplo clique. Cada POST de criação leva uma `Idempotency-Key` (UUID gerado no browser), guardada 24 h.

## 4.5 Interface: Tailwind + shadcn

O **shadcn/ui** é uma biblioteca de componentes React. Como o projecto não usa React, adoptamos o **sistema de design do shadcn** em HTML puro:

1. **Tema**: as mesmas variáveis CSS do shadcn (`--background`, `--foreground`, `--primary`, `--muted`, `--border`, `--ring`, `--radius`…) em `resources/css/app.css`, mapeadas no `tailwind.config.js`. Modo claro/escuro com a classe `.dark`.
2. **Componentes**: usar o **Basecoat UI** (port do shadcn para HTML + Tailwind, sem React) **ou**, se a equipa preferir não ter a dependência, copiar as classes dos componentes do shadcn para *partials* PHP em `app/Views/components/`. Ver decisão D5.
3. **Comportamento** (abrir diálogo, dropdown, tabs, toast) em JS próprio pequeno (`ui.js`) com atributos `data-*`, seguindo os padrões ARIA do shadcn/Radix.

Componentes necessários no MVP: `Button`, `Input`, `Label`, `Select`, `Checkbox`, `RadioGroup`, `Card`, `Badge`, `Alert`, `Dialog`/`AlertDialog`, `Sheet` (menu mobile), `DropdownMenu`, `Tabs`, `Table` (com paginação), `Calendar`, `Toast`/`Sonner`, `Skeleton`, `Avatar`, `Tooltip`, `Separator`.

Exemplo de partial:

```php
<?php // app/Views/components/button.php
$variant = $variant ?? 'default';  // default | secondary | outline | destructive | ghost
$classes = [
  'default'     => 'bg-primary text-primary-foreground hover:bg-primary/90',
  'secondary'   => 'bg-secondary text-secondary-foreground hover:bg-secondary/80',
  'outline'     => 'border border-input bg-background hover:bg-accent hover:text-accent-foreground',
  'destructive' => 'bg-destructive text-destructive-foreground hover:bg-destructive/90',
  'ghost'       => 'hover:bg-accent hover:text-accent-foreground',
][$variant];
?>
<button type="<?= $type ?? 'button' ?>" <?= $attrs ?? '' ?>
  class="inline-flex items-center justify-center gap-2 rounded-md text-sm font-medium h-10 px-4 py-2
         transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring
         disabled:pointer-events-none disabled:opacity-50 <?= $classes ?>">
  <?= $slot ?>
</button>
```

## 4.6 Concorrência na marcação (ponto crítico)

```php
// MarcacaoService::confirmar(int $utenteId, int $vagaId, string $idempotencyKey)
$db->beginTransaction();
try {
    $utente  = $utentes->lockById($utenteId);           // SELECT … FOR UPDATE (serializa pedidos do mesmo utente)
    $this->assertContaPodeMarcar($utente);              // verificada, não suspensa (RN-06, RN-11)
    $vaga    = $vagas->lockById($vagaId);               // SELECT … FOR UPDATE
    $this->assertJanela($vaga);                         // RN-05
    $ordem   = $this->ordemSemanalLivre($utente, $vaga); // RN-01 → lança LimiteSemanalAtingido
    if (!$vagas->ocupar($vagaId)) {                     // UPDATE … WHERE ocupadas < capacidade
        throw new VagaEsgotada();
    }
    $id = $marcacoes->inserir([... 'ordem_semanal' => $ordem, 'estado' => 'CONFIRMADA']);
    $auditoria->registar('marcacao.criada', $id);
    $notificacoes->enfileirar('marcacao_confirmada', $id); // envio fora da transacção (cron/worker)
    $db->commit();
} catch (\PDOException $e) {
    $db->rollBack();
    if ($e->errorInfo[1] === 1062) throw new LimiteSemanalAtingido(); // índice único como rede de segurança
    throw $e;
}
```

## 4.7 Ambientes

| Ambiente | Uso | Notas |
|----------|-----|-------|
| Local | XAMPP, `APP_ENV=local` | Emails para Mailpit/log, SMS em modo simulação |
| Testes/Homologação | Servidor de staging | Dados fictícios, aceitação do cliente |
| Produção | Linux, HTTPS obrigatório | `APP_DEBUG=false`, OPcache, cron activo, backups |

**Transacções (desde o S5):** as ligações usam `READ COMMITTED`. As regras protegem-se com trincos, pela ordem utente → serviço → posto → vagas, e depois de esperar por um trinco é preciso ler o que os outros gravaram. Leia sempre o estado depois de trancar.

## 4.8 Tarefas agendadas (cron)

| Comando | Frequência | Acção |
|---------|-----------|-------|
| `reservas:expirar` | 1 min | `RESERVADA` com `expira_em < agora` → `EXPIRADA`, liberta a vaga |
| `notificacoes:enviar` | 1 min | Envia a fila de emails/SMS pendentes (com tentativas e backoff) |
| `lembretes:enviar` | 15 min | Enfileira lembretes das marcações a 24 h |
| `faltas:marcar` | 5 min | `CONFIRMADA` com hora + tolerância vencida → `FALTOU`; aplica suspensões (RN-06) |
| `vagas:gerar` | diário 00:00 | Gera as vagas do dia D+30 para cada posto/serviço |
| `metricas:agregar` | 15 min e diário 23:59 | Preenche `metricas_diarias` |
| `contas:limpar` | diário | Remove contas não verificadas > 7 dias e tokens expirados |
| `fila:fechar` | diário | Fecha as senhas e os balcões que ficaram abertos no dia anterior. As sequências das senhas são por dia e não precisam de ser reiniciadas |

**Desde o S5** há uma única linha no cron, `php bin/console cron`, a cada minuto. A tabela `tarefas` guarda o último período em que cada uma correu, por isso um minuto perdido não faz perder uma tarefa diária. Uma tarefa com erro não impede as outras e volta a ser tentada no minuto seguinte. Um trinco (`GET_LOCK`) impede duas voltas ao mesmo tempo. A lista está em `app/Modules/Sistema/Services/Agendador.php`.

**Desde o S6** o cron corre também `faltas:marcar` e `fila:fechar`. Nesta última, quem ficou à espera tem a marcação cancelada pelo posto, sem contar como falta. Quem ficou em atendimento passa a `CONCLUIDA`, sem hora de fim, para não estragar as médias.
