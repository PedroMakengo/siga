<?php

declare(strict_types=1);

namespace App\Modules\Notificacoes\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Limitador;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Formatos;
use App\Shared\Sms;
use DateTimeImmutable;

/** Textos dos emails e SMS, editados no backoffice (RF-65). As variáveis e os originais estão em config/modelos.php. */
final class ModeloService
{
    public const MAXIMO = ['EMAIL' => 5000, 'SMS' => 480];
    private const MAXIMO_ASSUNTO = 150;
    private const PARA_FUNCIONARIOS = ['exportacao_pronta', 'agenda_do_dia', 'funcionario_boas_vindas', 'funcionario_acesso_reposto', 'alerta_funcionario_bloqueado'];
    /** No assunto apareciam no ecrã bloqueado do telemóvel, e o assunto não é apagado da fila depois do envio. */
    private const SEGREDOS = ['link', 'senha', 'codigo'];

    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly NotificacaoService $notificacoes,
        private readonly AuditoriaService $auditoria,
        private readonly Limitador $limitador,
    ) {
    }

    /** @return array{utentes: list<array<string, mixed>>, funcionarios: list<array<string, mixed>>} */
    public function listar(): array
    {
        $grupos = ['utentes' => [], 'funcionarios' => []];
        $linhas = [];
        foreach ($this->db->linhas('SELECT id, chave, canal, assunto, corpo, activo FROM modelos_notificacao ORDER BY canal') as $linha) {
            $linhas[$linha['chave']][] = $linha;
        }
        foreach (array_keys((array) $this->config->get('modelos')) as $chave) {
            foreach ($linhas[$chave] ?? [] as $linha) {
                $grupos[in_array($chave, self::PARA_FUNCIONARIOS, true) ? 'funcionarios' : 'utentes'][] = $this->completar($linha);
            }
        }

        return $grupos;
    }

    /** @return array<string, mixed> */
    public function obter(int $id): array
    {
        $linha = $this->db->linha('SELECT id, chave, canal, assunto, corpo, activo FROM modelos_notificacao WHERE id = ?', [$id]);

        // Um modelo que já não está em config/modelos.php deixou de ser usado.
        return $linha === null || $this->config->get("modelos.{$linha['chave']}") === null ? throw new NaoEncontrado() : $this->completar($linha);
    }

    /** @return array<string, int> canal => id do modelo */
    public function canais(string $chave): array
    {
        return array_map(intval(...), array_column($this->db->linhas('SELECT id, canal FROM modelos_notificacao WHERE chave = ? ORDER BY canal', [$chave]), 'id', 'canal'));
    }

    /** @param array<string, mixed> $dados assunto, corpo, activo */
    public function guardar(int $id, array $dados): void
    {
        $modelo = $this->obter($id);
        $novo = $this->validar($modelo, $dados) + ['activo' => $modelo['essencial'] || marcado($dados['activo'] ?? null) ? 1 : 0];
        $this->gravar($modelo, $novo, 'modelo.alterado');
    }

    /** Volta ao texto que vem com o sistema. Não mexe em estar ou não activo. */
    public function repor(int $id): void
    {
        $modelo = $this->obter($id);
        $this->gravar($modelo, $modelo['original'], 'modelo.reposto');
    }

    /**
     * A mensagem com dados de exemplo. Não valida: serve para ver o texto enquanto se escreve.
     *
     * @param array<string, mixed>|null $dados sem eles, usa o texto guardado
     * @return array{assunto: string, corpo: string, contagem: string, aviso: string}
     */
    public function previsualizar(int $id, ?array $dados = null): array
    {
        $modelo = $this->obter($id);
        $texto = $dados === null ? $modelo : self::ler($modelo, $dados);
        [$assunto, $corpo] = $this->comExemplo($modelo, (string) $texto['assunto'], mb_substr($texto['corpo'], 0, self::MAXIMO[$modelo['canal']]));
        if ($modelo['canal'] === 'EMAIL') {
            return ['assunto' => $assunto, 'corpo' => $corpo, 'contagem' => '', 'aviso' => ''];
        }
        $sms = Sms::contar($corpo);

        return [
            'assunto' => '',
            'corpo' => $corpo,
            'contagem' => t($sms['partes'] === 1 ? 'modelo.uma_parte' : 'modelo.partes', ['n' => $sms['caracteres'], 'partes' => $sms['partes']]),
            'aviso' => $sms['letras'] === [] ? '' : t('modelo.unicode', ['letras' => implode(' ', $sms['letras'])]),
        ];
    }

    /**
     * Envia o texto que está no ecrã a quem o está a escrever, e a mais ninguém.
     *
     * @param array<string, mixed> $dados
     * @return string para onde vai
     */
    public function testar(int $id, array $dados, int $funcionario): string
    {
        $modelo = $this->obter($id);
        $texto = $this->validar($modelo, $dados);
        $conta = $this->db->linha('SELECT email, telemovel FROM funcionarios WHERE id = ?', [$funcionario]) ?? throw new NaoEncontrado();
        $destino = (string) $conta[$modelo['canal'] === 'EMAIL' ? 'email' : 'telemovel'];
        if ($destino === '') {
            throw new ErroValidacao([], t('modelo.sem_telemovel'));
        }
        $this->limitador->contar('modelo-teste', "funcionario-{$funcionario}");
        [$assunto, $corpo] = $this->comExemplo($modelo, (string) $texto['assunto'], $texto['corpo']);
        $this->notificacoes->enfileirarTeste($modelo['canal'], $destino, $modelo['canal'] === 'EMAIL' ? t('modelo.assunto_teste', ['assunto' => $assunto]) : '', $corpo);

        return $destino;
    }

    /** @param array<string, mixed> $modelo @param array<string, mixed> $novo */
    private function gravar(array $modelo, array $novo, string $accao): void
    {
        $this->db->transaccao(function () use ($modelo, $novo, $accao): void {
            $this->db->actualizar('modelos_notificacao', $modelo['id'], $novo);
            $this->auditoria->registarDiferencas($accao, 'modelos_notificacao', $modelo['id'], array_intersect_key($modelo, $novo), $novo);
        });
    }

    /** @param array<string, mixed> $linha @return array<string, mixed> */
    private function completar(array $linha): array
    {
        $def = $this->config->get("modelos.{$linha['chave']}");
        $texto = $def[$linha['canal']] ?? null;
        $original = is_array($texto) ? ['assunto' => $texto[0], 'corpo' => $texto[1]] : ['assunto' => null, 'corpo' => $texto ?? $linha['corpo']];

        return [
            'id' => (int) $linha['id'],
            'activo' => (int) $linha['activo'],
            'variaveis' => $def['variaveis'],
            'obrigatorias' => $def['obrigatorias'],
            'essencial' => $def['obrigatorias'] !== [],
            'original' => $original,
            'alterado' => $linha['corpo'] !== $original['corpo'] || ($linha['canal'] === 'EMAIL' && $linha['assunto'] !== $original['assunto']),
        ] + $linha;
    }

    /** @param array<string, mixed> $modelo @param array<string, mixed> $dados @return array{assunto: ?string, corpo: string} */
    private static function ler(array $modelo, array $dados): array
    {
        $texto = static fn (string $campo): string => (string) preg_replace('/\{\{\s*(\w+)\s*\}\}/', '{{$1}}', str_replace(["\r\n", "\r"], "\n", mb_scrub(texto_ou_nulo($dados[$campo] ?? null) ?? '')));

        return ['assunto' => $modelo['canal'] === 'EMAIL' ? (string) preg_replace('/\s+/u', ' ', $texto('assunto')) : null, 'corpo' => $texto('corpo')];
    }

    /** @param array<string, mixed> $modelo @param array<string, mixed> $dados @return array{assunto: ?string, corpo: string} */
    private function validar(array $modelo, array $dados): array
    {
        $novo = self::ler($modelo, $dados);
        $erros = [];
        foreach ($novo as $campo => $texto) {
            if ($texto === null) {
                continue;
            }
            preg_match_all('/\{\{(\w+)\}\}/u', $texto, $m);
            $nomes = static fn (array $lista): string => implode(', ', array_map(static fn (string $v): string => '{{' . $v . '}}', array_unique($lista)));
            $maximo = $campo === 'assunto' ? self::MAXIMO_ASSUNTO : self::MAXIMO[$modelo['canal']];
            $desconhecidas = array_diff($m[1], $modelo['variaveis']);
            $erro = match (true) {
                $texto === '' => t('validacao.obrigatorio'),
                mb_strlen($texto) > $maximo => t('validacao.max', ['arg' => $maximo]),
                strpbrk((string) preg_replace('/\{\{\w+\}\}/u', '', $texto), '{}') !== false => t('modelo.chavetas'),
                $desconhecidas !== [] => t('modelo.desconhecida', ['nomes' => $nomes($desconhecidas)]),
                $campo === 'assunto' && ($segredos = array_intersect($m[1], $modelo['obrigatorias'], self::SEGREDOS)) !== [] => t('modelo.segredo_no_assunto', ['nomes' => $nomes($segredos)]),
                $campo === 'corpo' && ($faltam = array_diff($modelo['obrigatorias'], $m[1])) !== [] => t('modelo.falta', ['nomes' => $nomes($faltam)]),
                default => null,
            };
            if ($erro !== null) {
                $erros[$campo] = [$erro];
            }
        }

        return $erros === [] ? $novo : throw new ErroValidacao($erros);
    }

    /** @param array<string, mixed> $modelo @return array{string, string} */
    private function comExemplo(array $modelo, string $assunto, string $corpo): array
    {
        $dia = new DateTimeImmutable('+3 days');
        $url = (string) $this->config->get('app.url');
        $valores = [
            'nome' => 'Domingas Kiala',
            'codigo' => $modelo['chave'] === 'conta_otp' ? '482913' : 'LDA01-2612-7F3K',
            'servico' => 'Bilhete de Identidade: primeira emissão',
            'posto' => 'Posto de Identificação do Kilamba',
            'morada' => 'Rua 15, Quarteirão F, Kilamba Kiaxi',
            'data' => Formatos::dia($dia->format('Y-m-d')),
            'hora' => '09:30',
            'documentos' => "- Cédula pessoal\n- Comprovativo de residência",
            'link_marcacao' => "{$url}/conta/marcacoes/12345",
            'link_marcar' => "{$url}/marcar?posto=1&servico=1",
            'link' => "{$url}/exemplo",
            'data_anterior' => Formatos::dia($dia->modify('-1 day')->format('Y-m-d')),
            'hora_anterior' => '11:00',
            'faltas' => '3',
            'faltas_limite' => '3',
            'suspenso_ate' => $dia->modify('+30 days')->format('d/m/Y'),
            'dias' => '7',
            'relatorio' => t('relatorio.atendimentos'),
            'marcacoes' => '42',
            'email' => 'nome@exemplo.ao',
            'senha' => 'senha-de-exemplo',
            'funcionario' => 'Manuel Tchissola (manuel@exemplo.ao)',
            'ip' => '192.0.2.10',
        ];
        if ($modelo['canal'] === 'SMS') {
            // Como nos SMS verdadeiros (AvisosMarcacao)
            $valores = array_map(Formatos::semAcentos(...), $valores);
            $valores['data'] = $dia->format('d/m');
        }
        $valores = array_intersect_key($valores, array_flip($modelo['variaveis']));

        return [mb_substr(NotificacaoService::preencher($assunto, $valores), 0, self::MAXIMO_ASSUNTO), NotificacaoService::preencher($corpo, $valores)];
    }
}
