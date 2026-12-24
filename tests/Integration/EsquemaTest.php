<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Core\Migrator;
use App\Shared\SemanaIso;
use DateTimeImmutable;
use PDOException;

/** Garantias que a própria base de dados tem de dar, mesmo que a aplicação falhe. */
final class EsquemaTest extends CasoComBase
{
    public function testNaoHaMigracoesPendentesDepoisDeMigrar(): void
    {
        self::assertSame([], App::contentor()->get(Migrator::class)->pendentes());
    }

    public function testRn01SegundaMarcacaoDoMesmoServicoNaMesmaSemanaERecusada(): void
    {
        $utente = $this->criarUtente();
        $this->marcar($utente, 1, 1, '2026-12-15', 1);
        $this->assertChaveDuplicada(fn () => $this->marcar($utente, 1, 1, '2026-12-18', 1));
    }

    public function testRn01ValeTambemNoutroPosto(): void
    {
        $utente = $this->criarUtente();
        $this->marcar($utente, 1, 1, '2026-12-15', 1);
        $this->assertChaveDuplicada(fn () => $this->marcar($utente, 2, 1, '2026-12-16', 1));
    }

    public function testRn01CanceladasOutroServicoEOutraSemanaNaoBloqueiam(): void
    {
        $utente = $this->criarUtente();
        $this->marcar($utente, 1, 1, '2026-12-14', null, 'CANCELADA');
        $this->marcar($utente, 1, 1, '2026-12-15', null, 'CANCELADA');
        $this->marcar($utente, 1, 1, '2026-12-16', 1);
        $this->marcar($utente, 1, 2, '2026-12-16', 1);
        $this->marcar($utente, 1, 1, '2026-12-21', 1);

        self::assertSame(5, (int) $this->db->valor('SELECT COUNT(*) FROM marcacoes'));
    }

    public function testRn08OcupadasNuncaPassaDaCapacidade(): void
    {
        $vaga = $this->criarVaga(1, 1, '2026-12-15');
        $this->db->executar('UPDATE vagas SET ocupadas = 2 WHERE id = ?', [$vaga]);

        $this->expectException(PDOException::class);
        $this->db->executar('UPDATE vagas SET ocupadas = 3 WHERE id = ?', [$vaga]);
    }

    public function testFeriadoNacionalNaoSeRepeteMasPodeHaverUmProvincial(): void
    {
        $this->db->executar("INSERT INTO feriados (data, nome, provincia) VALUES ('2030-06-01', 'Local', 'Luanda')");
        $this->db->executar("INSERT INTO feriados (data, nome) VALUES ('2030-06-01', 'Nacional')");
        $this->assertChaveDuplicada(
            fn () => $this->db->executar("INSERT INTO feriados (data, nome) VALUES ('2030-06-01', 'Repetido')"),
        );
    }

    public function testSemanaIsoDoPhpEIgualADoMysql(): void
    {
        foreach (['2026-12-20', '2026-12-21', '2026-12-31', '2027-01-02', '2027-01-04', '2024-12-30'] as $data) {
            self::assertSame(
                (int) $this->db->valor('SELECT YEARWEEK(?, 3)', [$data]),
                SemanaIso::chave(new DateTimeImmutable($data)),
                $data,
            );
        }
    }

    public function testMysqlEPhpTemAMesmaHora(): void
    {
        $mysql = new DateTimeImmutable((string) $this->db->valor('SELECT NOW()'));
        self::assertLessThan(5, abs($mysql->getTimestamp() - time()));
    }

    private function assertChaveDuplicada(callable $accao): void
    {
        try {
            $accao();
        } catch (PDOException $erro) {
            self::assertSame(1062, $erro->errorInfo[1] ?? null, $erro->getMessage());

            return;
        }
        self::fail('A base de dados aceitou uma linha repetida.');
    }

    private function criarUtente(): int
    {
        $this->db->executar(
            "INSERT INTO utentes (nome_completo, tipo_documento_id, numero_documento, data_nascimento, email, telemovel, senha_hash, aceitou_termos_em)
             VALUES ('Utente de Teste', 1, '000000000LA000', '1990-01-01', 'utente@siga.test', '+244900000000', 'x', NOW())",
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    private function criarVaga(int $posto, int $servico, string $data): int
    {
        $this->db->executar(
            "INSERT INTO vagas (posto_id, servico_id, data, hora_inicio, hora_fim, capacidade) VALUES (?, ?, ?, '09:00', '09:15', 2)",
            [$posto, $servico, $data],
        );

        return (int) $this->db->pdo()->lastInsertId();
    }

    private function marcar(int $utente, int $posto, int $servico, string $data, ?int $ordem, string $estado = 'CONFIRMADA'): void
    {
        $this->db->executar(
            "INSERT INTO marcacoes (codigo, utente_id, posto_id, servico_id, vaga_id, data, hora, ano_semana, ordem_semanal, estado, nome_snapshot, documento_snapshot)
             VALUES (?, ?, ?, ?, ?, ?, '09:00', ?, ?, ?, 'Utente de Teste', 'x')",
            [bin2hex(random_bytes(6)), $utente, $posto, $servico, $this->criarVaga($posto, $servico, $data), $data,
                SemanaIso::chave(new DateTimeImmutable($data)), $ordem, $estado],
        );
    }
}
