<?php

declare(strict_types=1);

namespace Tests\Integration;

final class SeedsTest extends CasoComBase
{
    public function testRepetirOsSeedsNaoDuplicaNemRepoeAlteracoes(): void
    {
        $this->db->executar("UPDATE parametros SET valor = '48' WHERE chave = 'antecedencia_min_horas'");
        $this->db->executar("DELETE pp FROM perfil_permissoes pp JOIN perfis p ON p.id = pp.perfil_id WHERE p.nome = 'Atendente'");
        $antes = $this->contagens();

        foreach (['base', 'demo'] as $seed) {
            (require dirname(__DIR__, 2) . "/database/seeds/{$seed}.php")($this->db);
        }

        self::assertSame($antes, $this->contagens());
        self::assertSame('48', $this->db->valor("SELECT valor FROM parametros WHERE chave = 'antecedencia_min_horas'"));
    }

    /** Um só SIGA, com estabelecimentos de vários tipos. */
    public function testADemonstracaoTemVariosTiposECadaUmSoPrestaOsSeusServicos(): void
    {
        self::assertEqualsCanonicalizing(['publico', 'saude', 'beleza', 'restaurante'], array_column($this->db->linhas('SELECT DISTINCT tipo FROM postos'), 'tipo'));
        self::assertSame([], $this->db->linhas('SELECT p.codigo, s.codigo FROM posto_servicos ps JOIN postos p ON p.id = ps.posto_id
            JOIN servicos s ON s.id = ps.servico_id JOIN categorias_servico c ON c.id = s.categoria_id WHERE c.tipo <> p.tipo'));
    }

    public function testPerfisSeguemAMatrizDoSdd(): void
    {
        self::assertFalse($this->pode('Atendente', 'marcacoes.cancelar'));
        self::assertTrue($this->pode('Atendente', 'fila.atender'));
        self::assertTrue($this->pode('Médico', 'fila.atender'));
        self::assertFalse($this->pode('Recepcionista', 'fila.atender'));
        self::assertFalse($this->pode('Gestor central', 'utentes.bloquear'));
        self::assertFalse($this->pode('Gestor de estabelecimento', 'servicos.gerir'));
        self::assertTrue($this->pode('Administrador', 'perfis.gerir'));
    }

    public function testContasDeTesteCobremTodosOsPerfisEPodemRepetirSe(): void
    {
        $criar = require dirname(__DIR__, 2) . '/database/seeds/contas.php';
        $criar($this->db, 'Primeira-senha-1');
        $this->db->executar('UPDATE funcionarios SET activo = 0, bloqueado_login_ate = NOW() + INTERVAL 1 HOUR WHERE email = ?', ['rita.fernandes@siga.test']);
        $contas = $criar($this->db, 'Segunda-senha-2');

        $emails = array_column($contas, 'email');
        self::assertCount(count($emails), array_unique($emails));
        self::assertSame([], array_diff(array_column($this->db->linhas('SELECT nome FROM perfis'), 'nome'), array_column($contas, 'perfil')));
        self::assertSame(14, (int) $this->db->valor('SELECT COUNT(*) FROM funcionarios WHERE email LIKE ?', ['%@siga.test']));
        self::assertSame(5, (int) $this->db->valor('SELECT COUNT(*) FROM utentes WHERE email LIKE ?', ['%@siga.test']));

        $recepcao = $this->db->linha('SELECT activo, bloqueado_login_ate, senha_hash FROM funcionarios WHERE email = ?', ['rita.fernandes@siga.test']);
        self::assertSame([1, null], [(int) $recepcao['activo'], $recepcao['bloqueado_login_ate']]);
        self::assertTrue(password_verify('Segunda-senha-2', $recepcao['senha_hash']));
        // Os perfis globais nunca ficam sem segundo factor.
        self::assertSame(0, (int) $this->db->valor("SELECT COUNT(*) FROM funcionarios f JOIN perfis p ON p.id = f.perfil_id
            WHERE p.ambito = ? AND f.email LIKE ? AND f.dois_fatores_secret IS NULL", ['GLOBAL', '%@siga.test']));
    }

    private function pode(string $perfil, string $permissao): bool
    {
        return $this->db->valor(
            'SELECT 1 FROM perfis p JOIN perfil_permissoes pp ON pp.perfil_id = p.id
               JOIN permissoes pe ON pe.id = pp.permissao_id WHERE p.nome = ? AND pe.chave = ?',
            [$perfil, $permissao],
        ) !== false;
    }

    /** @return array<string, int> */
    private function contagens(): array
    {
        $contagens = [];
        foreach (['tipos_documento', 'parametros', 'feriados', 'permissoes', 'perfis', 'perfil_permissoes', 'postos', 'servicos', 'balcoes'] as $tabela) {
            $contagens[$tabela] = (int) $this->db->valor("SELECT COUNT(*) FROM {$tabela}");
        }

        return $contagens;
    }
}
