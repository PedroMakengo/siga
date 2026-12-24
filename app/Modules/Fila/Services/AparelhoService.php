<?php

declare(strict_types=1);

namespace App\Modules\Fila\Services;

use App\Core\Contexto;
use App\Core\Database;
use App\Core\Limitador;
use App\Modules\Fila\Repositories\FilaRepository;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;

/**
 * Aparelho de senhas à entrada do posto (RF-39, SDD 09 §9.5). A pessoa serve-se sozinha: não há login, só o token do endereço.
 * Nunca devolve dados pessoais, e o que precisa de decisão (chegou cedo ou tarde, prioridade) fica para a recepção.
 */
final class AparelhoService
{
    private const SEM_SINAL = 90; // segundos

    public function __construct(
        private readonly Database $db,
        private readonly FilaRepository $fila,
        private readonly SenhaService $senhas,
        private readonly PainelService $enderecos,
        private readonly Limitador $limitador,
        private readonly Contexto $contexto,
    ) {
    }

    /** @return array<string, mixed> o posto a que pertence o endereço */
    public function posto(string $codigo, mixed $token): array
    {
        $posto = $this->enderecos->posto($codigo, $token, 'aparelho');
        $this->contexto->actorTipo = 'SISTEMA'; // na auditoria não há uma pessoa por trás

        return $posto;
    }

    /** @param array<string, mixed> $posto @return array{servicos: list<array<string, mixed>>} */
    public function estado(array $posto): array
    {
        $this->db->executar('UPDATE postos SET aparelho_visto_em = NOW() WHERE id = ? AND (aparelho_visto_em IS NULL OR aparelho_visto_em < NOW() - INTERVAL 15 SECOND)', [$posto['id']]);

        return ['servicos' => $this->senhas->servicosPresenciais((int) $posto['id'], self::ambito($posto))];
    }

    /** @return string|null `ligado`, `sem_sinal` ou null se o posto não tiver aparelho */
    public function sinal(int $posto): ?string
    {
        $linha = $this->db->linha('SELECT aparelho_token_hash IS NOT NULL AS tem, aparelho_visto_em > NOW() - INTERVAL ' . self::SEM_SINAL . ' SECOND AS ligado FROM postos WHERE id = ?', [$posto]);

        return match (true) {
            $linha === null || (int) $linha['tem'] === 0 => null,
            (int) $linha['ligado'] === 1 => 'ligado',
            default => 'sem_sinal',
        };
    }

    /**
     * @param array<string, mixed> $posto
     * @return array{codigo: string, situacao: string, pode: bool, mensagem: string, servico: string, hora: string}
     */
    public function consultar(array $posto, mixed $codigo): array
    {
        $this->limitador->contar('aparelho-codigo', (string) $posto['id']);
        $codigo = $this->codigo($posto, $codigo);
        $m = $this->senhas->consultar(['codigo' => $codigo, 'posto_id' => (string) $posto['id']], self::ambito($posto));

        return [
            'codigo' => $codigo,
            'situacao' => $m['situacao'],
            'pode' => in_array($m['accao'], ['checkin', 'reimprimir'], true),
            // Quem chegou tarde lê o que tem de fazer, e não o que a recepção lê sobre ele.
            'mensagem' => $m['situacao'] === 'atrasada' ? t('aparelho.atrasada', ['hora' => $m['hora']]) : $m['mensagem'],
            'servico' => de_saude($posto['tipo']) ? t('aparelho.a_marcacao') : $m['servico'], // CA-C6: o ecrã está à vista de todos
            'hora' => $m['hora'],
        ];
    }

    /**
     * Senha para quem tem marcação (`codigo`) ou para quem não tem (`servico_id`).
     *
     * @param array<string, mixed> $posto
     * @param array<string, mixed> $dados
     * @return array<string, mixed> o talão
     */
    public function senha(array $posto, array $dados): array
    {
        $this->limitador->contar('aparelho-senha', (string) $posto['id']);
        $mais = ['origem' => 'APARELHO', 'prioridade_pedida' => (int) marcado($dados['prioridade'] ?? null)];
        $base = ['posto_id' => (string) $posto['id']];

        return texto_ou_nulo($dados['codigo'] ?? null) !== null
            ? $this->senhas->checkin($base + ['codigo' => $this->codigo($posto, $dados['codigo'])], self::ambito($posto), $mais)
            : $this->senhas->presencial($base + ['servico_id' => $dados['servico_id'] ?? null], self::ambito($posto), $mais);
    }

    /** Quem não tem o QR escreve só os últimos quatro caracteres: procuram-se nas marcações de hoje do posto. @param array<string, mixed> $posto */
    private function codigo(array $posto, mixed $texto): string
    {
        $texto = strtoupper((string) texto_ou_nulo($texto));
        if (preg_match('/^[0-9A-Z]{4}$/D', $texto) !== 1) {
            return $texto;
        }
        $codigos = array_column($this->db->linhas(
            "SELECT codigo FROM marcacoes WHERE posto_id = ? AND data = ? AND codigo LIKE ? AND estado <> 'RESERVADA' LIMIT 2",
            [$posto['id'], FilaRepository::hoje($posto), "%-{$texto}"],
        ), 'codigo');
        if (count($codigos) !== 1) {
            throw new ErroDominio('CODIGO_DESCONHECIDO', t($codigos === [] ? 'aparelho.desconhecido' : 'aparelho.repetido'), 409);
        }

        return $codigos[0];
    }

    /** @param array<string, mixed> $posto */
    private static function ambito(array $posto): Ambito
    {
        return Ambito::de(['ambito' => 'POSTO', 'postos' => [(int) $posto['id']]]);
    }
}
