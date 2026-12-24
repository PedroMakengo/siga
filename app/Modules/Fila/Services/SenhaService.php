<?php

declare(strict_types=1);

namespace App\Modules\Fila\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Validator;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Disponibilidade\Services\DisponibilidadeService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Modules\Marcacao\Services\ComprovativoService;
use App\Modules\Metricas\Services\ProcuraService;
use App\Shared\Ambito;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Formatos;
use DateTimeImmutable;
use DateTimeZone;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;

/** Recepção: check-in e senhas sem marcação (RF-30 a RF-32, RN-21, SDD 09 §9.1). */
final class SenhaService
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly Validator $validator,
        private readonly FilaRepository $fila,
        private readonly MarcacaoRepository $marcacoes,
        private readonly ComprovativoService $comprovativo,
        private readonly ParametroService $parametros,
        private readonly DisponibilidadeService $disponibilidade,
        private readonly GeradorVagas $gerador,
        private readonly AuditoriaService $auditoria,
        private readonly ProcuraService $procura,
    ) {
    }

    /**
     * O que mostrar quando se lê um código, antes de emitir a senha.
     *
     * @param array<string, mixed> $dados `codigo` (digitado ou lido do QR) e `posto_id`
     * @return array<string, mixed> `accao`: checkin, forcar, atrasada, reimprimir ou null
     */
    public function consultar(array $dados, Ambito $ambito): array
    {
        $posto = $this->posto($dados, $ambito);
        $m = $this->marcacao($dados);
        [$situacao, $accao, $variaveis] = $this->situacao($m, $posto);
        $resposta = [
            'codigo' => $m['codigo'],
            'situacao' => $situacao,
            'accao' => $accao,
            'mensagem' => t("checkin.{$situacao}", $variaveis),
            'servico' => Formatos::consulta($m),
            'data' => $m['data'],
            'hora' => substr($m['hora'], 0, 5),
        ];

        // Os dados da pessoa só interessam ao posto onde ela vai ser atendida.
        return $situacao === 'outro_posto' ? $resposta : $resposta + [
            'nome' => $m['nome_snapshot'],
            'documento' => $m['documento_snapshot'],
            'responsavel' => $m['responsavel'],
            'observacoes' => de_saude($m['posto_tipo']) ? null : $m['observacoes'],
            'observacoes_de' => de_saude($m['posto_tipo']) && $m['observacoes'] !== null && !$ambito->global() ? (int) $m['id'] : null, // RF-80
        ];
    }

    /**
     * Check-in: a marcação entra na fila. Ler o mesmo código outra vez devolve a mesma senha, para voltar a imprimir.
     *
     * @param array<string, mixed> $dados `codigo`, `posto_id`, `forcar` (chegou antes da hora) e `prioritario`
     * @param array<string, mixed> $mais colunas da senha, quando vem do aparelho
     * @return array<string, mixed> o talão
     */
    public function checkin(array $dados, Ambito $ambito, array $mais = []): array
    {
        $posto = $this->posto($dados, $ambito);
        $utente = (int) $this->marcacao($dados)['utente_id'];
        $id = $this->db->transaccao(function () use ($dados, $posto, $utente, $mais): int {
            $this->marcacoes->trancarUtente($utente);
            $m = $this->marcacao($dados);
            [$situacao, $accao, $variaveis] = $this->situacao($m, $posto);
            if ($accao === 'reimprimir') {
                return (int) ($this->fila->daMarcacao((int) $m['id'])['id'] ?? 0);
            }
            $forcar = $accao === 'forcar' && marcado($dados['forcar'] ?? null);
            if ($accao !== 'checkin' && !$forcar) {
                throw new ErroDominio('CHECKIN_RECUSADO', t("checkin.{$situacao}", $variaveis), 409, ['situacao' => $situacao, 'accao' => $accao]);
            }
            if (!$this->marcacoes->passar((int) $m['id'], EstadoMarcacao::Confirmada, EstadoMarcacao::EmFila, ['checkin_em' => date('Y-m-d H:i:s')])) {
                throw new ErroDominio('ESTADO_INVALIDO', t('fila.mudou'));
            }
            // Quem chega depois da hora perde o lugar que ela lhe dava, mas continua a ser marcado (RN-06).
            $hora = self::hora($m)->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s');
            $senha = $this->emitir($posto, (int) $m['servico_id'], 'MARCACAO', marcado($dados['prioritario'] ?? null), max($hora, date('Y-m-d H:i:s')), $mais + ['marcacao_id' => (int) $m['id']]);
            $this->auditoria->registar('fila.checkin', 'marcacoes', (int) $m['id'], null, ['senha' => $senha, 'forcado' => $forcar]);

            return $senha;
        }, 3);

        return $this->talao($id);
    }

    /**
     * Senha para quem não tem marcação ou, com `codigo`, para quem chegou depois da tolerância: fica prioritário e não gasta a quota.
     *
     * @param array<string, mixed> $dados
     * @param array<string, mixed> $mais colunas da senha, quando vem do aparelho
     * @return array<string, mixed> o talão
     */
    public function presencial(array $dados, Ambito $ambito, array $mais = []): array
    {
        $posto = $this->posto($dados, $ambito);
        if (texto_ou_nulo($dados['codigo'] ?? null) !== null) {
            return $this->talao($this->atrasada($dados, $posto));
        }

        $limpos = $this->validator->validar($dados, ['servico_id' => 'obrigatorio|inteiro', 'nome' => 'texto|max:150']);
        $servico = (int) $limpos['servico_id'];
        $emitir = fn (): int => $this->db->transaccao(function () use ($posto, $servico, $limpos, $dados, $mais): int {
            $this->disponibilidade->contexto((int) $posto['id'], $servico); // 404 se o posto não prestar este serviço
            $id = $this->emitir($posto, $servico, 'WALKIN', marcado($dados['prioritario'] ?? null), date('Y-m-d H:i:s'), $mais + ['nome_walkin' => $limpos['nome']]);
            // Conta depois de emitir: a letra já está trancada, e outra recepção espera pela sua vez.
            $quota = $this->gerador->quotaPresencial((int) $posto['id'], FilaRepository::hoje($posto))[$servico] ?? 0;
            if (($this->fila->presenciaisDadas((int) $posto['id'], FilaRepository::hoje($posto))[$servico] ?? 0) > $quota) {
                $proxima = $this->proximaVaga((int) $posto['id'], $servico);
                throw new ErroDominio('QUOTA_ESGOTADA', $proxima === null
                    ? t('fila.sem_senhas')
                    : t('fila.sem_senhas_marque', ['quando' => Formatos::dia($proxima['data']) . ", {$proxima['hora']}"]), 409, ['proxima_vaga' => $proxima]);
            }
            $this->auditoria->registar('fila.senha_presencial', 'senhas', $id, null, ['servico_id' => $servico]);

            return $id;
        }, 3);
        try {
            return $this->talao($emitir());
        } catch (ErroDominio $erro) {
            if ($erro->codigo === 'QUOTA_ESGOTADA') {
                $this->procura->semQuota((int) $posto['id'], $servico); // já fora da transacção que foi desfeita
            }
            throw $erro;
        }
    }

    /**
     * O que a recepção vê ao vivo: quem espera, quem ainda há-de chegar hoje e as senhas que restam.
     *
     * @return array{espera: list<array<string, mixed>>, chegadas: list<array<string, mixed>>, servicos: list<array<string, mixed>>}
     */
    public function recepcao(int $id, Ambito $ambito): array
    {
        $posto = $this->posto(['posto_id' => $id], $ambito);

        return [
            'espera' => array_map(static fn (array $s): array => [
                'id' => (int) $s['id'],
                'numero' => $s['numero'],
                'nome' => $s['nome'],
                'servico' => Formatos::consulta($s),
                'hora' => $s['tipo'] === 'MARCACAO' ? $s['hora_marcada'] : null,
                'prioritario' => (int) $s['prioritario'] === 1,
                'pede_prioridade' => (int) $s['prioridade_pedida'] === 1,
                'desde' => (int) strtotime($s['emitida_em']),
            ], $this->fila->espera($posto, $this->fila->servicosDoPosto($id))),
            'chegadas' => array_map(static fn (array $m): array => [
                'codigo' => $m['codigo'],
                'nome' => $m['nome'],
                'documento' => Formatos::documentoOculto((string) $m['documento']),
                'servico' => Formatos::consulta($m),
                'hora' => $m['hora'],
                'faltou' => $m['estado'] === EstadoMarcacao::Faltou->value,
            ], $this->fila->porChegar($id, FilaRepository::hoje($posto))),
            'servicos' => $this->servicosPresenciais($id, $ambito),
        ];
    }

    /** Dá ou tira a prioridade a quem está à espera, e responde ao que foi pedido no aparelho (RN-20). */
    public function prioridade(int $id, bool $prioritario, Ambito $ambito): void
    {
        $this->db->transaccao(function () use ($id, $prioritario, $ambito): void {
            $senha = $this->daRecepcao($id, $ambito);
            $dados = ['prioritario' => (int) $prioritario, 'prioridade_pedida' => 0];
            if ((int) $senha['prioritario'] === $dados['prioritario'] && (int) $senha['prioridade_pedida'] === 0) {
                return;
            }
            if (!$this->fila->passar($id, 'EM_ESPERA', $dados)) {
                throw new ErroDominio('ESTADO_INVALIDO', t('fila.mudou'));
            }
            $this->auditoria->registar('fila.prioridade', 'senhas', $id, ['prioritario' => (int) $senha['prioritario']], $dados);
        });
    }

    /** O talão de uma senha já dada, para o voltar a imprimir. @return array<string, mixed> */
    public function segundaVia(int $id, Ambito $ambito): array
    {
        return $this->talao((int) $this->daRecepcao($id, $ambito)['id']);
    }

    /** @return array<string, mixed> senha de hoje de um posto da pessoa */
    private function daRecepcao(int $id, Ambito $ambito): array
    {
        $senha = $this->fila->senha($id);

        return $senha !== null && $ambito->permite((int) $senha['posto_id']) && $senha['data'] === FilaRepository::hoje($senha) ? $senha : throw new NaoEncontrado();
    }

    /** @return list<array{id: int, nome: string, restantes: int, espera: int}> serviços que aceitam pessoas sem marcação */
    public function servicosPresenciais(int $posto, Ambito $ambito): array
    {
        $posto = $this->posto(['posto_id' => $posto], $ambito);
        $dia = FilaRepository::hoje($posto);
        $quotas = $this->gerador->quotaPresencial((int) $posto['id'], $dia);
        $dadas = $this->fila->presenciaisDadas((int) $posto['id'], $dia);
        $espera = array_count_values(array_map(intval(...), array_column($this->fila->espera($posto, $this->fila->servicosDoPosto((int) $posto['id'])), 'servico_id')));
        $lista = [];
        foreach ($this->db->linhas(
            'SELECT s.id, s.nome FROM posto_servicos ps JOIN servicos s ON s.id = ps.servico_id
              WHERE ps.posto_id = ? AND ps.activo = 1 AND s.activo = 1 AND s.permite_walkin = 1 ORDER BY s.nome',
            [$posto['id']],
        ) as $s) {
            $id = (int) $s['id'];
            $lista[] = ['id' => $id, 'nome' => $s['nome'], 'restantes' => max(0, ($quotas[$id] ?? 0) - ($dadas[$id] ?? 0)), 'espera' => $espera[$id] ?? 0];
        }

        return $lista;
    }

    /**
     * Emite uma senha nova. Tem de correr dentro de uma transacção.
     *
     * @param array<string, mixed> $posto
     * @param array<string, mixed> $mais
     */
    public function emitir(array $posto, int $servico, string $tipo, bool $prioritario, string $ordem, array $mais = []): int
    {
        $data = FilaRepository::hoje($posto);
        $letra = (string) $this->db->valor('SELECT letra_senha FROM servicos WHERE id = ?', [$servico]);
        $n = $this->fila->proximoNumero((int) $posto['id'], $data, $letra);

        return $this->db->inserir('senhas', $mais + [
            'posto_id' => $posto['id'], 'servico_id' => $servico, 'data' => $data, 'numero' => $letra . sprintf('%03d', $n), 'token' => bin2hex(random_bytes(16)),
            'sequencia' => $n, 'tipo' => $tipo, 'prioritario' => (int) $prioritario, 'emitida_em' => date('Y-m-d H:i:s'), 'ordem_em' => $ordem,
        ]);
    }

    /**
     * Lugar na fila do serviço e tempo provável, para o talão e para quem acompanha no telemóvel.
     *
     * @param array<string, mixed> $senha
     * @return array{a_frente: int, minutos: ?int} `minutos` é null sem nenhum balcão aberto
     */
    public function lugar(array $senha): array
    {
        $posto = $this->fila->posto((int) $senha['posto_id']);
        $espera = $posto === null ? [] : $this->fila->espera($posto, [(int) $senha['servico_id']]);
        $medico = $senha['profissional_id'] === null ? null : (int) $senha['profissional_id'];
        $aberto = $medico === null ? null : $this->fila->medicoAberto($medico, (int) $senha['posto_id']);
        if ($aberto !== null) {
            // Só o seu médico o chama: quem espera por outro não está à frente.
            $espera = array_filter($espera, static fn (array $s): bool => $s['profissional_id'] === null || (int) $s['profissional_id'] === $medico);
        }
        $aFrente = (int) array_search((int) $senha['id'], array_map(intval(...), array_values(array_column($espera, 'id'))), true);
        $balcoes = $aberto === null ? $this->fila->balcoesAbertos((int) $senha['posto_id'], (int) $senha['servico_id']) : (int) $aberto;

        return ['a_frente' => $aFrente, 'minutos' => $balcoes === 0 ? null : (int) ceil($aFrente * (int) $senha['duracao_min'] / $balcoes)];
    }

    /** @return array<string, mixed> */
    private function talao(int $id): array
    {
        $senha = $this->fila->senha($id) ?? throw new NaoEncontrado();
        $url = $this->config->get('app.url') . "/fila/{$senha['token']}";

        return [
            'id' => $id,
            'numero' => $senha['numero'],
            'servico' => $senha['servico'],
            'posto' => $senha['posto'],
            'prioritario' => (int) $senha['prioritario'] === 1,
            'pede_prioridade' => (int) $senha['prioridade_pedida'] === 1,
            'emitida' => (new DateTimeImmutable($senha['emitida_em']))->setTimezone(new DateTimeZone($senha['fuso_horario']))->format('d/m/Y H:i'),
            'url' => $url,
            'qr' => (new SvgWriter())->write(new QrCode($url, size: 160, margin: 4))->getDataUri(),
        ] + $this->lugar($senha);
    }

    /**
     * @param array<string, mixed> $dados
     * @param array<string, mixed> $posto
     */
    private function atrasada(array $dados, array $posto): int
    {
        $utente = (int) $this->marcacao($dados)['utente_id'];

        return $this->db->transaccao(function () use ($dados, $posto, $utente): int {
            $this->marcacoes->trancarUtente($utente);
            $m = $this->marcacao($dados);
            [$situacao, $accao, $variaveis] = $this->situacao($m, $posto);
            if ($accao === 'reimprimir') {
                return (int) ($this->fila->daMarcacao((int) $m['id'])['id'] ?? 0);
            }
            if ($accao !== 'atrasada') {
                throw new ErroDominio('CHECKIN_RECUSADO', t("checkin.{$situacao}", $variaveis), 409, ['situacao' => $situacao, 'accao' => $accao]);
            }
            // A marcação continua a contar como falta. A ligação só serve para o nome e para não dar duas senhas.
            $id = $this->emitir($posto, (int) $m['servico_id'], 'WALKIN', true, date('Y-m-d H:i:s'), ['marcacao_id' => (int) $m['id']]);
            $this->auditoria->registar('fila.senha_atrasada', 'marcacoes', (int) $m['id'], null, ['senha' => $id]);

            return $id;
        }, 3);
    }

    /**
     * @param array<string, mixed> $m
     * @param array<string, mixed> $posto
     * @return array{string, ?string, array<string, string|int>} situação (chave de texto `checkin.*`), acção possível e variáveis do texto
     */
    private function situacao(array $m, array $posto): array
    {
        $marcada = self::hora($m);
        $agora = new DateTimeImmutable();
        $variaveis = ['posto' => $m['posto'], 'data' => Formatos::dia($m['data']), 'hora' => substr($m['hora'], 0, 5)];
        if ((int) $m['posto_id'] !== (int) $posto['id']) {
            return ['outro_posto', null, $variaveis];
        }
        if ($m['data'] !== FilaRepository::hoje($posto)) {
            return ['outro_dia', null, $variaveis];
        }
        if (($senha = $this->fila->daMarcacao((int) $m['id'])) !== null) {
            return ['ja_tem_senha', 'reimprimir', ['numero' => $senha['numero']]];
        }
        $estado = EstadoMarcacao::from($m['estado']);
        $tolerancia = $this->parametros->inteiro('tolerancia_atraso_min', (int) $posto['id']);
        if ($estado === EstadoMarcacao::Faltou || ($estado === EstadoMarcacao::Confirmada && $agora > $marcada->modify("+{$tolerancia} minutes"))) {
            return ['atrasada', 'atrasada', $variaveis + ['minutos' => $tolerancia]];
        }
        if ($estado !== EstadoMarcacao::Confirmada) {
            return ['estado', null, ['estado' => t("estado.{$estado->value}")]];
        }
        $desde = $marcada->modify('-' . $this->parametros->inteiro('checkin_antecedencia_min', (int) $posto['id']) . ' minutes');
        if ($agora < $desde) {
            return ['cedo', 'forcar', ['hora' => $variaveis['hora'], 'desde' => $desde->format('H:i')]];
        }

        return [$agora > $marcada ? 'dentro_da_tolerancia' : 'a_horas', 'checkin', $variaveis];
    }

    /** @param array<string, mixed> $m */
    private static function hora(array $m): DateTimeImmutable
    {
        return new DateTimeImmutable("{$m['data']} {$m['hora']}", new DateTimeZone($m['fuso_horario']));
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function marcacao(array $dados): array
    {
        $texto = (string) $this->validator->validar($dados, ['codigo' => 'obrigatorio|texto|max:60'])['codigo'];
        // Os leitores de QR escrevem como um teclado: com outro idioma no Windows, o hífen e as maiúsculas podem vir trocados.
        $texto = (string) preg_replace('/[^A-Za-z0-9.]+/', '-', $texto);
        [$codigo, $assinatura] = array_pad(explode('.', $texto, 2), 2, null);
        $codigo = strtoupper(trim($codigo, '-'));
        $m = $this->marcacoes->porCodigo($codigo);
        if ($m === null || ($assinatura !== null && !hash_equals(strtolower($this->comprovativo->conteudoQr($codigo)), strtolower("{$codigo}.{$assinatura}")))) {
            throw new ErroDominio('CODIGO_DESCONHECIDO', t('checkin.desconhecido'), 404);
        }

        return $m;
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function posto(array $dados, Ambito $ambito): array
    {
        $id = (int) $this->validator->validar($dados, ['posto_id' => 'obrigatorio|inteiro'])['posto_id'];

        return ($ambito->permite($id) ? $this->fila->posto($id) : null) ?? throw new NaoEncontrado();
    }

    /** @return array{data: string, hora: string}|null */
    private function proximaVaga(int $posto, int $servico): ?array
    {
        $vaga = $this->disponibilidade->vagasProximas($this->disponibilidade->contexto($posto, $servico), date('Y-m-d H:i:s'))[0] ?? null;

        return $vaga === null ? null : ['data' => $vaga['data'], 'hora' => $vaga['hora']];
    }
}
