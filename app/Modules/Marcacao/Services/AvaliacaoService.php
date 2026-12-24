<?php

declare(strict_types=1);

namespace App\Modules\Marcacao\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\NaoEncontrado;

/** Avaliação do atendimento (RF-19): uma por marcação atendida, durante alguns dias. */
final class AvaliacaoService
{
    /** O fecho diário das métricas volta a contar os dias que ainda podem receber avaliações. */
    public const DIAS = 7;

    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly MarcacaoRepository $marcacoes,
        private readonly AvisosMarcacao $avisos,
    ) {
    }

    /** @param array<string, mixed> $marcacao @return array{nota: ?int, comentario: ?string, pode: bool} */
    public function da(array $marcacao): array
    {
        $dada = $this->db->linha('SELECT nota, comentario FROM avaliacoes WHERE marcacao_id = ?', [$marcacao['id']]);

        return ['nota' => $dada === null ? null : (int) $dada['nota'], 'comentario' => $dada['comentario'] ?? null, 'pode' => $dada === null && self::aberta($marcacao)];
    }

    /** @param array<string, mixed> $dados `nota` e `comentario` */
    public function avaliar(int $utente, int $id, array $dados): void
    {
        $marcacao = $this->marcacoes->doUtente($id, $utente) ?? throw new NaoEncontrado();
        $limpos = $this->validator->validar($dados, ['nota' => 'obrigatorio|inteiro|entre:1,5', 'comentario' => 'texto|max:500']);
        if (!self::aberta($marcacao)) {
            throw new ErroDominio('AVALIACAO_FECHADA', t('avaliacao.fechada'));
        }
        // Dois cliques ao mesmo tempo: o índice único só deixa passar um.
        if ($this->db->executar('INSERT IGNORE INTO avaliacoes (marcacao_id, nota, comentario) VALUES (?, ?, ?)', [$id, (int) $limpos['nota'], $limpos['comentario']])->rowCount() !== 1) {
            throw new ErroDominio('JA_AVALIADA', t('avaliacao.ja_avaliada'));
        }
    }

    /** Uma hora depois do atendimento. @return int pedidos postos na fila */
    public function pedir(): int
    {
        $total = 0;
        foreach ($this->db->linhas("SELECT m.id, m.utente_id FROM marcacoes m JOIN senhas s ON s.marcacao_id = m.id JOIN utentes u ON u.id = m.utente_id AND u.estado = 'ACTIVO'
            WHERE m.estado IN ('CONCLUIDA', 'INCOMPLETA') AND m.data >= CURDATE() - INTERVAL 2 DAY AND s.fim_atendimento_em BETWEEN NOW() - INTERVAL 1 DAY AND NOW() - INTERVAL 1 HOUR
              AND NOT EXISTS (SELECT 1 FROM avaliacoes a WHERE a.marcacao_id = m.id) AND NOT EXISTS (SELECT 1 FROM notificacoes n WHERE n.chave_unica = CONCAT('avaliacao:', m.id, ':EMAIL'))") as $m) {
            $conta = $this->db->linha('SELECT id, nome_completo, email, telemovel FROM utentes WHERE id = ?', [$m['utente_id']]);
            $marcacao = $this->marcacoes->porId((int) $m['id']);
            if ($conta !== null && $marcacao !== null) {
                $this->avisos->enviar('avaliacao_pedido', $conta, $marcacao, ['dias' => (string) self::DIAS], unico: "avaliacao:{$m['id']}");
                $total++;
            }
        }

        return $total;
    }

    /** @param array<string, mixed> $marcacao */
    private static function aberta(array $marcacao): bool
    {
        return in_array($marcacao['estado'], ['CONCLUIDA', 'INCOMPLETA'], true) && $marcacao['data'] >= date('Y-m-d', (int) strtotime('-' . self::DIAS . ' days'));
    }
}
