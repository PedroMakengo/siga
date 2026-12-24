<?php

declare(strict_types=1);

use App\Core\App;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Csrf;
use App\Core\Tradutor;
use App\Core\View;

/** Escapa um valor para HTML. Obrigatório em tudo o que é impresso numa view. */
function e(string|int|float|null $valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Texto de lang/pt.php.
 *
 * @param array<string, string|int> $variaveis
 */
function t(string $chave, array $variaveis = []): string
{
    return App::contentor()->get(Tradutor::class)->texto($chave, $variaveis);
}

/** @return array<string, mixed>|null utente com sessão iniciada, para os layouts */
function utente_actual(): ?array
{
    return App::contentor()->get(Auth::class)->utente();
}

/** @return array<string, mixed>|null funcionário com sessão iniciada, para os layouts */
function funcionario_actual(): ?array
{
    return App::contentor()->get(Auth::class)->funcionario();
}

/** Se este tipo de estabelecimento trata dados de saúde (config/tipos.php). As regras seguem o estabelecimento, nunca a instalação. */
function de_saude(?string $tipo): bool
{
    return App::contentor()->get(Config::class)->get("tipos.{$tipo}.saude") === true;
}

/** @return list<string> os tipos de estabelecimento que há, pela ordem em que aparecem */
function tipos(): array
{
    return array_keys(App::contentor()->get(Config::class)->get('tipos'));
}

/** Daqui até ao fim do pedido, a página usa as palavras deste tipo de estabelecimento. */
function usar_palavras(?string $tipo): void
{
    App::contentor()->get(Tradutor::class)->usar($tipo);
}

/** URL de uma página, tendo em conta a pasta onde a aplicação está instalada. */
function url(string $caminho = '/'): string
{
    return App::contentor()->get(Config::class)->get('app.base') . '/' . ltrim($caminho, '/');
}

/** URL de um ficheiro de public/assets, com versão para o browser não usar um antigo da cache. */
function asset(string $caminho): string
{
    $ficheiro = dirname(__DIR__, 2) . '/public/assets/' . $caminho;

    return url('assets/' . $caminho) . (is_file($ficheiro) ? '?v=' . filemtime($ficheiro) : '');
}

function csrf_token(): string
{
    return App::contentor()->get(Csrf::class)->token();
}

/**
 * Componente de app/Views/components.
 *
 * @param array<string, mixed> $dados
 */
function componente(string $nome, array $dados = []): string
{
    return App::contentor()->get(View::class)->componente($nome, $dados);
}

/**
 * Atributos HTML escapados. `true` escreve só o nome; `false` e `null` omitem.
 *
 * @param array<string, string|int|bool|null> $atributos
 */
function atributos(array $atributos): string
{
    $html = '';
    foreach ($atributos as $nome => $valor) {
        if ($valor === null || $valor === false) {
            continue;
        }
        $html .= ' ' . $nome . ($valor === true ? '' : '="' . e($valor) . '"');
    }

    return $html;
}

/** Texto de um filtro ou campo opcional, sem espaços nas pontas. Vazio, ou outra coisa que não texto, dá null. */
function texto_ou_nulo(mixed $valor): ?string
{
    $texto = is_scalar($valor) ? trim((string) $valor) : '';

    return $texto === '' ? null : $texto;
}

/** Estado de uma caixa de selecção: vem "on" do formulário, true do JSON, ou não vem. */
function marcado(mixed $valor): bool
{
    return is_scalar($valor) && filter_var($valor, FILTER_VALIDATE_BOOL);
}

/** Variável do .env ou do ambiente do servidor (que tem prioridade). */
function env(string $chave, string $omissao = ''): string
{
    // O getenv() vem primeiro porque nem todos os servidores copiam o ambiente para $_SERVER.
    $ambiente = getenv($chave);
    $valor = $ambiente !== false ? $ambiente : ($_SERVER[$chave] ?? $_ENV[$chave] ?? null);

    return is_string($valor) ? $valor : $omissao;
}

/** Ícone Lucide de app/Views/icones, sempre decorativo: o texto ao lado ou o aria-label é que explica. */
function icone(string $nome, string $classe = 'size-4'): string
{
    $svg = (string) file_get_contents(dirname(__DIR__) . "/Views/icones/{$nome}.svg");

    return str_replace('<svg', '<svg aria-hidden="true" class="' . e($classe) . '"', $svg);
}
