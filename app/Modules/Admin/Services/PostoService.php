<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Shared\Ambito;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Formatos;
use App\Shared\Horario;
use App\Shared\Repetidos;

/**
 * Configuração dos postos (RF-50, RF-52 a RF-54). Os dados, os serviços e os parâmetros são só para
 * perfis globais; o gestor de posto mexe apenas no horário e nos balcões do seu posto (SDD 08 §8.1).
 */
final class PostoService
{
    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly PostoRepository $postos,
        private readonly AuditoriaService $auditoria,
        private readonly GeradorVagas $gerador,
    ) {
    }

    /** @return array<string, mixed> */
    public function obter(int $id, Ambito $ambito): array
    {
        return $this->postos->porId($id, $ambito) ?? throw new NaoEncontrado();
    }

    /** @param array<string, mixed> $dados */
    public function criar(array $dados, Ambito $ambito): int
    {
        $ambito->exigirGlobal();
        // Fica fora do catálogo público até ter horário, serviços e balcões e alguém o activar.
        $limpos = $this->validarDados($dados) + ['activo' => 0];

        return $this->semRepetidos(fn (): int => $this->db->transaccao(function () use ($limpos): int {
            $id = $this->db->inserir('postos', $limpos);
            $this->auditoria->registar('posto.criado', 'postos', $id, null, $limpos);

            return $id;
        }));
    }

    /** @param array<string, mixed> $dados */
    public function actualizar(int $id, array $dados, Ambito $ambito): void
    {
        $ambito->exigirGlobal();
        $antes = $this->obter($id, $ambito);
        $limpos = $this->validarDados($dados + ['tipo' => $antes['tipo']]);
        // Os serviços são de um tipo só.
        if ($limpos['tipo'] !== $antes['tipo'] && $this->db->valor('SELECT 1 FROM posto_servicos WHERE posto_id = ? AND activo = 1 LIMIT 1', [$id]) !== false) {
            throw new ErroValidacao(['tipo' => [t('posto.tipo_com_servicos')]]);
        }
        // O código faz parte do código das marcações: mudá-lo confundia os comprovativos já emitidos.
        if ($limpos['codigo'] !== $antes['codigo']
            && $this->db->valor('SELECT 1 FROM marcacoes WHERE posto_id = ? LIMIT 1', [$id]) !== false) {
            throw new ErroValidacao(['codigo' => [t('posto.codigo_fixo')]]);
        }

        $this->semRepetidos(fn () => $this->db->transaccao(function () use ($id, $antes, $limpos): void {
            $this->db->actualizar('postos', $id, $limpos);
            $this->auditoria->registarDiferencas('posto.actualizado', 'postos', $id, $antes, $limpos);
            // Os feriados dependem da província, e o dia de hoje do fuso horário.
            if ($antes['provincia'] !== $limpos['provincia'] || $antes['fuso_horario'] !== $limpos['fuso_horario']) {
                $this->gerador->actualizarPosto($id);
            }
        }));
    }

    public function definirActivo(int $id, bool $activo, Ambito $ambito): void
    {
        $ambito->exigirGlobal();
        $this->obter($id, $ambito);
        if (!$activo && $this->postos->temMarcacoesFuturas($id)) {
            throw new ErroDominio('TEM_MARCACOES', t('posto.tem_marcacoes'));
        }
        $this->db->transaccao(function () use ($id, $activo): void {
            $this->db->actualizar('postos', $id, ['activo' => (int) $activo]);
            $this->auditoria->registar($activo ? 'posto.activado' : 'posto.desactivado', 'postos', $id);
            $this->gerador->actualizarPosto($id);
        });
    }

    /** @param array<string, mixed> $dados `horario` => dia => [[inicio, fim]] */
    public function definirHorario(int $id, array $dados, Ambito $ambito): void
    {
        $this->obter($id, $ambito);
        $horario = Horario::validar($dados['horario'] ?? null);
        $this->db->transaccao(function () use ($id, $horario): void {
            $this->trancar($id);
            $antes = $this->postos->horario($id);
            $this->postos->definirHorario($id, $horario);
            if ($antes !== $horario) {
                $this->auditoria->registar('posto.horario_alterado', 'postos', $id, $antes, $horario);
                $this->gerador->actualizarPosto($id);
            }
        });
    }

    /** @param array<string, mixed> $dados `servicos` => id => {activo, quota, maximo} */
    public function definirServicos(int $id, array $dados, Ambito $ambito): void
    {
        $ambito->exigirGlobal();
        $this->obter($id, $ambito);

        $this->db->transaccao(function () use ($id, $dados): void {
            $this->trancar($id);
            $escolhidos = [];
            $letras = [];
            $antes = [];
            $erros = [];
            foreach ($this->postos->servicosPossiveis($id) as $servico) {
                $sid = (int) $servico['id'];
                $linha = $dados['servicos'][$sid] ?? [];
                if ((int) $servico['no_posto'] === 1) {
                    $antes[] = $servico['codigo'];
                }
                if (!is_array($linha) || !marcado($linha['activo'] ?? null)) {
                    if ((int) $servico['no_posto'] === 1 && $this->postos->temMarcacoesFuturas($id, $sid)) {
                        $erros["servicos.{$sid}"] = [t('posto.servico_tem_marcacoes')];
                    }
                    continue;
                }

                $quota = filter_var($linha['quota'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
                $maximo = ($linha['maximo'] ?? '') === ''
                    ? null
                    : filter_var($linha['maximo'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
                if ($quota === false || $maximo === false) {
                    $erros["servicos.{$sid}"] = [t($quota === false ? 'posto.quota_invalida' : 'posto.maximo_invalido')];
                    continue;
                }
                // Duas letras iguais no mesmo posto davam senhas repetidas (A001 e A001).
                $letra = $servico['letra_senha'];
                if (isset($letras[$letra])) {
                    $erros["servicos.{$sid}"] = [t('posto.letra_repetida', ['letra' => $letra, 'servico' => $letras[$letra]])];
                    continue;
                }
                $letras[$letra] = $servico['nome'];
                $escolhidos[$sid] = ['quota' => $quota, 'maximo' => $maximo, 'codigo' => $servico['codigo']];
            }
            if ($erros !== []) {
                throw new ErroValidacao($erros);
            }

            $this->postos->definirServicos($id, $escolhidos);
            $this->auditoria->registar('posto.servicos_alterados', 'postos', $id, ['servicos' => $antes], ['servicos' => array_values($escolhidos)]);
            $this->gerador->actualizarPosto($id);
        });
    }

    /** @param array<string, mixed> $dados */
    public function guardarBalcao(int $posto, ?int $id, array $dados, Ambito $ambito): int
    {
        $this->obter($posto, $ambito);
        $limpos = $this->validator->validar($dados, ['numero' => 'obrigatorio|texto|max:10']);
        $pedidos = is_array($dados['servicos'] ?? null) ? array_filter($dados['servicos'], is_scalar(...)) : [];
        $servicos = array_values(array_unique(array_map(intval(...), $pedidos)));

        return $this->semRepetidos(fn (): int => $this->db->transaccao(function () use ($posto, $id, $limpos, $servicos): int {
            $this->trancar($posto);
            if (array_diff($servicos, array_keys($this->postos->servicosActivos($posto))) !== []) {
                throw new ErroValidacao(['servicos' => [t('balcao.servico_fora')]]);
            }
            if ($id === null) {
                $id = $this->db->inserir('balcoes', ['posto_id' => $posto, 'numero' => $limpos['numero']]);
                $accao = 'balcao.criado';
            } else {
                $this->exigirBalcao($posto, $id);
                $this->db->actualizar('balcoes', $id, ['numero' => $limpos['numero']]);
                $accao = 'balcao.actualizado';
            }
            $this->postos->definirServicosBalcao($id, $servicos);
            $this->auditoria->registar($accao, 'balcoes', $id, null, $limpos + ['servicos' => $servicos]);
            $this->gerador->actualizarPosto($posto);

            return $id;
        }));
    }

    public function definirBalcaoActivo(int $posto, int $id, bool $activo, Ambito $ambito): void
    {
        $this->obter($posto, $ambito);
        $this->exigirBalcao($posto, $id);
        $this->db->transaccao(function () use ($posto, $id, $activo): void {
            $this->db->actualizar('balcoes', $id, ['activo' => (int) $activo]);
            $this->auditoria->registar($activo ? 'balcao.activado' : 'balcao.desactivado', 'balcoes', $id);
            $this->gerador->actualizarPosto($posto);
        });
    }

    /** Duas pessoas a configurar o mesmo posto esperam uma pela outra. */
    private function trancar(int $posto): void
    {
        $this->db->executar('SELECT id FROM postos WHERE id = ? FOR UPDATE', [$posto]);
    }

    private function exigirBalcao(int $posto, int $id): void
    {
        if ($this->db->valor('SELECT 1 FROM balcoes WHERE id = ? AND posto_id = ?', [$id, $posto]) === false) {
            throw new NaoEncontrado();
        }
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function validarDados(array $dados): array
    {
        if (is_string($dados['codigo'] ?? null)) {
            $dados['codigo'] = mb_strtoupper(trim($dados['codigo']));
        }
        if (is_string($dados['telefone'] ?? null) && $dados['telefone'] !== '') {
            $dados['telefone'] = Formatos::telemovel($dados['telefone']);
        }
        $limpos = $this->validator->validar($dados, [
            'entidade_id' => 'obrigatorio|inteiro',
            'tipo' => 'em:' . implode(',', tipos()),
            'codigo' => 'obrigatorio|codigo_posto',
            'nome' => 'obrigatorio|texto|min:3|max:150',
            'provincia' => 'obrigatorio|provincia',
            'municipio' => 'obrigatorio|texto|max:60',
            'morada' => 'obrigatorio|texto|max:255',
            'latitude' => 'entre:-90,90',
            'longitude' => 'entre:-180,180',
            'telefone' => 'texto|max:20',
            'email' => 'email|max:150',
            'fuso_horario' => 'fuso',
            'racio_walkin' => 'obrigatorio|inteiro|entre:1,50',
        ]);
        $limpos['fuso_horario'] ??= 'Africa/Luanda';
        $limpos['tipo'] ??= 'publico';
        if (($limpos['latitude'] === null) !== ($limpos['longitude'] === null)) {
            throw new ErroValidacao([$limpos['latitude'] === null ? 'latitude' : 'longitude' => [t('posto.coordenadas')]]);
        }
        if ($this->db->valor('SELECT 1 FROM entidades WHERE id = ?', [$limpos['entidade_id']]) === false) {
            throw new ErroValidacao(['entidade_id' => [t('validacao.em')]]);
        }

        return $limpos;
    }

    private function semRepetidos(callable $accao): mixed
    {
        return Repetidos::traduzir([
            'postos.codigo' => ['codigo', 'posto.codigo_repetido'],
            'uq_balcao' => ['numero', 'balcao.numero_repetido'],
        ], $accao);
    }
}
