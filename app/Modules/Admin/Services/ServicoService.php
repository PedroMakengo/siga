<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Admin\Repositories\ServicoRepository;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use App\Shared\Repetidos;

/** Serviços (RF-51), com a regra do limite semanal (RN-01). */
final class ServicoService
{
    private const MAXIMO_DOCUMENTOS = 30;

    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly ServicoRepository $servicos,
        private readonly AuditoriaService $auditoria,
        private readonly GeradorVagas $gerador,
    ) {
    }

    /** @return array<string, mixed> */
    public function obter(int $id): array
    {
        return $this->servicos->porId($id) ?? throw new NaoEncontrado();
    }

    /** @param array<string, mixed> $dados */
    public function criar(array $dados): int
    {
        $limpos = $this->validarDados($dados);

        return $this->semRepetidos(fn (): int => $this->db->transaccao(function () use ($limpos): int {
            $id = $this->db->inserir('servicos', $limpos);
            $this->auditoria->registar('servico.criado', 'servicos', $id, null, $limpos);

            return $id;
        }));
    }

    /** @param array<string, mixed> $dados */
    public function actualizar(int $id, array $dados): void
    {
        $antes = $this->obter($id);
        $antes['documentos_necessarios'] = json_encode($antes['documentos_necessarios'], JSON_UNESCAPED_UNICODE);
        $limpos = $this->validarDados($dados);
        if ($this->tipo((int) $antes['categoria_id']) !== $this->tipo((int) $limpos['categoria_id']) && $this->servicos->postos($id) !== []) {
            throw new ErroValidacao(['categoria_id' => [t('servico.tipo_em_uso')]]);
        }
        $this->exigirLetraLivre($id, $limpos['letra_senha']);

        $this->semRepetidos(fn () => $this->db->transaccao(function () use ($id, $antes, $limpos): void {
            $this->db->actualizar('servicos', $id, $limpos);
            $this->auditoria->registarDiferencas('servico.actualizado', 'servicos', $id, $antes, $limpos);
            if ((int) $antes['duracao_min'] !== (int) $limpos['duracao_min'] || (int) $antes['permite_walkin'] !== $limpos['permite_walkin']
                || (int) $antes['com_profissional'] !== $limpos['com_profissional']) {
                $this->gerador->actualizarTodos($id);
            }
        }));
    }

    public function definirActivo(int $id, bool $activo): void
    {
        $servico = $this->obter($id);
        if ($activo) {
            $this->exigirLetraLivre($id, $servico['letra_senha']);
        } elseif ($this->servicos->temMarcacoesFuturas($id)) {
            throw new ErroDominio('TEM_MARCACOES', t('servico.tem_marcacoes'));
        }
        $this->db->transaccao(function () use ($id, $activo): void {
            $this->db->actualizar('servicos', $id, ['activo' => (int) $activo]);
            $this->auditoria->registar($activo ? 'servico.activado' : 'servico.desactivado', 'servicos', $id);
            $this->gerador->actualizarTodos($id);
        });
    }

    private function exigirLetraLivre(int $id, string $letra): void
    {
        $posto = $this->servicos->postoComLetraRepetida($id, $letra);
        if ($posto !== null) {
            throw new ErroValidacao(['letra_senha' => [t('servico.letra_repetida', ['posto' => $posto])]]);
        }
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function validarDados(array $dados): array
    {
        foreach (['codigo', 'letra_senha'] as $campo) {
            if (is_string($dados[$campo] ?? null)) {
                $dados[$campo] = mb_strtoupper(trim($dados[$campo]));
            }
        }
        if (is_string($dados['custo_indicativo'] ?? null)) {
            $dados['custo_indicativo'] = str_replace([' ', "\u{a0}", ','], ['', '', '.'], $dados['custo_indicativo']);
        }
        $limpos = $this->validator->validar($dados, [
            'categoria_id' => 'obrigatorio|inteiro',
            'codigo' => 'obrigatorio|codigo_servico',
            'letra_senha' => 'obrigatorio|letra',
            'nome' => 'obrigatorio|texto|min:3|max:150',
            'descricao' => 'texto|max:2000',
            'duracao_min' => 'obrigatorio|inteiro|entre:5,480',
            'custo_indicativo' => 'entre:0,9999999999',
            'idade_minima' => 'inteiro|entre:0,120',
            'limite_semanal' => 'obrigatorio|inteiro|entre:0,50',
            'intervalo_min_dias' => 'obrigatorio|inteiro|entre:0,365',
        ]);
        $tipo = $this->tipo((int) $limpos['categoria_id']);
        if ($tipo === null) {
            throw new ErroValidacao(['categoria_id' => [t('validacao.em')]]);
        }
        $limpos['permite_walkin'] = (int) marcado($dados['permite_walkin'] ?? null);
        $limpos['com_profissional'] = (int) (de_saude($tipo) && marcado($dados['com_profissional'] ?? null));
        $limpos['documentos_necessarios'] = json_encode($this->documentos($dados['documentos'] ?? []), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return $limpos;
    }

    private function tipo(int $categoria): ?string
    {
        $tipo = $this->db->valor('SELECT tipo FROM categorias_servico WHERE id = ?', [$categoria]);

        return $tipo === false ? null : (string) $tipo;
    }

    /** @return list<string> */
    private function documentos(mixed $lista): array
    {
        $documentos = [];
        foreach (is_array($lista) ? $lista : [] as $documento) {
            $documento = is_string($documento) ? trim($documento) : '';
            if (mb_strlen($documento) > 200) {
                throw new ErroValidacao(['documentos' => [t('servico.documento_longo')]]);
            }
            if ($documento !== '') {
                $documentos[] = $documento;
            }
        }
        if (count($documentos) > self::MAXIMO_DOCUMENTOS) {
            throw new ErroValidacao(['documentos' => [t('servico.demasiados_documentos', ['maximo' => self::MAXIMO_DOCUMENTOS])]]);
        }

        return $documentos;
    }

    private function semRepetidos(callable $accao): mixed
    {
        return Repetidos::traduzir(['servicos.codigo' => ['codigo', 'servico.codigo_repetido']], $accao);
    }
}
