<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Shared\SemanaIso;
use DateTimeImmutable;

/** Um posto pequeno: todos os dias das 08:00 às 10:00, um serviço de 15 minutos e dois balcões. */
trait ConfiguraPosto
{
    protected int $posto;
    protected int $servico;
    /** @var list<int> */
    protected array $balcoes;

    protected function configurarPosto(string $tipo = 'publico'): void
    {
        $entidade = $this->db->inserir('entidades', ['nome' => 'Entidade de teste']);
        $categoria = $this->db->inserir('categorias_servico', ['nome' => 'Categoria de teste', 'tipo' => $tipo]);
        $this->posto = $this->db->inserir('postos', ['entidade_id' => $entidade, 'codigo' => 'TST01', 'nome' => 'Posto de teste', 'tipo' => $tipo,
            'provincia' => 'Luanda', 'municipio' => 'Kilamba', 'morada' => 'Rua 1']);
        $this->servico = $this->db->inserir('servicos', ['categoria_id' => $categoria, 'codigo' => 'SRV-T', 'letra_senha' => 'Z',
            'nome' => 'Serviço de teste', 'duracao_min' => 15, 'limite_semanal' => 1]);
        $this->db->inserir('posto_servicos', ['posto_id' => $this->posto, 'servico_id' => $this->servico, 'quota_walkin_pct' => 0]);
        for ($dia = 1; $dia <= 7; $dia++) {
            $this->db->inserir('horarios_posto', ['posto_id' => $this->posto, 'dia_semana' => $dia, 'hora_inicio' => '08:00', 'hora_fim' => '10:00']);
        }
        $this->balcoes = [];
        foreach (['1', '2'] as $numero) {
            $this->balcoes[] = $id = $this->db->inserir('balcoes', ['posto_id' => $this->posto, 'numero' => $numero]);
            $this->db->inserir('balcao_servicos', ['balcao_id' => $id, 'servico_id' => $this->servico]);
        }
        // Um feriado verdadeiro dentro dos próximos dias mudaria os resultados conforme o dia em que os testes correm.
        $this->db->executar('DELETE FROM feriados WHERE data BETWEEN CURDATE() AND CURDATE() + INTERVAL 100 DAY');
    }

    /** Marca directamente na base, sem passar pelas regras. */
    protected function marcar(int $utente, string $data, string $hora, string $estado = 'CONFIRMADA'): int
    {
        $vaga = (int) $this->db->valor('SELECT id FROM vagas WHERE posto_id = ? AND servico_id = ? AND data = ? AND hora_inicio = ?', [$this->posto, $this->servico, $data, $hora]);
        $ocupa = !in_array($estado, ['CANCELADA', 'EXPIRADA'], true);
        $this->db->executar('UPDATE vagas SET ocupadas = ocupadas + ? WHERE id = ?', [(int) $ocupa, $vaga]);

        return $this->db->inserir('marcacoes', ['codigo' => 'T-' . bin2hex(random_bytes(4)), 'utente_id' => $utente, 'posto_id' => $this->posto,
            'servico_id' => $this->servico, 'vaga_id' => $vaga, 'data' => $data, 'hora' => $hora, 'ano_semana' => SemanaIso::chave(new DateTimeImmutable($data)),
            'estado' => $estado, 'nome_snapshot' => 'Teste', 'documento_snapshot' => 'x']);
    }

    protected static function dia(int $daqui): string
    {
        // O sinal explícito é preciso: o PHP 8.2 lê "+-5 days" como mais cinco dias.
        return (new DateTimeImmutable(sprintf('today %+d days', $daqui)))->format('Y-m-d');
    }
}
