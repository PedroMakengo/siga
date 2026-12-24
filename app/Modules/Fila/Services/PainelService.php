<?php

declare(strict_types=1);

namespace App\Modules\Fila\Services;

use App\Core\Database;
use App\Modules\Admin\Services\PostoService;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Shared\Ambito;
use App\Shared\Exceptions\NaoEncontrado;

/** Painel de chamada para a TV e página para acompanhar a senha (RF-37, SDD 09 §9.3). Nunca devolvem dados pessoais. Gere também o endereço do aparelho de senhas. */
final class PainelService
{
    private const CHAMADAS = 7; // a que está em destaque e as seis anteriores

    public function __construct(
        private readonly Database $db,
        private readonly FilaRepository $fila,
        private readonly SenhaService $senhas,
        private readonly PostoService $postos,
        private readonly AuditoriaService $auditoria,
    ) {
    }

    /**
     * @param 'painel'|'aparelho' $ecra
     * @return string o endereço do ecrã. Só é mostrado agora; o anterior deixa de funcionar
     */
    public function gerar(int $posto, Ambito $ambito, string $ecra = 'painel'): string
    {
        $dados = $this->postos->obter($posto, $ambito);
        $token = bin2hex(random_bytes(20));
        $this->db->transaccao(function () use ($posto, $token, $ecra): void {
            $this->db->actualizar('postos', $posto, ["{$ecra}_token_hash" => hash('sha256', $token)]);
            $this->auditoria->registar("{$ecra}.endereco_gerado", 'postos', $posto);
        });

        return "{$ecra}/{$dados['codigo']}?token={$token}";
    }

    /** @param 'painel'|'aparelho' $ecra */
    public function revogar(int $posto, Ambito $ambito, string $ecra = 'painel'): void
    {
        $this->postos->obter($posto, $ambito);
        $this->db->transaccao(function () use ($posto, $ecra): void {
            $this->db->actualizar('postos', $posto, ["{$ecra}_token_hash" => null]);
            $this->auditoria->registar("{$ecra}.endereco_revogado", 'postos', $posto);
        });
    }

    /** @param 'painel'|'aparelho' $ecra */
    public function temEndereco(int $posto, string $ecra = 'painel'): bool
    {
        return $this->db->valor("SELECT {$ecra}_token_hash IS NOT NULL FROM postos WHERE id = ?", [$posto]) == 1;
    }

    /** @param 'painel'|'aparelho' $ecra @return array<string, mixed> */
    public function posto(string $codigo, mixed $token, string $ecra = 'painel'): array
    {
        $posto = $this->db->linha("SELECT id, codigo, nome, tipo, fuso_horario, {$ecra}_token_hash AS token_hash FROM postos WHERE codigo = ? AND activo = 1", [strtoupper($codigo)]);
        if ($posto === null || $posto['token_hash'] === null || !is_string($token) || !hash_equals($posto['token_hash'], hash('sha256', $token))) {
            throw new NaoEncontrado();
        }
        usar_palavras($posto['tipo']);

        return $posto;
    }

    /**
     * @param array<string, mixed> $posto
     * @return array{chamadas: list<array{chave: string, numero: string, balcao: string, activa: bool}>}
     */
    public function estado(array $posto): array
    {
        return ['chamadas' => array_map(static fn (array $s): array => [
            'chave' => "{$s['id']}-{$s['n_chamadas']}", // muda a cada nova chamada, para o painel voltar a tocar
            'numero' => $s['numero'],
            'balcao' => $s['balcao'],
            'activa' => $s['estado'] === 'CHAMADA', // só estas ficam em destaque
        ], $this->db->linhas(
            "SELECT s.id, s.numero, s.n_chamadas, s.estado, b.numero AS balcao FROM senhas s JOIN balcoes b ON b.id = s.balcao_id
              WHERE s.posto_id = ? AND s.data = ? AND s.ultima_chamada_em IS NOT NULL ORDER BY s.estado = 'CHAMADA' DESC, s.ultima_chamada_em DESC, s.id DESC LIMIT " . self::CHAMADAS,
            [$posto['id'], FilaRepository::hoje($posto)],
        ))];
    }

    /** @return array<string, mixed> */
    public function acompanhar(string $token): array
    {
        $senha = $this->fila->porToken($token) ?? throw new NaoEncontrado();
        // Se foi transferida, segue a senha nova sem a pessoa ter de ler outro código.
        while ($senha['estado'] === 'TRANSFERIDA' && ($nova = $this->db->valor('SELECT id FROM senhas WHERE transferida_de = ?', [$senha['id']])) !== false) {
            $senha = $this->fila->senha((int) $nova) ?? throw new NaoEncontrado();
        }
        $espera = $senha['estado'] === 'EM_ESPERA' && $senha['data'] === FilaRepository::hoje($senha);

        return ['numero' => $senha['numero'], 'servico' => de_saude($senha['posto_tipo']) ? null : $senha['servico'], 'posto' => $senha['posto'], 'estado' => $senha['estado'], 'balcao' => $senha['balcao']]
            + ($espera ? $this->senhas->lugar($senha) : ['a_frente' => null, 'minutos' => null]);
    }
}
