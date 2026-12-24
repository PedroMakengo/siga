<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Services;

use App\Core\Config;
use App\Core\Database;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auth\Services\ContaService;
use App\Modules\Auth\Services\DependenteService;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\NaoEncontrado;
use RuntimeException;

/**
 * Marcação feita por um funcionário em nome de um utente (RF-62). `$actor` é o funcionário com sessão iniciada.
 *
 * Quem marca pode nunca ter ido ao posto, por isso procura-se em todas as contas, mas só pelo documento completo.
 * A página seguinte recebe uma referência assinada em vez do id, para ninguém percorrer as contas mudando o endereço.
 */
final class MarcacaoNoPostoService
{
    public const ORIGENS = ['BALCAO', 'TELEFONE'];

    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly ContaService $contas,
        private readonly MarcacaoRepository $marcacoes,
        private readonly MarcacaoService $servico,
        private readonly AgendaService $agenda,
        private readonly FilaRepository $fila,
        private readonly AuditoriaService $auditoria,
        private readonly DependenteService $dependentes,
    ) {
    }

    /**
     * @param array<string, mixed> $dados tipo_documento_id, numero_documento
     * @param array<string, mixed> $actor
     * @return string|null a referência do utente, ou null se não tiver conta
     */
    public function identificar(array $dados, array $actor): ?string
    {
        $utente = $this->contas->porDocumento($dados);
        if ($utente === null) {
            return null;
        }
        if ($utente['estado'] !== 'ACTIVO') {
            throw new ErroDominio('CONTA_BLOQUEADA', t('nova.bloqueada'));
        }
        $this->auditoria->registar('utente.identificado', 'utentes', (int) $utente['id']);

        return $this->referencia((int) $utente['id'], $actor);
    }

    /** @param array<string, mixed> $dados @param array<string, mixed> $actor */
    public function criarConta(array $dados, array $actor): string
    {
        return $this->referencia($this->contas->criarNoPosto($dados), $actor);
    }

    /** @param array<string, mixed> $dados `email` @param array<string, mixed> $actor */
    public function acrescentarEmail(string $referencia, array $dados, array $actor): void
    {
        $this->contas->acrescentarEmail((int) $this->utente($referencia, $actor)['id'], $dados);
    }

    /** @param array<string, mixed> $actor @return array<string, mixed> */
    public function utente(string $referencia, array $actor): array
    {
        $id = (int) explode('-', $referencia)[0];
        if (!hash_equals($this->referencia($id, $actor), $referencia)) {
            throw new NaoEncontrado();
        }

        return $this->db->linha("SELECT id, nome_completo, numero_documento, email, telemovel, suspenso_ate, consentiu_saude_em FROM utentes WHERE id = ? AND estado = 'ACTIVO'", [$id]) ?? throw new NaoEncontrado();
    }

    /** RF-82: quem telefona pode querer marcar para um filho. @param array<string, mixed> $dados @param array<string, mixed> $actor */
    public function criarDependente(string $referencia, array $dados, array $actor): int
    {
        return $this->dependentes->criar((int) $this->utente($referencia, $actor)['id'], $dados);
    }

    /** O funcionário tem de trabalhar no posto e poder ver o serviço. @param array<string, mixed> $actor */
    public function exigirAcesso(int $posto, int $servico, array $actor): void
    {
        $servicos = $this->agenda->servicos($actor);
        if (!Ambito::de($actor)->permite($posto) || $this->fila->posto($posto) === null || ($servicos !== null && !in_array($servico, $servicos, true))) {
            throw new NaoEncontrado();
        }
    }

    /** @param array<string, mixed> $actor @param 'BALCAO'|'TELEFONE' $origem @return int id da marcação */
    public function marcar(string $referencia, int $vaga, string $origem, ?string $observacoes, string $chave, array $actor, ?int $dependente = null, bool $consente = false): int
    {
        $utente = (int) $this->utente($referencia, $actor)['id'];
        $escolhida = $this->marcacoes->vaga($vaga) ?? throw new ErroDominio('VAGA_ESGOTADA', t('marcacao.vaga_esgotada'));
        $this->exigirAcesso((int) $escolhida['posto_id'], (int) $escolhida['servico_id'], $actor);

        return $this->servico->marcarNoPosto($utente, $vaga, (int) $actor['id'], $origem, $observacoes, $chave, $dependente, $consente);
    }

    /** Só serve a este funcionário e neste dia. @param array<string, mixed> $actor */
    private function referencia(int $utente, array $actor): string
    {
        $chave = (string) $this->config->get('app.chave');
        if ($chave === '') {
            throw new RuntimeException('Falta APP_CHAVE no .env.');
        }

        // Com um ponto, "9.9e88…" seria lido como um número em notação científica.
        return "{$utente}-" . substr(hash_hmac('sha256', "nova-marcacao|{$utente}|{$actor['id']}|" . date('Y-m-d'), $chave), 0, 32);
    }
}
