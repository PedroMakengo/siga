<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Router;
use App\Middleware\ExigirFuncionario;
use App\Middleware\ExigirPermissao;
use App\Middleware\ExigirUtente;
use App\Middleware\IniciarSessao;
use App\Middleware\LimitarPedidos;
use App\Middleware\VerificarCsrf;
use App\Modules\Admin\Controllers\Api\BloqueioController;
use App\Modules\Admin\Controllers\Api\CadastroController;
use App\Modules\Admin\Controllers\Api\FuncionarioController;
use App\Modules\Admin\Controllers\Api\PostoController;
use App\Modules\Admin\Controllers\Api\ProfissionalController;
use App\Modules\Admin\Controllers\Api\ServicoController;
use App\Modules\Admin\Controllers\Api\SuspensaoController;
use App\Modules\Admin\Controllers\Api\UtenteController;
use App\Modules\Admin\Controllers\Web\AdminPaginasController;
use App\Modules\Admin\Controllers\Web\ConfiguracaoPaginasController;
use App\Modules\Admin\Controllers\Web\EquipaPaginasController;
use App\Modules\Admin\Controllers\Web\ProfissionalPaginasController;
use App\Modules\Auditoria\Controllers\Api\AuditoriaController;
use App\Modules\Auditoria\Controllers\Web\AuditoriaPaginasController;
use App\Modules\Auth\Controllers\Api\ContaController;
use App\Modules\Auth\Controllers\Api\SaudeController;
use App\Modules\Auth\Controllers\Api\FuncionarioAuthController;
use App\Modules\Auth\Controllers\Web\ContaPaginasController;
use App\Modules\Catalogo\Controllers\Api\CatalogoController;
use App\Modules\Catalogo\Controllers\Web\CatalogoPaginasController;
use App\Modules\Disponibilidade\Controllers\Api\DisponibilidadeController;
use App\Modules\Disponibilidade\Controllers\Web\MarcarPaginasController;
use App\Modules\Fila\Controllers\Api\AparelhoController;
use App\Modules\Fila\Controllers\Api\BalcaoController;
use App\Modules\Fila\Controllers\Api\PainelController;
use App\Modules\Fila\Controllers\Api\RecepcaoController;
use App\Modules\Fila\Controllers\Web\FilaPaginasController;
use App\Modules\Marcacao\Controllers\Api\AgendaController;
use App\Modules\Marcacao\Controllers\Api\MarcacaoController;
use App\Modules\Marcacao\Controllers\Web\AgendaPaginasController;
use App\Modules\Marcacao\Controllers\Web\MarcacaoPaginasController;
use App\Modules\Metricas\Controllers\Api\MetricasController;
use App\Modules\Metricas\Controllers\Web\MetricasPaginasController;
use App\Modules\Notificacoes\Controllers\Api\ModeloController;
use App\Modules\Notificacoes\Controllers\Web\ModeloPaginasController;
use App\Modules\Relatorios\Controllers\Api\RelatorioController;
use App\Modules\Sistema\Controllers\Api\SistemaController;
use App\Modules\Sistema\Controllers\Web\PaginasController;

return static function (Router $r, Config $config): void {
    $web = [IniciarSessao::class, VerificarCsrf::class];
    $api = [IniciarSessao::class, LimitarPedidos::class, VerificarCsrf::class];
    $utente = ExigirUtente::class;
    $funcionario = ExigirFuncionario::class;
    $senhaInicial = [ExigirFuncionario::class, 'senha-inicial'];
    $token = '{token:[a-f0-9]{64}}';

    $r->get('/health', [SistemaController::class, 'saude']);

    // ---- API: conta do utente (SDD 06 §6.2)
    $r->get('/api/v1/auth/csrf', [SistemaController::class, 'csrf'], $api);
    foreach ([
        'registo' => 'registo',
        'registo/etapa' => 'etapaRegisto',
        'verificar-email' => 'verificarEmail',
        'reenviar-verificacao' => 'reenviarVerificacao',
        'login' => 'login',
        'logout' => 'logout',
        'recuperar-senha' => 'recuperarSenha',
        'redefinir-senha' => 'redefinirSenha',
    ] as $caminho => $metodo) {
        $r->post("/api/v1/auth/{$caminho}", [ContaController::class, $metodo], $api);
    }
    $r->post('/api/v1/auth/otp/enviar', [ContaController::class, 'enviarOtp'], [...$api, $utente]);
    $r->post('/api/v1/auth/otp/validar', [ContaController::class, 'validarOtp'], [...$api, $utente]);
    $r->get('/api/v1/perfil', [ContaController::class, 'perfil'], [...$api, $utente]);
    $r->adicionar('PUT', '/api/v1/perfil', [ContaController::class, 'actualizarPerfil'], [...$api, $utente]);
    $r->post('/api/v1/perfil/eliminar', [ContaController::class, 'eliminar'], [...$api, $utente]);
    $r->post('/api/v1/perfil/consentimento', [SaudeController::class, 'consentir'], [...$api, $utente]);
    $r->adicionar('DELETE', '/api/v1/perfil/consentimento', [SaudeController::class, 'retirar'], [...$api, $utente]);
    $r->get('/api/v1/perfil/dependentes', [SaudeController::class, 'dependentes'], [...$api, $utente]);
    $r->post('/api/v1/perfil/dependentes', [SaudeController::class, 'criarDependente'], [...$api, $utente]);
    $r->adicionar('PUT', '/api/v1/perfil/dependentes/{id:\d+}', [SaudeController::class, 'actualizarDependente'], [...$api, $utente]);
    $r->adicionar('DELETE', '/api/v1/perfil/dependentes/{id:\d+}', [SaudeController::class, 'removerDependente'], [...$api, $utente]);
    $r->post('/api/v1/perfil/senha', [ContaController::class, 'mudarSenha'], [...$api, $utente]);
    $r->post('/api/v1/perfil/sessoes/{id:\d+}/terminar', [ContaController::class, 'terminarSessao'], [...$api, $utente]);

    // ---- API: login do backoffice
    $r->get('/api/v1/admin/auth/csrf', [SistemaController::class, 'csrf'], $api);
    $r->post('/api/v1/admin/auth/login', [FuncionarioAuthController::class, 'login'], $api);
    $r->post('/api/v1/admin/auth/codigo', [FuncionarioAuthController::class, 'codigo'], $api);
    $r->post('/api/v1/admin/auth/senha', [FuncionarioAuthController::class, 'mudarSenha'], [...$api, $senhaInicial]);

    // ---- API: catálogo público (SDD 06 §6.3)
    $r->get('/api/v1/catalogo/provincias', [CatalogoController::class, 'provincias'], $api);
    $r->get('/api/v1/catalogo/postos', [CatalogoController::class, 'postos'], $api);
    $r->get('/api/v1/catalogo/postos/{id:\d+}', [CatalogoController::class, 'posto'], $api);
    $r->get('/api/v1/catalogo/servicos', [CatalogoController::class, 'servicos'], $api);
    $r->get('/api/v1/catalogo/servicos/{id:\d+}', [CatalogoController::class, 'servico'], $api);

    // ---- API: disponibilidade (SDD 06 §6.4)
    $r->get('/api/v1/disponibilidade/dias', [DisponibilidadeController::class, 'dias'], [...$api, $utente]);
    $r->get('/api/v1/disponibilidade/horas', [DisponibilidadeController::class, 'horas'], [...$api, $utente]);

    foreach ([
        ['GET', '', 'listar'],
        ['GET', '/verificar-limite', 'verificarLimite'],
        ['POST', '/reservar', 'reservar'],
        ['GET', '/{id:\d+}', 'ver'],
        ['POST', '/{id:\d+}/confirmar', 'confirmar'],
        ['DELETE', '/{id:\d+}/reserva', 'libertarReserva'],
        ['POST', '/{id:\d+}/cancelar', 'cancelar'],
        ['POST', '/{id:\d+}/reagendar', 'reagendar'],
        ['POST', '/{id:\d+}/avaliacao', 'avaliar'],
    ] as [$metodo, $caminho, $accao]) {
        $r->adicionar($metodo, "/api/v1/marcacoes{$caminho}", [MarcacaoController::class, $accao], [...$api, $utente]);
    }

    // ---- API: painel da TV e senha no telemóvel, sem login. Quem tem o token pode ver.
    $senha = '{token:[a-f0-9]{32}}';
    $r->get('/api/v1/painel/{codigo:[A-Za-z0-9]+}/estado', [PainelController::class, 'estado'], $api);
    $r->get("/api/v1/fila/{$senha}", [PainelController::class, 'acompanhar'], $api);
    $r->get('/painel/{codigo:[A-Za-z0-9]+}', [FilaPaginasController::class, 'painel'], $web);
    $r->get("/fila/{$senha}", [FilaPaginasController::class, 'acompanhar'], $web);

    // ---- Aparelho de senhas à entrada do posto, também só com o token
    $aparelho = '/api/v1/aparelho/{codigo:[A-Za-z0-9]+}';
    $r->get("{$aparelho}/estado", [AparelhoController::class, 'estado'], $api);
    $r->post("{$aparelho}/consultar", [AparelhoController::class, 'consultar'], $api);
    $r->post("{$aparelho}/senha", [AparelhoController::class, 'senha'], $api);
    $r->get('/aparelho/{codigo:[A-Za-z0-9]+}', [FilaPaginasController::class, 'aparelho'], $web);

    // ---- API: configuração (SDD 06 §6.6)
    $com = static fn (string $permissao, string $ambito = ''): array => [...$api, $funcionario, [ExigirPermissao::class, $permissao, $ambito]];
    foreach ([
        // Um gestor de posto só mexe no seu: quem verifica é o PostoService.
        ['GET', 'postos', PostoController::class, 'listar', 'postos.gerir'],
        ['POST', 'postos', PostoController::class, 'criar', 'postos.gerir', 'global'],
        ['GET', 'postos/{id:\d+}', PostoController::class, 'ver', 'postos.gerir'],
        ['PUT', 'postos/{id:\d+}', PostoController::class, 'actualizar', 'postos.gerir', 'global'],
        ['POST', 'postos/{id:\d+}/activar', PostoController::class, 'activar', 'postos.gerir', 'global'],
        ['POST', 'postos/{id:\d+}/desactivar', PostoController::class, 'desactivar', 'postos.gerir', 'global'],
        ['GET', 'postos/{id:\d+}/horarios', PostoController::class, 'horario', 'postos.gerir'],
        ['PUT', 'postos/{id:\d+}/horarios', PostoController::class, 'definirHorario', 'postos.gerir'],
        ['GET', 'postos/{id:\d+}/servicos', PostoController::class, 'servicos', 'postos.gerir'],
        ['PUT', 'postos/{id:\d+}/servicos', PostoController::class, 'definirServicos', 'postos.gerir', 'global'],
        ['GET', 'postos/{id:\d+}/balcoes', PostoController::class, 'balcoes', 'postos.gerir'],
        ['POST', 'postos/{id:\d+}/balcoes', PostoController::class, 'criarBalcao', 'postos.gerir'],
        ['PUT', 'postos/{id:\d+}/balcoes/{balcao:\d+}', PostoController::class, 'actualizarBalcao', 'postos.gerir'],
        ['POST', 'postos/{id:\d+}/balcoes/{balcao:\d+}/activar', PostoController::class, 'activarBalcao', 'postos.gerir'],
        ['POST', 'postos/{id:\d+}/balcoes/{balcao:\d+}/desactivar', PostoController::class, 'desactivarBalcao', 'postos.gerir'],
        ['GET', 'postos/{id:\d+}/parametros', PostoController::class, 'parametros', 'parametros.gerir', 'global'],
        ['PUT', 'postos/{id:\d+}/parametros', PostoController::class, 'definirParametros', 'parametros.gerir', 'global'],

        ['POST', 'postos/{id:\d+}/painel', PainelController::class, 'gerar', 'postos.gerir'],
        ['DELETE', 'postos/{id:\d+}/painel', PainelController::class, 'revogar', 'postos.gerir'],
        ['POST', 'postos/{id:\d+}/aparelho', PainelController::class, 'gerar', 'postos.gerir'],
        ['DELETE', 'postos/{id:\d+}/aparelho', PainelController::class, 'revogar', 'postos.gerir'],

        // Fila e atendimento (SDD 06 §6.5)
        ['POST', 'checkin/consultar', RecepcaoController::class, 'consultar', 'fila.checkin'],
        ['POST', 'checkin', RecepcaoController::class, 'checkin', 'fila.checkin'],
        ['POST', 'senhas/walkin', RecepcaoController::class, 'presencial', 'fila.walkin'],
        ['GET', 'recepcao/estado', RecepcaoController::class, 'estado', 'fila.checkin'],
        ['POST', 'senhas/{id:\d+}/prioridade', RecepcaoController::class, 'prioridade', 'fila.checkin'],
        ['GET', 'senhas/{id:\d+}/talao', RecepcaoController::class, 'talao', 'fila.checkin'],
        ['GET', 'fila', BalcaoController::class, 'fila', 'fila.ver'],
        ['GET', 'balcao', BalcaoController::class, 'ver', 'fila.atender'],
        ['POST', 'balcao/abrir', BalcaoController::class, 'abrir', 'fila.atender'],
        ['POST', 'balcao/pausa', BalcaoController::class, 'pausa', 'fila.atender'],
        ['POST', 'balcao/fechar', BalcaoController::class, 'fechar', 'fila.atender'],
        ['POST', 'balcao/chamar-proxima', BalcaoController::class, 'chamar', 'fila.atender'],
        ['POST', 'senhas/{id:\d+}/rechamar', BalcaoController::class, 'rechamar', 'fila.atender'],
        ['POST', 'senhas/{id:\d+}/iniciar', BalcaoController::class, 'iniciar', 'fila.atender'],
        ['POST', 'senhas/{id:\d+}/terminar', BalcaoController::class, 'terminar', 'fila.atender'],
        ['POST', 'senhas/{id:\d+}/ausente', BalcaoController::class, 'ausente', 'fila.atender'],
        ['POST', 'senhas/{id:\d+}/transferir', BalcaoController::class, 'transferir', 'fila.atender'],

        // Um funcionário só vê marcações dos seus postos: quem verifica é o AgendaService.
        ['GET', 'agenda', AgendaController::class, 'dia', 'agenda.ver'],
        ['GET', 'agenda/semana', AgendaController::class, 'semana', 'agenda.ver'],
        ['POST', 'agenda/nova', AgendaController::class, 'marcar', 'marcacoes.criar_por_utente'],
        ['POST', 'agenda/nova/utente', AgendaController::class, 'identificar', 'marcacoes.criar_por_utente'],
        ['POST', 'agenda/nova/conta', AgendaController::class, 'criarConta', 'marcacoes.criar_por_utente'],
        ['POST', 'agenda/nova/email', AgendaController::class, 'acrescentarEmail', 'marcacoes.criar_por_utente'],
        ['POST', 'agenda/nova/dependente', AgendaController::class, 'criarDependente', 'marcacoes.criar_por_utente'],
        ['POST', 'agenda/{id:\d+}/observacoes', AgendaController::class, 'observacoes', 'agenda.ver'],
        ['GET', 'agenda/nova/dias', AgendaController::class, 'diasNova', 'marcacoes.criar_por_utente'],
        ['GET', 'agenda/nova/horas', AgendaController::class, 'horasNova', 'marcacoes.criar_por_utente'],
        ['POST', 'agenda/{id:\d+}/cancelar', AgendaController::class, 'cancelar', 'marcacoes.cancelar'],
        ['GET', 'agenda/{id:\d+}/dias', AgendaController::class, 'dias', 'marcacoes.cancelar'],
        ['GET', 'agenda/{id:\d+}/horas', AgendaController::class, 'horas', 'marcacoes.cancelar'],
        ['POST', 'agenda/{id:\d+}/reagendar', AgendaController::class, 'reagendar', 'marcacoes.cancelar'],

        ['GET', 'entidades', CadastroController::class, 'entidades', 'postos.gerir', 'global'],
        ['POST', 'entidades', CadastroController::class, 'criarEntidade', 'postos.gerir', 'global'],
        ['PUT', 'entidades/{id:\d+}', CadastroController::class, 'actualizarEntidade', 'postos.gerir', 'global'],
        ['POST', 'entidades/{id:\d+}/activar', CadastroController::class, 'activarEntidade', 'postos.gerir', 'global'],
        ['POST', 'entidades/{id:\d+}/desactivar', CadastroController::class, 'desactivarEntidade', 'postos.gerir', 'global'],

        ['GET', 'servicos', ServicoController::class, 'listar', 'servicos.gerir', 'global'],
        ['POST', 'servicos', ServicoController::class, 'criar', 'servicos.gerir', 'global'],
        ['GET', 'servicos/{id:\d+}', ServicoController::class, 'ver', 'servicos.gerir', 'global'],
        ['PUT', 'servicos/{id:\d+}', ServicoController::class, 'actualizar', 'servicos.gerir', 'global'],
        ['POST', 'servicos/{id:\d+}/activar', ServicoController::class, 'activar', 'servicos.gerir', 'global'],
        ['POST', 'servicos/{id:\d+}/desactivar', ServicoController::class, 'desactivar', 'servicos.gerir', 'global'],

        ['GET', 'categorias', CadastroController::class, 'categorias', 'servicos.gerir', 'global'],
        ['POST', 'categorias', CadastroController::class, 'criarCategoria', 'servicos.gerir', 'global'],
        ['PUT', 'categorias/{id:\d+}', CadastroController::class, 'actualizarCategoria', 'servicos.gerir', 'global'],
        ['DELETE', 'categorias/{id:\d+}', CadastroController::class, 'apagarCategoria', 'servicos.gerir', 'global'],

        // Os feriados valem para todos os postos: os gestores de posto só os vêem.
        ['GET', 'feriados', CadastroController::class, 'feriados', 'bloqueios.gerir'],
        ['POST', 'feriados', CadastroController::class, 'criarFeriado', 'bloqueios.gerir', 'global'],
        ['PUT', 'feriados/{id:\d+}', CadastroController::class, 'actualizarFeriado', 'bloqueios.gerir', 'global'],
        ['DELETE', 'feriados/{id:\d+}', CadastroController::class, 'apagarFeriado', 'bloqueios.gerir', 'global'],

        ['GET', 'bloqueios', BloqueioController::class, 'listar', 'bloqueios.gerir'],
        ['POST', 'bloqueios', BloqueioController::class, 'criar', 'bloqueios.gerir'],
        ['GET', 'bloqueios/impacto', BloqueioController::class, 'impacto', 'bloqueios.gerir'],
        ['DELETE', 'bloqueios/{id:\d+}', BloqueioController::class, 'apagar', 'bloqueios.gerir'],
        ['POST', 'vagas/gerar', BloqueioController::class, 'gerarVagas', 'postos.gerir'],

        ['GET', 'suspensoes', SuspensaoController::class, 'listar', 'utentes.ver'],
        ['GET', 'utentes', UtenteController::class, 'listar', 'utentes.ver'],
        ['GET', 'utentes/{id:\d+}', UtenteController::class, 'ver', 'utentes.ver'],
        ['POST', 'utentes/{id:\d+}/bloquear', UtenteController::class, 'bloquear', 'utentes.bloquear'],
        ['POST', 'utentes/{id:\d+}/desbloquear', UtenteController::class, 'desbloquear', 'utentes.bloquear'],
        ['POST', 'utentes/{id:\d+}/reenviar-verificacao', UtenteController::class, 'reenviarVerificacao', 'utentes.bloquear'],
        ['POST', 'utentes/{id:\d+}/anonimizar', UtenteController::class, 'anonimizar', 'utentes.bloquear', 'global'],
        ['POST', 'utentes/{id:\d+}/levantar-suspensao', SuspensaoController::class, 'levantar', 'utentes.bloquear'],

        // Quem pode gerir quem é decidido no FuncionarioService.
        ['GET', 'funcionarios', FuncionarioController::class, 'listar', 'funcionarios.gerir'],
        ['POST', 'funcionarios', FuncionarioController::class, 'criar', 'funcionarios.gerir'],
        ['GET', 'funcionarios/{id:\d+}', FuncionarioController::class, 'ver', 'funcionarios.gerir'],
        ['PUT', 'funcionarios/{id:\d+}', FuncionarioController::class, 'actualizar', 'funcionarios.gerir'],
        ['POST', 'funcionarios/{id:\d+}/activar', FuncionarioController::class, 'activar', 'funcionarios.gerir'],
        ['POST', 'funcionarios/{id:\d+}/desactivar', FuncionarioController::class, 'desactivar', 'funcionarios.gerir'],
        ['POST', 'funcionarios/{id:\d+}/repor-acesso', FuncionarioController::class, 'reporAcesso', 'funcionarios.gerir'],

        ['GET', 'medicos', ProfissionalController::class, 'listar', 'funcionarios.gerir'],
        ['POST', 'medicos', ProfissionalController::class, 'criar', 'funcionarios.gerir'],
        ['GET', 'medicos/{id:\d+}', ProfissionalController::class, 'ver', 'funcionarios.gerir'],
        ['PUT', 'medicos/{id:\d+}', ProfissionalController::class, 'actualizar', 'funcionarios.gerir'],
        ['PUT', 'medicos/{id:\d+}/horario/{posto:\d+}', ProfissionalController::class, 'definirHorario', 'funcionarios.gerir'],
        ['POST', 'medicos/{id:\d+}/activar', ProfissionalController::class, 'activar', 'funcionarios.gerir'],
        ['POST', 'medicos/{id:\d+}/desactivar', ProfissionalController::class, 'desactivar', 'funcionarios.gerir'],

        ['GET', 'perfis', FuncionarioController::class, 'perfis', 'perfis.gerir', 'global'],
        ['POST', 'perfis', FuncionarioController::class, 'criarPerfil', 'perfis.gerir', 'global'],
        ['PUT', 'perfis/permissoes', FuncionarioController::class, 'definirPermissoes', 'perfis.gerir', 'global'],
        ['PUT', 'perfis/{id:\d+}', FuncionarioController::class, 'mudarNomePerfil', 'perfis.gerir', 'global'],
        ['DELETE', 'perfis/{id:\d+}', FuncionarioController::class, 'apagarPerfil', 'perfis.gerir', 'global'],

        ['GET', 'auditoria', AuditoriaController::class, 'listar', 'auditoria.ver', 'global'],
        ['GET', 'auditoria.csv', AuditoriaController::class, 'exportar', 'auditoria.ver', 'global'],

        // Métricas e relatórios (SDD 06 §6.7)
        ['GET', 'metricas/resumo', MetricasController::class, 'resumo', 'metricas.ver'],
        ['GET', 'metricas/series', MetricasController::class, 'series', 'metricas.ver'],
        ['GET', 'metricas/ranking', MetricasController::class, 'ranking', 'metricas.ver'],
        ['GET', 'metricas/tempo-real', MetricasController::class, 'tempoReal', 'dashboard.ver'],
        ['GET', 'relatorios/{tipo:[a-z]+}.{formato:xlsx|csv|pdf}', RelatorioController::class, 'exportar', 'relatorios.exportar'],
        ['GET', 'relatorios/pedidos/{id:\d+}', RelatorioController::class, 'descarregar', 'relatorios.exportar'],

        ['GET', 'modelos', ModeloController::class, 'listar', 'modelos.gerir', 'global'],
        ['PUT', 'modelos/{id:\d+}', ModeloController::class, 'guardar', 'modelos.gerir', 'global'],
        ['POST', 'modelos/{id:\d+}/previsualizar', ModeloController::class, 'previsualizar', 'modelos.gerir', 'global'],
        ['POST', 'modelos/{id:\d+}/testar', ModeloController::class, 'testar', 'modelos.gerir', 'global'],
        ['POST', 'modelos/{id:\d+}/repor', ModeloController::class, 'repor', 'modelos.gerir', 'global'],
        ['GET', 'parametros', CadastroController::class, 'parametros', 'parametros.gerir', 'global'],
        ['PUT', 'parametros', CadastroController::class, 'definirParametros', 'parametros.gerir', 'global'],
    ] as $rota) {
        $r->adicionar($rota[0], "/api/v1/admin/{$rota[1]}", [$rota[2], $rota[3]], $com($rota[4], $rota[5] ?? ''));
    }

    // ---- Portal
    $r->get('/servicos', [CatalogoPaginasController::class, 'servicos'], $web);
    $r->get('/servicos/{slug:[A-Za-z0-9-]+}', [CatalogoPaginasController::class, 'servico'], $web);
    $r->get('/postos', [CatalogoPaginasController::class, 'postos'], $web);
    $r->get('/postos/{codigo:[A-Za-z0-9]+}', [CatalogoPaginasController::class, 'posto'], $web);
    $r->get('/', [PaginasController::class, 'inicio'], $web);
    $r->get('/entrar', [ContaPaginasController::class, 'entrar'], $web);
    $r->get('/registo', [ContaPaginasController::class, 'registo'], $web);
    $r->get("/verificar-email/{$token}", [ContaPaginasController::class, 'verificarEmail'], $web);
    $r->get('/recuperar-senha', [ContaPaginasController::class, 'recuperarSenha'], $web);
    $r->get("/redefinir-senha/{$token}", [ContaPaginasController::class, 'redefinirSenha'], $web);
    $r->get('/conta', [MarcacaoPaginasController::class, 'inicio'], [...$web, $utente]);
    $r->get('/conta/perfil', [ContaPaginasController::class, 'perfil'], [...$web, $utente]);
    $r->get('/conta/seguranca', [ContaPaginasController::class, 'seguranca'], [...$web, $utente]);
    $r->get('/conta/dependentes', [ContaPaginasController::class, 'dependentes'], [...$web, $utente]);
    $r->get('/conta/marcacoes', [MarcacaoPaginasController::class, 'proximas'], [...$web, $utente]);
    $r->get('/conta/marcacoes/anteriores', [MarcacaoPaginasController::class, 'anteriores'], [...$web, $utente]);
    $r->get('/conta/marcacoes/{id:\d+}', [MarcacaoPaginasController::class, 'detalhe'], [...$web, $utente]);
    $r->get('/marcacoes/{id:\d+}/comprovativo.pdf', [MarcacaoPaginasController::class, 'pdf'], [...$web, $utente]);
    $r->get('/marcacoes/{id:\d+}/calendario.ics', [MarcacaoPaginasController::class, 'calendario'], [...$web, $utente]);
    $r->get('/marcar', [MarcarPaginasController::class, 'marcar'], [...$web, $utente]);
    $r->post('/sair', [ContaPaginasController::class, 'sair'], $web);

    $r->get('/medicos/{nome:[a-f0-9]{32}}.jpg', [ProfissionalPaginasController::class, 'fotografia']);
    $r->get('/sem-ligacao', [PaginasController::class, 'semLigacao']);
    $r->get('/ajuda', [PaginasController::class, 'ajuda'], $web);
    $r->get('/conta/dados.json', [ContaPaginasController::class, 'dados'], [...$web, $utente]);

    // Cada sprint substitui as suas linhas pelas páginas verdadeiras.
    $porEntregar = [
        '/legal', '/privacidade', '/acessibilidade', '/sugestoes',
    ];
    foreach ($porEntregar as $caminho) {
        $r->get($caminho, [PaginasController::class, 'brevemente'], $web);
    }

    // ---- Backoffice
    $r->get('/admin', [MetricasPaginasController::class, 'inicio'], [...$web, $funcionario]);
    $r->get('/admin/entrar', [AdminPaginasController::class, 'entrar'], $web);
    $r->get('/admin/codigo', [AdminPaginasController::class, 'codigo'], $web);
    $r->get('/admin/senha', [AdminPaginasController::class, 'senha'], [...$web, $senhaInicial]);
    $r->post('/admin/sair', [AdminPaginasController::class, 'sair'], $web);
    $pagina = static fn (string $permissao, string $ambito = ''): array => [...$web, $funcionario, [ExigirPermissao::class, $permissao, $ambito]];
    foreach ([
        ['postos', 'postos', 'postos.gerir'],
        ['postos/novo', 'novoPosto', 'postos.gerir', 'global'],
        ['postos/{id:\d+}', 'posto', 'postos.gerir'],
        ['postos/{id:\d+}/{separador:[a-z]+}', 'posto', 'postos.gerir'],
        ['entidades', 'paginaEntidades', 'postos.gerir', 'global'],
        ['servicos', 'servicos', 'servicos.gerir', 'global'],
        ['servicos/novo', 'novoServico', 'servicos.gerir', 'global'],
        ['servicos/{id:\d+}', 'servico', 'servicos.gerir', 'global'],
        ['categorias', 'paginaCategorias', 'servicos.gerir', 'global'],
        ['bloqueios', 'bloqueios', 'bloqueios.gerir'],
        ['feriados', 'feriados', 'bloqueios.gerir'],
        ['utentes', 'utentes', 'utentes.ver'],
        ['utentes/{id:\d+}', 'utente', 'utentes.ver'],
        ['configuracoes', 'configuracoes', 'parametros.gerir', 'global'],
    ] as $rota) {
        $r->get("/admin/{$rota[0]}", [ConfiguracaoPaginasController::class, $rota[1]], $pagina($rota[2], $rota[3] ?? ''));
    }
    $r->get('/admin/agenda', [AgendaPaginasController::class, 'agenda'], $pagina('agenda.ver'));
    $r->get('/admin/agenda/nova', [AgendaPaginasController::class, 'nova'], $pagina('marcacoes.criar_por_utente'));
    $r->get('/admin/agenda/{id:\d+}', [AgendaPaginasController::class, 'detalhe'], $pagina('agenda.ver'));
    $r->get('/admin/agenda/{id:\d+}/reagendar', [AgendaPaginasController::class, 'reagendar'], $pagina('marcacoes.cancelar'));
    $r->get('/admin/agenda/{id:\d+}/comprovativo.pdf', [AgendaPaginasController::class, 'comprovativo'], $pagina('agenda.ver'));
    $r->get('/admin/funcionarios', [EquipaPaginasController::class, 'lista'], $pagina('funcionarios.gerir'));
    $r->get('/admin/funcionarios/novo', [EquipaPaginasController::class, 'novo'], $pagina('funcionarios.gerir'));
    $r->get('/admin/funcionarios/{id:\d+}', [EquipaPaginasController::class, 'funcionario'], $pagina('funcionarios.gerir'));
    $r->get('/admin/medicos', [ProfissionalPaginasController::class, 'lista'], $pagina('funcionarios.gerir'));
    $r->get('/admin/medicos/novo', [ProfissionalPaginasController::class, 'novo'], $pagina('funcionarios.gerir'));
    $r->get('/admin/medicos/{id:\d+}', [ProfissionalPaginasController::class, 'medico'], $pagina('funcionarios.gerir'));
    $r->get('/admin/medicos/{id:\d+}/horario', [ProfissionalPaginasController::class, 'horario'], $pagina('funcionarios.gerir'));
    $r->get('/admin/auditoria', [AuditoriaPaginasController::class, 'lista'], $pagina('auditoria.ver', 'global'));
    $r->get('/admin/modelos', [ModeloPaginasController::class, 'lista'], $pagina('modelos.gerir', 'global'));
    $r->get('/admin/modelos/{id:\d+}', [ModeloPaginasController::class, 'editar'], $pagina('modelos.gerir', 'global'));
    $r->get('/admin/perfis', [EquipaPaginasController::class, 'perfis'], $pagina('perfis.gerir', 'global'));
    $r->get('/admin/recepcao', [FilaPaginasController::class, 'recepcao'], $pagina('fila.checkin'));
    $r->get('/admin/balcao', [FilaPaginasController::class, 'balcao'], $pagina('fila.atender'));
    $r->get('/admin/metricas', [MetricasPaginasController::class, 'periodo'], $pagina('metricas.ver'));
    $r->get('/admin/metricas/rede', [MetricasPaginasController::class, 'rede'], $pagina('metricas.ver'));
    $r->get('/admin/relatorios', [MetricasPaginasController::class, 'relatorios'], $pagina('relatorios.exportar'));

    if ($config->local()) {
        $r->get('/_dev/componentes', [PaginasController::class, 'componentes'], $web);
        $r->get('/_dev/mensagens', [PaginasController::class, 'mensagens'], $web);
    }
};
