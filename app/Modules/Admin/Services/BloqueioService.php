<?php

declare(strict_types=1);

namespace App\Modules\Admin\Services;

use App\Core\Database;
use App\Core\Validator;
use App\Modules\Admin\Repositories\PostoRepository;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Disponibilidade\Services\GeradorVagas;
use App\Modules\Marcacao\Repositories\MarcacaoRepository;
use App\Modules\Marcacao\Services\ExpirarReservas;
use App\Modules\Marcacao\Services\MarcacaoService;
use App\Shared\Ambito;
use App\Shared\Enums\EstadoMarcacao;
use App\Shared\Exceptions\ErroDominio;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;

/**
 * Bloqueios de um posto, de um serviço, de um balcão ou de um médico durante um período (RF-55).
 * As marcações que perdem o lugar são canceladas ou movidas, conforme o gestor escolher, e os utentes são avisados (RN-22).
 */
final class BloqueioService
{
    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly PostoRepository $postos,
        private readonly GeradorVagas $gerador,
        private readonly MarcacaoRepository $marcacoes,
        private readonly MarcacaoService $servicoMarcacoes,
        private readonly ExpirarReservas $reservas,
        private readonly AuditoriaService $auditoria,
    ) {
    }

    /** @return list<array<string, mixed>> os que ainda não acabaram */
    public function listar(Ambito $ambito): array
    {
        return $this->db->linhas(
            'SELECT b.id, b.posto_id, b.servico_id, b.balcao_id, b.profissional_id, b.inicio, b.fim, b.motivo, p.nome AS posto, s.nome AS servico, ba.numero AS balcao, pr.nome AS medico, f.nome AS autor
               FROM bloqueios b JOIN postos p ON p.id = b.posto_id LEFT JOIN servicos s ON s.id = b.servico_id
               LEFT JOIN balcoes ba ON ba.id = b.balcao_id LEFT JOIN profissionais pr ON pr.id = b.profissional_id JOIN funcionarios f ON f.id = b.criado_por
              WHERE b.fim > NOW() AND ' . $ambito->sql('b.posto_id') . ' ORDER BY b.inicio, b.id',
        );
    }

    /**
     * O que aconteceria às marcações: corre a operação, com a opção de mover, e desfá-la.
     *
     * @param array<string, mixed> $dados
     * @return list<array<string, mixed>> marcações afectadas; `destino` é null nas que não têm para onde ir
     */
    public function impacto(array $dados, Ambito $ambito, int $autor): array
    {
        $limpos = $this->validar($dados, $ambito);

        return $this->db->simular(fn (): array => $this->aplicar(['accao_marcacoes' => 'MOVER'] + $limpos, $autor)['afectadas']);
    }

    /**
     * Se houver marcações afectadas, é preciso dizer em `accao_marcacoes` o que lhes fazer (RN-22).
     *
     * @param array<string, mixed> $dados
     * @return array{id: int, canceladas: int, movidas: int}
     */
    public function criar(array $dados, Ambito $ambito, int $autor): array
    {
        $limpos = $this->validar($dados, $ambito);

        return $this->db->transaccao(function () use ($limpos, $autor): array {
            $feito = $this->aplicar(['accao_marcacoes' => $limpos['accao_marcacoes'] ?? 'CANCELAR'] + $limpos, $autor);
            $total = count($feito['afectadas']);
            if ($total > 0 && $limpos['accao_marcacoes'] === null) {
                throw new ErroDominio('TEM_MARCACOES', t('bloqueio.tem_marcacoes', ['n' => $total]), 409, ['marcacoes' => $total]);
            }
            $movidas = count(array_filter(array_column($feito['afectadas'], 'destino')));
            $contas = ['canceladas' => $total - $movidas, 'movidas' => $movidas];
            $this->auditoria->registar('bloqueio.criado', 'bloqueios', $feito['id'], null, $limpos + $contas);

            return ['id' => $feito['id']] + $contas;
        }, 3);
    }

    /**
     * Tem de correr dentro de uma transacção.
     *
     * @param array<string, mixed> $bloqueio
     * @return array{id: int, afectadas: list<array<string, mixed>>}
     */
    private function aplicar(array $bloqueio, int $autor): array
    {
        $posto = (int) $bloqueio['posto_id'];
        [$de, $ate] = [substr($bloqueio['inicio'], 0, 10), substr($bloqueio['fim'], 0, 10)];
        $this->marcacoes->trancarUtentesDoPosto($posto, $de, $ate);
        $id = $this->db->inserir('bloqueios', $bloqueio + ['criado_por' => $autor]);
        $this->gerador->actualizarDias($posto, $de, $ate);

        // Só as que caem dentro do bloqueio. Outras que já estivessem sem lugar no mesmo dia não são deste assunto.
        // Quem marcou enquanto se esperava pelo posto ainda não está trancado, e pode estar a confirmar neste momento.
        $utentes = array_unique(array_column($this->marcacoes->semLugar($this->gerador->semLugar()), 'utente_id'));
        sort($utentes);
        array_map($this->marcacoes->trancarUtente(...), $utentes);
        $dentro = array_filter($this->marcacoes->semLugar($this->gerador->semLugar()), static fn (array $m): bool
            => "{$m['data']}T{$m['hora_fim']}" > "{$bloqueio['inicio']}:00" && "{$m['data']}T{$m['hora']}" < "{$bloqueio['fim']}:00"
                && ($bloqueio['servico_id'] === null || (int) $bloqueio['servico_id'] === (int) $m['servico_id'])
                && ($bloqueio['profissional_id'] === null || (int) $bloqueio['profissional_id'] === (int) $m['profissional_id']));
        $afectadas = [];
        foreach ($dentro as $m) {
            if ($m['estado'] === EstadoMarcacao::Reservada->value) {
                $this->reservas->libertar($m);
            } elseif (($feita = $this->servicoMarcacoes->retirarPeloPosto((int) $m['id'], $bloqueio['accao_marcacoes'] === 'MOVER')) !== null) {
                $afectadas[] = ['id' => (int) $feita['id'], 'codigo' => $feita['codigo'], 'nome' => $feita['nome_snapshot'], 'servico' => $feita['servico'],
                    'data' => $feita['data'], 'hora' => substr($feita['hora'], 0, 5), 'destino' => $feita['destino']];
            }
        }

        return ['id' => $id, 'afectadas' => $afectadas];
    }

    /**
     * @param array<string, mixed> $dados
     * @return array<string, mixed>
     */
    private function validar(array $dados, Ambito $ambito): array
    {
        $limpos = $this->validator->validar($dados, [
            'posto_id' => 'obrigatorio|inteiro',
            'servico_id' => 'inteiro',
            'balcao_id' => 'inteiro',
            'profissional_id' => 'inteiro',
            'inicio' => 'obrigatorio|data_hora',
            'fim' => 'obrigatorio|data_hora',
            'motivo' => 'obrigatorio|texto|min:3|max:255',
            'accao_marcacoes' => 'em:CANCELAR,MOVER',
        ]);
        $posto = (int) $limpos['posto_id'];
        if ($this->postos->porId($posto, $ambito) === null) {
            throw new ErroValidacao(['posto_id' => [t('validacao.em')]]);
        }
        if ($limpos['servico_id'] !== null && !isset($this->postos->servicosActivos($posto)[(int) $limpos['servico_id']])) {
            throw new ErroValidacao(['servico_id' => [t('bloqueio.servico_fora')]]);
        }
        if ($limpos['balcao_id'] !== null
            && $this->db->valor('SELECT 1 FROM balcoes WHERE id = ? AND posto_id = ?', [$limpos['balcao_id'], $posto]) === false) {
            throw new ErroValidacao(['balcao_id' => [t('bloqueio.balcao_fora')]]);
        }
        if ($limpos['profissional_id'] !== null) {
            if ($this->db->valor('SELECT 1 FROM horarios_profissional WHERE profissional_id = ? AND posto_id = ?', [$limpos['profissional_id'], $posto]) === false) {
                throw new ErroValidacao(['profissional_id' => [t('medico.fora_da_clinica')]]);
            }
            if ($limpos['balcao_id'] !== null) {
                throw new ErroValidacao(['balcao_id' => [t('medico.ou_consultorio')]]);
            }
        }
        if ($limpos['fim'] <= $limpos['inicio']) {
            throw new ErroValidacao(['fim' => [t('bloqueio.ordem')]]);
        }
        if (substr($limpos['fim'], 0, 10) < $this->gerador->hoje($posto)->format('Y-m-d')) {
            throw new ErroValidacao(['fim' => [t('bloqueio.passado')]]);
        }

        return $limpos;
    }

    /** Levanta o bloqueio e volta a abrir as horas. A linha apagada fica na auditoria. */
    public function apagar(int $id, Ambito $ambito): void
    {
        $antes = $this->db->linha('SELECT * FROM bloqueios WHERE id = ? AND ' . $ambito->sql('posto_id'), [$id]) ?? throw new NaoEncontrado();
        $this->db->transaccao(function () use ($id, $antes): void {
            $this->db->executar('DELETE FROM bloqueios WHERE id = ?', [$id]);
            $this->gerador->actualizarDias((int) $antes['posto_id'], substr($antes['inicio'], 0, 10), substr($antes['fim'], 0, 10));
            $this->auditoria->registar('bloqueio.apagado', 'bloqueios', $id, $antes);
        });
    }
}
