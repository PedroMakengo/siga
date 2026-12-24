# 11 — Segurança e privacidade

## 11.1 Autenticação

| Tema | Utente | Funcionário |
|------|--------|-------------|
| Senha | mín. 8, letras + números; verificação contra lista de senhas comuns | mín. 12; mudança obrigatória no 1.º login |
| Hash | `password_hash(PASSWORD_ARGON2ID)` (ou `PASSWORD_BCRYPT` cost 12 se Argon2 não existir) | igual |
| 2FA | Opcional (Fase 2) | TOTP obrigatório para Administrador e Gestor central |
| Bloqueio | 5 falhas → 15 min | 5 falhas → 30 min + alerta ao administrador |
| Sessão | `session_regenerate_id(true)` no login; expira após 30 min inactivo (7 dias com "lembrar-me") | expira após 15 min inactivo (excepto ecrã de balcão e painel TV) |
| Cookies | `HttpOnly`, `Secure`, `SameSite=Lax`, nomes distintos para utente e staff | igual |
| Tokens (email, reset) | aleatórios de 32 bytes (`random_bytes`), guardados como SHA-256, uso único, com validade | igual |

## 11.2 Autorização

- Middleware `Permissao('fila.atender')` em cada rota do backoffice.
- Filtro por posto obrigatório nos repositórios (perfis de âmbito `POSTO`).
- O utente só acede às suas marcações: `WHERE id = ? AND utente_id = ?` (evita IDOR). Nas URLs públicas usa-se o **código** da marcação, não o ID numérico.
- O painel TV usa um token por posto, só de leitura, revogável.

## 11.3 OWASP Top 10 — medidas

| Risco | Medida |
|-------|--------|
| Injecção SQL | Só PDO com *prepared statements*; `PDO::ATTR_EMULATE_PREPARES = false` |
| XSS | Escape por omissão nas views (`e()` = `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`); CSP restritiva; nada de `innerHTML` com dados do servidor no JS |
| CSRF | Token por sessão em todos os POST/PUT/DELETE (formulário e cabeçalho AJAX); `SameSite=Lax` |
| Controlo de acesso | RBAC + filtro por posto + verificação de dono (11.2) |
| Configuração | `public/` como única pasta exposta; `.env` fora do public; `display_errors=Off` em produção; cabeçalhos `X-Content-Type-Options`, `X-Frame-Options: DENY` (excepto painel), `Referrer-Policy`, `Strict-Transport-Security` |
| Componentes vulneráveis | `composer audit` no CI; actualizações mensais |
| Força bruta / bots | Rate limiting ([06 §6.8](06-api-ajax.md#68-limites-de-pedidos-rate-limiting)); captcha no registo e após 3 falhas de login (ex.: Cloudflare Turnstile ou hCaptcha) |
| Abuso de vagas | RN-01, RN-06, RN-07, RN-10; limite de reservas por minuto; detecção de muitas contas pelo mesmo IP/dispositivo (alerta ao admin) |
| Uploads | Não há uploads de utentes no MVP. Logótipos do admin: só PNG/JPG/SVG sanitizado, verificação MIME, nome aleatório |
| Logs | Sem senhas, tokens ou documentos completos nos logs |

## 11.4 Protecção de dados (Lei n.º 22/11, Angola)

- **Finalidade**: os dados servem só para gerir marcações e atendimento. Está escrito na Política de Privacidade e aceite no registo (`aceitou_termos_em`).
- **Minimização**: só os campos necessários para identificar a pessoa no balcão. Sem fotografia, morada ou filiação no MVP.
- **Direitos do titular**: ver e corrigir no perfil; exportar os seus dados (JSON/PDF); pedir eliminação → anonimização (o histórico estatístico fica sem dados pessoais).
- **Retenção**: marcações com dados pessoais durante 24 meses (configurável), depois são anonimizadas pelo cron. Auditoria: 5 anos.
- **Acesso dos funcionários**: só ao que o perfil precisa. A consulta de fichas de utentes fica na auditoria.
- **Mascaramento**: documento e telemóvel mostrados parcialmente no comprovativo, no painel e nas listagens que não precisam do valor completo.
- **Notificação à APD** (Agência de Protecção de Dados) e registo do tratamento antes da entrada em produção, se aplicável à entidade cliente.
- **Encriptação**: HTTPS (TLS 1.2+) em tudo. Backups encriptados.

**Entregue no S7:** exportação e eliminação pelo próprio, eliminação pelo administrador e retenção automática (`dados:reter`, parâmetro `retencao_meses`). Ao eliminar uma conta, as marcações futuras são canceladas e as anteriores ficam sem dados pessoais. O mesmo documento pode voltar a registar-se. A auditoria de 5 anos ainda não tem limpeza automática.

## 11.5 Continuidade

- Backups diários da base de dados (retenção 30 dias) + backup semanal fora do servidor.
- Modo de contingência no posto: exportação da agenda do dia em PDF de manhã (cron às 06:00 envia ao gestor), para atender mesmo sem sistema.
- Página `/health` (BD, disco, fila de notificações) para monitorização externa.
