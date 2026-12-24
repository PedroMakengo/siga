<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Shared\Totp;

/** Permissões e páginas do S2 com pedidos verdadeiros. */
final class ConfiguracaoHttpTest extends CasoHttp
{
    public function testAdministradorConfiguraUmPostoEOPublicoVeO(): void
    {
        $this->criarFuncionario('Administrador');
        $c = $this->entrar();

        $criar = function (string $caminho, array $dados) use ($c): int {
            [$estado, $resposta] = $c->api("admin/{$caminho}", $dados);
            self::assertSame(201, $estado, $c->corpo);

            return $resposta['data']['id'];
        };
        $entidade = $criar('entidades', ['nome' => '<b>Entidade</b>', 'sigla' => '']);
        $categoria = $criar('categorias', ['nome' => 'Identificação', 'ordem' => '0']);
        $servico = $criar('servicos', ['categoria_id' => $categoria, 'codigo' => 'BI-TESTE', 'letra_senha' => 'A', 'nome' => 'BI <script>alert(1)</script>',
            'duracao_min' => '15', 'limite_semanal' => '1', 'intervalo_min_dias' => '0', 'documentos' => ['Foto <i>']]);
        $posto = $criar('postos', ['entidade_id' => $entidade, 'codigo' => 'TST01', 'nome' => 'Posto de teste', 'provincia' => 'Luanda',
            'municipio' => 'Kilamba', 'morada' => 'Rua 1', 'racio_walkin' => '4', 'latitude' => '-8.9', 'longitude' => '13.2']);
        self::assertSame(404, $this->cliente()->pedir('GET', '/postos/tst01')[0]);

        self::assertSame(200, $c->pedir('GET', "/admin/postos/{$posto}/horario")[0]);
        self::assertStringContainsString('Estabelecimento inactivo.', $c->corpo);
        self::assertStringNotContainsString('data-feito', $c->corpo);

        foreach ([
            ['PUT', 'horarios', ['horario' => ['1' => ['0' => ['inicio' => '08:00', 'fim' => '15:30']]]]],
            ['PUT', 'servicos', ['servicos' => [(string) $servico => ['activo' => 'on', 'quota' => '20', 'maximo' => '']]]],
            ['POST', 'balcoes', ['numero' => '1', 'servicos' => [(string) $servico]]],
            ['PUT', 'parametros', ['antecedencia_min_horas' => '48']],
            ['POST', 'activar', []],
        ] as [$metodo, $parte, $dados]) {
            self::assertContains($c->api("admin/postos/{$posto}/{$parte}", $dados, $metodo)[0], [200, 201], $c->corpo);
        }

        foreach (['postos', 'postos?q=tst&provincia=Luanda', 'postos/novo', "postos/{$posto}/dados", "postos/{$posto}/horario", "postos/{$posto}/servicos",
            "postos/{$posto}/balcoes", "postos/{$posto}/parametros", 'entidades', 'servicos', 'servicos/novo', "servicos/{$servico}", 'categorias',
            'bloqueios', 'configuracoes'] as $pagina) {
            self::assertSame(200, $c->pedir('GET', "/admin/{$pagina}")[0], $pagina);
            self::assertStringNotContainsString('<script>alert', $c->corpo);
            self::assertStringNotContainsString('<b>Entidade', $c->corpo);
        }

        self::assertSame(200, $c->pedir('GET', '/admin/configuracoes')[0]);
        self::assertStringContainsString("/admin/postos/{$posto}/parametros\"", $c->corpo, 'o posto tem outro valor');
        self::assertStringContainsString('data-repor="24"', $c->corpo);

        $publico = $this->cliente();
        foreach (['/postos', '/postos/tst01', '/servicos', '/servicos?q=bi', '/servicos/bi-teste'] as $pagina) {
            self::assertSame(200, $publico->pedir('GET', $pagina)[0], $pagina);
            self::assertStringNotContainsString('<script>alert', $publico->corpo);
        }
        self::assertSame(404, $publico->pedir('GET', '/servicos/nao-existe')[0]);

        self::assertSame(['Luanda'], $publico->pedir('GET', '/api/v1/catalogo/provincias')[1]['data']);
        self::assertSame('TST01', $publico->pedir('GET', "/api/v1/catalogo/postos?servico_id={$servico}")[1]['data'][0]['codigo']);
        self::assertSame([['08:00', '15:30']], $publico->pedir('GET', "/api/v1/catalogo/postos/{$posto}")[1]['data']['horario']['1']);
        self::assertSame(['Foto <i>'], $publico->pedir('GET', "/api/v1/catalogo/servicos/{$servico}")[1]['data']['documentos_necessarios']);
        self::assertSame(200, $publico->pedir('GET', '/api/v1/catalogo/postos?q[]=x&provincia[]=y')[0], 'filtros estranhos são ignorados');
        self::assertSame(1, $c->pedir('GET', '/api/v1/admin/postos')[1]['meta']['total']);
        self::assertSame(200, $c->pedir('GET', "/admin/servicos/{$servico}")[0]);
        self::assertStringContainsString("admin/postos/{$posto}/servicos\"", $c->corpo, 'a ficha diz onde se presta');
        self::assertSame(200, $c->pedir('GET', '/admin/servicos?estado=inactivos')[0]);
        self::assertStringContainsString('Activos <span>1</span>', $c->corpo);
        self::assertStringNotContainsString("admin/servicos/{$servico}\"", $c->corpo);
        self::assertSame(200, $c->pedir('GET', '/admin/postos?estado=inactivos')[0]);
        self::assertStringContainsString('Activos <span>1</span>', $c->corpo);
        self::assertStringNotContainsString("admin/postos/{$posto}\"", $c->corpo);
        $this->db->actualizar('postos', $posto, ['activo' => 0]);
        self::assertSame(200, $c->pedir('GET', "/admin/postos/{$posto}/horario")[0]);
        self::assertSame(3, substr_count($c->corpo, 'data-feito'), 'horário, serviços e balcões prontos');
    }

    public function testGestorDePostoSoAlteraHorarioEBalcoesDoSeu(): void
    {
        $gestor = $this->criarFuncionario('Gestor de estabelecimento');
        $entidade = $this->db->inserir('entidades', ['nome' => 'E']);
        $postos = [];
        foreach (['TST01', 'TST02'] as $codigo) {
            $postos[] = $this->db->inserir('postos', ['entidade_id' => $entidade, 'codigo' => $codigo, 'nome' => $codigo, 'provincia' => 'Luanda', 'municipio' => 'X', 'morada' => 'Y']);
        }
        [$meu, $outro] = $postos;
        $this->db->inserir('funcionario_postos', ['funcionario_id' => $gestor, 'posto_id' => $meu]);
        $c = $this->entrar();

        self::assertSame(302, $c->pedir('GET', "/admin/postos/{$meu}")[0]);
        self::assertStringEndsWith('/horario', $c->cabecalhos['location']);
        self::assertSame(200, $c->pedir('GET', "/admin/postos/{$meu}/balcoes")[0]);
        self::assertSame(200, $c->api("admin/postos/{$meu}/horarios", ['horario' => []], 'PUT')[0]);
        self::assertSame(404, $c->pedir('GET', "/admin/postos/{$meu}/dados")[0]);
        self::assertSame(404, $c->pedir('GET', "/admin/postos/{$outro}/horario")[0]);
        self::assertSame(404, $c->api("admin/postos/{$outro}/horarios", ['horario' => []], 'PUT')[0]);

        $c->pedir('GET', '/admin/postos');
        self::assertStringNotContainsString('TST02', $c->corpo);
        self::assertSame(200, $c->pedir('GET', '/admin/bloqueios')[0]);

        foreach (['postos/novo', 'entidades', 'servicos', 'categorias', 'modelos', 'modelos/1', 'configuracoes'] as $pagina) {
            self::assertSame(403, $c->pedir('GET', "/admin/{$pagina}")[0], $pagina);
        }
        foreach ([["postos/{$meu}", 'PUT'], ["postos/{$meu}/activar", 'POST'], ["postos/{$meu}/servicos", 'PUT'], ["postos/{$meu}/parametros", 'PUT'],
            ['postos', 'POST'], ['feriados', 'POST'], ['parametros', 'PUT'], ['modelos/1', 'PUT'], ['modelos/1/previsualizar', 'POST'], ['modelos/1/testar', 'POST'], ['modelos/1/repor', 'POST'], ['servicos', 'POST'], ['entidades', 'POST']] as [$caminho, $metodo]) {
            self::assertSame(403, $c->api("admin/{$caminho}", [], $metodo)[0], $caminho);
        }
    }

    public function testAdministradorMudaOTextoDeUmaMensagem(): void
    {
        $this->criarFuncionario('Administrador');
        $c = $this->entrar();
        $id = (int) $this->db->valor("SELECT id FROM modelos_notificacao WHERE chave = 'marcacao_confirmada' AND canal = 'SMS'");
        self::assertSame(200, $c->pedir('GET', '/admin/modelos')[0]);
        self::assertStringContainsString("/admin/modelos/{$id}\"", $c->corpo);
        self::assertSame(404, $c->pedir('GET', '/admin/modelos/999999')[0]);

        try {
            $corpo = '<script>alert(1)</script> Atenção, {{nome}}';
            [$estado, $resposta] = $c->api("admin/modelos/{$id}/previsualizar", ['corpo' => $corpo]);
            self::assertSame(200, $estado);
            self::assertStringEndsWith('Domingas Kiala', $resposta['data']['corpo']);
            self::assertStringContainsString('ç ã', $resposta['data']['aviso']);
            [$estado, $resposta] = $c->api("admin/modelos/{$id}", ['corpo' => '{{senha}}'], 'PUT');
            self::assertSame([422, ['corpo']], [$estado, array_keys($resposta['erro']['campos'])]);
            [$estado, $resposta] = $c->api("admin/modelos/{$id}", ['corpo' => $corpo, 'activo' => 'on'], 'PUT');
            self::assertSame(200, $estado, $c->corpo);
            self::assertSame([null, $corpo, true], [$resposta['data']['assunto'], $resposta['data']['corpo'], $resposta['data']['alterado']]);

            self::assertSame(200, $c->pedir('GET', "/admin/modelos/{$id}")[0]);
            self::assertStringContainsString('data-alterado aria-label', $c->corpo, 'pode repor o original');
            $email = (int) $this->db->valor("SELECT id FROM modelos_notificacao WHERE chave = 'marcacao_confirmada' AND canal = 'EMAIL'");
            self::assertStringContainsString("/admin/modelos/{$email}\"", $c->corpo, 'separador do outro canal');
            self::assertStringNotContainsString('<script>alert', $c->corpo);
            self::assertSame(422, $c->api("admin/modelos/{$id}/testar", ['corpo' => $corpo])[0], 'a conta não tem telemóvel');
        } finally {
            self::assertSame(200, $c->api("admin/modelos/{$id}/repor")[0]); // os modelos não são apagados entre testes
        }
        self::assertSame(200, $c->pedir('GET', '/admin/auditoria')[0]);
        self::assertStringContainsString(t('accao.modelo.reposto'), $c->corpo);
    }

    public function testSemSessaoNaoSeConfiguraNada(): void
    {
        self::assertSame(401, $this->cliente(true)->api('admin/postos', [])[0]);
        self::assertSame(302, $this->cliente(true)->pedir('GET', '/admin/servicos')[0]);
    }

    private function entrar(): Cliente
    {
        $c = $this->cliente(true);
        [, $resposta] = $c->api('admin/auth/login', ['email' => 'staff@siga.test', 'senha' => self::SENHA_STAFF]);
        if (($resposta['data']['seguinte'] ?? null) !== null) {
            $c->pedir('GET', '/admin/codigo');
            preg_match('~<code[^>]*>([A-Z2-7 ]+)</code>~', $c->corpo, $m);
            self::assertSame(200, $c->api('admin/auth/codigo', ['codigo' => Totp::codigo(str_replace(' ', '', $m[1]), intdiv(time(), 30))])[0]);
        }

        return $c;
    }
}
