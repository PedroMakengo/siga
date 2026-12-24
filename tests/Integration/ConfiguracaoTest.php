<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Core\App;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Admin\Services\CadastroService;
use App\Modules\Admin\Services\ParametroService;
use App\Modules\Admin\Services\PostoService;
use App\Modules\Admin\Services\ServicoService;
use App\Modules\Catalogo\Repositories\CatalogoRepository;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;

/** Configuração de postos, serviços, balcões, feriados e parâmetros (RF-50 a RF-54, RF-66) e catálogo (RF-07). */
final class ConfiguracaoTest extends CasoComBase
{
    private Ambito $global;
    private int $entidade;
    private int $categoria;

    protected function setUp(): void
    {
        parent::setUp();
        $this->global = Ambito::de(['ambito' => 'GLOBAL']);
        $this->entidade = $this->cadastros()->guardar('entidades', null, ['nome' => 'Entidade de teste']);
        $this->categoria = $this->cadastros()->guardar('categorias_servico', null, ['nome' => 'Categoria', 'ordem' => '1']);
    }

    public function testPostoNovoSoApareceNoPortalDepoisDeActivado(): void
    {
        $id = $this->posto('tst01');
        self::assertSame('TST01', $this->postos()->obter($id, $this->global)['codigo']);
        self::assertNull($this->catalogo()->posto('codigo', 'tst01'));

        $this->postos()->definirActivo($id, true, $this->global);
        self::assertSame($id, (int) $this->catalogo()->posto('codigo', 'tst01')['id']);
        self::assertSame(1, (int) $this->db->valor("SELECT COUNT(*) FROM auditoria WHERE accao = 'posto.activado' AND entidade_id = ?", [$id]));
    }

    public function testDadosDoPostoInvalidos(): void
    {
        $this->posto('TST01');
        self::assertSame(['codigo'], $this->camposComErro(fn () => $this->posto('TST01')));
        self::assertSame(['codigo'], $this->camposComErro(fn () => $this->posto('T-1')));
        self::assertSame(['longitude'], $this->camposComErro(fn () => $this->posto('TST02', ['latitude' => '-8.9'])));
        self::assertSame(['latitude'], $this->camposComErro(fn () => $this->posto('TST02', ['latitude' => '-98', 'longitude' => '13'])));
        self::assertSame(['provincia'], $this->camposComErro(fn () => $this->posto('TST02', ['provincia' => 'Lisboa'])));
        self::assertSame(['entidade_id'], $this->camposComErro(fn () => $this->posto('TST02', ['entidade_id' => 999999])));
    }

    public function testRf53HorarioComVariosIntervalos(): void
    {
        $id = $this->posto('TST01');
        $this->postos()->definirHorario($id, ['horario' => [
            1 => [['inicio' => '13:30', 'fim' => '15:30'], ['inicio' => '08:00', 'fim' => '12:30'], ['inicio' => '', 'fim' => '']],
        ]], $this->global);
        $horario = App::contentor()->get(PostoRepository::class)->horario($id);
        self::assertSame([['08:00', '12:30'], ['13:30', '15:30']], $horario[1]);
        self::assertSame([], $horario[2]);

        foreach ([
            [['inicio' => '08:00', 'fim' => '']],
            [['inicio' => '12:00', 'fim' => '08:00']],
            [['inicio' => '08:00', 'fim' => '12:00'], ['inicio' => '11:59', 'fim' => '13:00']],
            [['inicio' => '25:00', 'fim' => '26:00']],
            array_map(static fn (int $h): array => ['inicio' => "1{$h}:00", 'fim' => "1{$h}:30"], range(0, 4)),
        ] as $mau) {
            self::assertSame(['horario.3'], $this->camposComErro(fn () => $this->postos()->definirHorario($id, ['horario' => [3 => $mau]], $this->global)));
        }
        self::assertCount(2, App::contentor()->get(PostoRepository::class)->horario($id)[1], 'um erro não pode apagar o horário');
    }

    public function testServicosDoPostoNaoPodemRepetirALetraDaSenha(): void
    {
        $posto = $this->posto('TST01');
        $a = $this->servico('SRV-A', 'A');
        $a2 = $this->servico('SRV-A2', 'A');
        $b = $this->servico('SRV-B', 'B');
        $ligar = static fn (int ...$ids): array => ['servicos' => array_fill_keys($ids, ['activo' => 'on', 'quota' => '20', 'maximo' => ''])];

        self::assertCount(1, $this->camposComErro(fn () => $this->postos()->definirServicos($posto, $ligar($a, $a2), $this->global)));
        $this->postos()->definirServicos($posto, $ligar($a, $b), $this->global);
        self::assertSame(['letra_senha'], $this->camposComErro(fn () => $this->servicos()->actualizar($b, $this->dadosServico('SRV-B', 'A'))));

        // Activar um serviço também não pode criar a repetição.
        $this->servicos()->definirActivo($b, false);
        $this->servicos()->actualizar($a, $this->dadosServico('SRV-A', 'B'));
        self::assertSame(['letra_senha'], $this->camposComErro(fn () => $this->servicos()->definirActivo($b, true)));
    }

    public function testQuotaEMaximoInvalidosNaoGravamNada(): void
    {
        $posto = $this->posto('TST01');
        $a = $this->servico('SRV-A', 'A');
        foreach ([['quota' => '101', 'maximo' => ''], ['quota' => 'x', 'maximo' => ''], ['quota' => '10', 'maximo' => '0']] as $mau) {
            self::assertSame(["servicos.{$a}"], $this->camposComErro(
                fn () => $this->postos()->definirServicos($posto, ['servicos' => [$a => ['activo' => 'on'] + $mau]], $this->global),
            ));
        }
        self::assertSame(0, (int) $this->db->valor('SELECT COUNT(*) FROM posto_servicos WHERE posto_id = ?', [$posto]));
    }

    public function testRf54Balcoes(): void
    {
        $posto = $this->posto('TST01');
        $a = $this->servico('SRV-A', 'A');
        $fora = $this->servico('SRV-B', 'B');
        $this->postos()->definirServicos($posto, ['servicos' => [$a => ['activo' => 'on', 'quota' => '20']]], $this->global);

        $balcao = $this->postos()->guardarBalcao($posto, null, ['numero' => '1', 'servicos' => [(string) $a]], $this->global);
        self::assertSame([$a], App::contentor()->get(PostoRepository::class)->balcoes($posto)[0]['servicos']);
        self::assertSame(['numero'], $this->camposComErro(fn () => $this->postos()->guardarBalcao($posto, null, ['numero' => '1'], $this->global)));
        self::assertSame(['servicos'], $this->camposComErro(fn () => $this->postos()->guardarBalcao($posto, null, ['numero' => '2', 'servicos' => [$fora]], $this->global)));

        // O balcão de um posto não se edita através de outro.
        $this->expectException(NaoEncontrado::class);
        $this->postos()->guardarBalcao($this->posto('TST02'), $balcao, ['numero' => '9'], $this->global);
    }

    public function testGestorDePostoSoMexeNoSeuPosto(): void
    {
        $meu = $this->posto('TST01');
        $outro = $this->posto('TST02');
        $gestor = Ambito::de(['ambito' => 'POSTO', 'postos' => [$meu]]);

        $this->postos()->definirHorario($meu, ['horario' => []], $gestor);
        $lista = App::contentor()->get(PostoRepository::class)->listar($gestor, []);
        self::assertSame([$meu], array_map(intval(...), array_column($lista->linhas, 'id')));
        self::assertSame(0, App::contentor()->get(PostoRepository::class)->listar(Ambito::de(['ambito' => 'POSTO', 'postos' => []]), [])->total);

        foreach ([
            fn () => $this->postos()->definirHorario($outro, ['horario' => []], $gestor),
            fn () => $this->postos()->guardarBalcao($outro, null, ['numero' => '1'], $gestor),
        ] as $accao) {
            try {
                $accao();
                self::fail('Mexeu no posto de outro');
            } catch (NaoEncontrado) {
            }
        }
        foreach ([
            fn () => $this->postos()->actualizar($meu, [], $gestor),
            fn () => $this->postos()->definirActivo($meu, true, $gestor),
            fn () => $this->postos()->definirServicos($meu, [], $gestor),
        ] as $accao) {
            self::assertSame('SEM_PERMISSAO', $this->codigoDoErro($accao));
        }
    }

    public function testComMarcacoesFuturasNaoSeDesactivaNemMudaOCodigo(): void
    {
        $posto = $this->posto('TST01');
        $servico = $this->servico('SRV-A', 'A');
        $this->postos()->definirServicos($posto, ['servicos' => [$servico => ['activo' => 'on', 'quota' => '20']]], $this->global);
        $this->postos()->definirActivo($posto, true, $this->global);
        $utente = $this->db->inserir('utentes', [
            'nome_completo' => 'Teste', 'tipo_documento_id' => 1, 'numero_documento' => '000000001LA041', 'data_nascimento' => '1990-01-01',
            'email' => 'a@siga.test', 'telemovel' => '+244923000001', 'senha_hash' => 'x', 'aceitou_termos_em' => '2026-01-01',
        ]);
        $dia = date('Y-m-d', strtotime('+3 days'));
        $vaga = $this->db->inserir('vagas', ['posto_id' => $posto, 'servico_id' => $servico, 'data' => $dia, 'hora_inicio' => '08:00', 'hora_fim' => '08:15', 'capacidade' => 1]);
        $marcacao = $this->db->inserir('marcacoes', [
            'codigo' => 'TST01-X', 'utente_id' => $utente, 'posto_id' => $posto, 'servico_id' => $servico, 'vaga_id' => $vaga, 'data' => $dia,
            'hora' => '08:00', 'ano_semana' => 202601, 'estado' => 'CONFIRMADA', 'nome_snapshot' => 'Teste', 'documento_snapshot' => 'x',
        ]);

        self::assertSame('TEM_MARCACOES', $this->codigoDoErro(fn () => $this->postos()->definirActivo($posto, false, $this->global)));
        self::assertSame('TEM_MARCACOES', $this->codigoDoErro(fn () => $this->servicos()->definirActivo($servico, false)));
        self::assertSame(["servicos.{$servico}"], $this->camposComErro(fn () => $this->postos()->definirServicos($posto, [], $this->global)));

        $this->db->executar("UPDATE marcacoes SET estado = 'CANCELADA' WHERE id = ?", [$marcacao]);
        $this->postos()->definirActivo($posto, false, $this->global);
        self::assertSame(['codigo'], $this->camposComErro(fn () => $this->postos()->actualizar($posto, $this->dadosPosto('TST09'), $this->global)));
    }

    public function testRf51Servico(): void
    {
        $id = $this->servico('srv-a', 'a', ['custo_indicativo' => '1 500,50', 'documentos' => ['BI', ' ', '2 fotografias']]);
        $servico = $this->servicos()->obter($id);
        self::assertSame(['SRV-A', 'A', '1500.50'], [$servico['codigo'], $servico['letra_senha'], $servico['custo_indicativo']]);
        self::assertSame(['BI', '2 fotografias'], $servico['documentos_necessarios']);

        self::assertSame(['codigo'], $this->camposComErro(fn () => $this->servico('SRV-A', 'B')));
        foreach (['duracao_min' => '0', 'limite_semanal' => '-1', 'letra_senha' => 'AB', 'custo_indicativo' => 'muito', 'categoria_id' => 9999] as $campo => $mau) {
            self::assertSame([$campo], $this->camposComErro(fn () => $this->servico('SRV-Z', 'Z', [$campo => $mau])));
        }

        // Gravar sem mudar nada não enche a auditoria.
        $antes = (int) $this->db->valor('SELECT COUNT(*) FROM auditoria');
        $this->servicos()->actualizar($id, $this->dadosServico('SRV-A', 'A', ['custo_indicativo' => '1500.50', 'documentos' => ['BI', '2 fotografias']]));
        self::assertSame($antes, (int) $this->db->valor('SELECT COUNT(*) FROM auditoria'));
    }

    public function testFeriadosECategorias(): void
    {
        $feriado = ['data' => '2031-07-15', 'nome' => 'Dia da cidade', 'provincia' => 'Huambo'];
        $id = $this->cadastros()->guardar('feriados', null, $feriado);
        self::assertSame(['data'], $this->camposComErro(fn () => $this->cadastros()->guardar('feriados', null, $feriado)));
        $this->cadastros()->guardar('feriados', null, ['provincia' => ''] + $feriado);
        self::assertSame(['data'], $this->camposComErro(fn () => $this->cadastros()->guardar('feriados', null, ['provincia' => null] + $feriado)));

        $this->cadastros()->apagar('feriados', $id);
        self::assertCount(1, $this->cadastros()->feriados(2031));
        self::assertStringContainsString('Dia da cidade', (string) $this->db->valor("SELECT dados_antes FROM auditoria WHERE accao = 'feriado.apagado'"));

        $this->servico('SRV-A', 'A');
        self::assertSame('TEM_SERVICOS', $this->codigoDoErro(fn () => $this->cadastros()->apagar('categorias_servico', $this->categoria)));
    }

    public function testRf66ParametrosPorPosto(): void
    {
        $p = App::contentor()->get(ParametroService::class);
        $posto = $this->posto('TST01');
        self::assertSame(24, $p->inteiro('antecedencia_min_horas', $posto));

        $p->guardar(['antecedencia_min_horas' => '48', 'antecedencia_max_dias' => '', 'tolerancia_atraso_min' => '', 'faltas_limite' => '1'], $posto);
        self::assertSame(48, $p->inteiro('antecedencia_min_horas', $posto));
        self::assertSame(24, $p->inteiro('antecedencia_min_horas'));
        self::assertSame(30, $p->inteiro('antecedencia_max_dias', $posto));
        self::assertSame(3, $p->inteiro('faltas_limite', $posto), 'não se define por posto');

        $p->guardar([], $posto);
        self::assertSame(24, $p->inteiro('antecedencia_min_horas', $posto));

        self::assertSame(['antecedencia_min_horas'], $this->camposComErro(fn () => $p->guardar(['antecedencia_min_horas' => '720', 'antecedencia_max_dias' => '30'], $posto)));
        self::assertCount(12, $this->camposComErro(fn () => $p->guardar([])));
    }

    public function testCatalogoSoMostraOQueEstaActivo(): void
    {
        $posto = $this->posto('TST01', ['provincia' => 'Huambo', 'morada' => 'Rua 100% nova']);
        $a = $this->servico('SRV-A', 'A');
        $b = $this->servico('SRV-B', 'B');
        $this->postos()->definirServicos($posto, ['servicos' => [$a => ['activo' => 'on', 'quota' => '20']]], $this->global);
        $this->postos()->definirActivo($posto, true, $this->global);
        $codigos = fn (array $filtros): array => array_column($this->catalogo()->postos($filtros), 'codigo');

        self::assertSame(['TST01'], $codigos(['servico_id' => (string) $a]));
        self::assertSame([], $codigos(['servico_id' => (string) $b]));
        self::assertSame(['TST01'], $codigos(['provincia' => 'Huambo', 'q' => '100% nova']));
        self::assertSame([], $codigos(['q' => '100_ nova']), 'o _ não pode funcionar como joker');
        self::assertSame([$a], array_column($this->catalogo()->servicos(['posto_id' => (string) $posto]), 'id'));
        self::assertSame($a, $this->catalogo()->servico('codigo', 'srv-a')['id']);

        $this->servicos()->definirActivo($a, false);
        self::assertNull($this->catalogo()->servico('id', $a));
        self::assertSame([], $this->catalogo()->posto('id', $posto)['servicos']);

        self::assertSame('TEM_POSTOS', $this->codigoDoErro(fn () => $this->cadastros()->definirEntidadeActiva($this->entidade, false)));
    }

    public function testHorarioDeHojeRespeitaOsFeriadosDaProvincia(): void
    {
        $this->db->executar('DELETE FROM feriados WHERE data = CURDATE()');
        $posto = $this->posto('TST01', ['provincia' => 'Huambo']);
        $this->postos()->definirActivo($posto, true, $this->global);
        $this->postos()->definirHorario($posto, ['horario' => [(int) date('N') => [['inicio' => '08:00', 'fim' => '12:00'], ['inicio' => '13:00', 'fim' => '15:00']]]], $this->global);
        self::assertSame('08:00–12:00, 13:00–15:00', $this->catalogo()->postos(['q' => 'TST01'])[0]['horario_hoje']);

        $feriado = ['data' => date('Y-m-d'), 'nome' => 'Local', 'provincia' => 'Benguela'];
        $id = $this->cadastros()->guardar('feriados', null, $feriado);
        self::assertNull($this->catalogo()->postos(['q' => 'TST01'])[0]['feriado_hoje']);
        $this->cadastros()->guardar('feriados', $id, ['provincia' => 'Huambo'] + $feriado);
        self::assertSame(['Local', null], [$this->catalogo()->postos(['q' => 'TST01'])[0]['feriado_hoje'], $this->catalogo()->postos(['q' => 'TST01'])[0]['horario_hoje']]);
    }

    /** @param array<string, mixed> $mais */
    private function posto(string $codigo, array $mais = []): int
    {
        return $this->postos()->criar($mais + $this->dadosPosto($codigo), $this->global);
    }

    /** @return array<string, mixed> */
    private function dadosPosto(string $codigo): array
    {
        return ['entidade_id' => $this->entidade, 'codigo' => $codigo, 'nome' => "Posto {$codigo}", 'provincia' => 'Luanda',
            'municipio' => 'Kilamba', 'morada' => 'Rua 1', 'racio_walkin' => '4'];
    }

    /** @param array<string, mixed> $mais */
    private function servico(string $codigo, string $letra, array $mais = []): int
    {
        return $this->servicos()->criar($this->dadosServico($codigo, $letra, $mais));
    }

    /**
     * @param array<string, mixed> $mais
     * @return array<string, mixed>
     */
    private function dadosServico(string $codigo, string $letra, array $mais = []): array
    {
        return $mais + ['categoria_id' => $this->categoria, 'codigo' => $codigo, 'letra_senha' => $letra, 'nome' => 'Serviço de teste',
            'duracao_min' => '15', 'limite_semanal' => '1', 'intervalo_min_dias' => '0', 'permite_walkin' => 'on'];
    }

    /** @return list<string> */
    private function camposComErro(callable $accao): array
    {
        try {
            $accao();
        } catch (ErroValidacao $erro) {
            return array_keys($erro->campos);
        }
        self::fail('Devia ter falhado a validação.');
    }

    private function codigoDoErro(callable $accao): string
    {
        try {
            $accao();
        } catch (ErroDominio $erro) {
            return $erro->codigo;
        }
        self::fail('Devia ter falhado.');
    }

    private function postos(): PostoService
    {
        return App::contentor()->get(PostoService::class);
    }

    private function servicos(): ServicoService
    {
        return App::contentor()->get(ServicoService::class);
    }

    private function cadastros(): CadastroService
    {
        return App::contentor()->get(CadastroService::class);
    }

    private function catalogo(): CatalogoRepository
    {
        return App::contentor()->get(CatalogoRepository::class);
    }
}
