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
use App\Shared\Fotografia;
use App\Shared\Horario;
use App\Shared\Pagina;
use App\Shared\Repetidos;

/**
 * Médicos (RF-72, RF-73): dados, consultas que fazem e horário em cada clínica.
 *
 * Quem só gere algumas clínicas vê os médicos que lá atendem e os que ainda não atendem em lado nenhum. Se um médico também
 * atender noutra clínica, só lhe pode mudar o horário nas suas.
 */
final class ProfissionalService
{
    private const LUGARES = 'SELECT h.posto_id FROM horarios_profissional h WHERE h.profissional_id = pr.id';

    public function __construct(
        private readonly Database $db,
        private readonly Validator $validator,
        private readonly AuditoriaService $auditoria,
        private readonly PostoRepository $postos,
        private readonly GeradorVagas $gerador,
    ) {
    }

    /** @param array<string, mixed> $filtros q, servico_id, posto_id, estado (inactivos), pagina */
    public function listar(array $filtros, Ambito $ambito): Pagina
    {
        [$onde, $parametros] = self::filtrar($filtros, $ambito);
        $onde .= ' AND pr.activo = ' . (($filtros['estado'] ?? '') === 'inactivos' ? '0' : '1');

        return Pagina::ler(
            $this->db,
            "pr.id, pr.nome, pr.especialidade, pr.numero_ordem, pr.fotografia, pr.activo,
                (SELECT GROUP_CONCAT(s.nome ORDER BY s.nome SEPARATOR ', ') FROM profissional_servicos ps JOIN servicos s ON s.id = ps.servico_id WHERE ps.profissional_id = pr.id) AS servicos,
                (SELECT GROUP_CONCAT(p.nome ORDER BY p.nome SEPARATOR ', ') FROM postos p WHERE p.id IN (" . self::LUGARES . ')) AS postos',
            "FROM profissionais pr WHERE {$onde}",
            'pr.nome, pr.id',
            $parametros,
            $filtros['pagina'] ?? 1,
        );
    }

    /** @param array<string, mixed> $filtros @return array{activos: int, inactivos: int} */
    public function contas(array $filtros, Ambito $ambito): array
    {
        [$onde, $parametros] = self::filtrar($filtros, $ambito);
        $total = $this->db->linha("SELECT COALESCE(SUM(pr.activo = 1), 0) AS activos, COALESCE(SUM(pr.activo = 0), 0) AS inactivos FROM profissionais pr WHERE {$onde}", $parametros) ?? [];

        return ['activos' => (int) ($total['activos'] ?? 0), 'inactivos' => (int) ($total['inactivos'] ?? 0)];
    }

    /** @param array<string, mixed> $filtros @return array{string, list<string>} */
    private static function filtrar(array $filtros, Ambito $ambito): array
    {
        $onde = self::visivel($ambito);
        $parametros = [];
        if (($q = texto_ou_nulo($filtros['q'] ?? null)) !== null) {
            $onde .= ' AND (pr.nome LIKE ? OR pr.especialidade LIKE ? OR pr.numero_ordem LIKE ?)';
            array_push($parametros, ...array_fill(0, 3, Database::contem($q)));
        }
        foreach (['servico_id' => 'EXISTS (SELECT 1 FROM profissional_servicos x WHERE x.profissional_id = pr.id AND x.servico_id = ?)', 'posto_id' => '? IN (' . self::LUGARES . ')'] as $nome => $sql) {
            if (ctype_digit($valor = (string) texto_ou_nulo($filtros[$nome] ?? null))) {
                $onde .= " AND {$sql}";
                $parametros[] = $valor;
            }
        }

        return [$onde, $parametros];
    }

    /** @return array<string, mixed> com `servicos` e `postos` (ids), `horas` por posto, `lugares` para mostrar e `pode_gerir` */
    public function obter(int $id, Ambito $ambito): array
    {
        $p = $this->db->linha('SELECT pr.*, f.nome AS conta FROM profissionais pr LEFT JOIN funcionarios f ON f.id = pr.funcionario_id WHERE pr.id = ? AND ' . self::visivel($ambito), [$id])
            ?? throw new NaoEncontrado();
        $p['servicos'] = $this->ids('SELECT servico_id AS id FROM profissional_servicos WHERE profissional_id = ? ORDER BY servico_id', $id);
        $p['lugares'] = array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'nome' => $l['nome'], 'horas' => (float) $l['horas'], 'meu' => $ambito->permite((int) $l['id'])], $this->db->linhas(
            'SELECT p.id, p.nome, SUM(TIME_TO_SEC(h.hora_fim) - TIME_TO_SEC(h.hora_inicio)) / 3600 AS horas FROM horarios_profissional h JOIN postos p ON p.id = h.posto_id
              WHERE h.profissional_id = ? GROUP BY p.id, p.nome ORDER BY p.nome',
            [$id],
        ));
        $p['horas'] = array_column($p['lugares'], 'horas', 'id');
        $p['postos'] = array_map(intval(...), array_keys($p['horas']));
        $p['pode_gerir'] = array_filter($p['postos'], static fn (int $posto): bool => !$ambito->permite($posto)) === [];

        return $p;
    }

    /** Consultas que se marcam com médico. @return array<int, string> id => nome */
    public function servicos(): array
    {
        return array_column($this->db->linhas('SELECT id, nome FROM servicos WHERE activo = 1 AND com_profissional = 1 ORDER BY nome'), 'nome', 'id');
    }

    /** Contas que ainda não são de outro médico. @return array<int, string> id => nome e email */
    public function contasLivres(Ambito $ambito, ?int $medico): array
    {
        return array_column($this->db->linhas(
            "SELECT f.id, CONCAT(f.nome, ' (', f.email, ')') AS nome FROM funcionarios f
              WHERE f.activo = 1 AND NOT EXISTS (SELECT 1 FROM profissionais o WHERE o.funcionario_id = f.id AND o.id <> ?)
                AND EXISTS (SELECT 1 FROM perfil_permissoes pp JOIN permissoes pe ON pe.id = pp.permissao_id WHERE pp.perfil_id = f.perfil_id AND pe.chave = 'fila.atender')"
            . ($ambito->global() ? '' : ' AND EXISTS (SELECT 1 FROM funcionario_postos v WHERE v.funcionario_id = f.id AND ' . $ambito->sql('v.posto_id') . ')') . ' ORDER BY f.nome, f.id',
            [$medico ?? 0],
        ), 'nome', 'id');
    }

    /** @param array<string, mixed> $dados */
    public function criar(array $dados, Ambito $ambito): int
    {
        return $this->gravar(null, $dados, $ambito);
    }

    /** @param array<string, mixed> $dados */
    public function actualizar(int $id, array $dados, Ambito $ambito): void
    {
        $this->gravar($id, $dados, $ambito);
    }

    /** @param array<string, mixed> $dados */
    private function gravar(?int $id, array $dados, Ambito $ambito): int
    {
        $antes = $id === null ? null : $this->gerivel($id, $ambito);
        $limpos = $this->validator->validar($dados, [
            'nome' => 'obrigatorio|texto|min:3|max:150',
            'especialidade' => 'texto|max:100',
            'numero_ordem' => 'texto|max:30',
            'funcionario_id' => 'inteiro',
        ]);
        $limpos['funcionario_id'] = $limpos['funcionario_id'] === null ? null : (int) $limpos['funcionario_id'];
        // A conta que já tinha continua a servir, mesmo que quem está a gravar não a possa escolher.
        if ($limpos['funcionario_id'] !== null && $limpos['funcionario_id'] !== (int) ($antes['funcionario_id'] ?? 0) && !isset($this->contasLivres($ambito, $id)[$limpos['funcionario_id']])) {
            throw new ErroValidacao(['funcionario_id' => [t('medico.conta_ocupada')]]);
        }
        $servicos = $this->escolhidos($dados['servicos'] ?? [], $antes['servicos'] ?? []);

        $foto = is_string($dados['fotografia'] ?? null) ? $dados['fotografia'] : '';
        $antiga = $antes['fotografia'] ?? null;
        $limpos['fotografia'] = match ($foto) { '' => $antiga, 'retirar' => null, default => Fotografia::guardar($foto) };

        try {
            $id = Repetidos::traduzir(['profissionais.numero_ordem' => ['numero_ordem', 'medico.numero_repetido'], 'profissionais.funcionario_id' => ['funcionario_id', 'medico.conta_ocupada']],
                fn (): int => $this->db->transaccao(function () use ($id, $antes, $limpos, $servicos): int {
                    $nomes = fn (array $ids): string => implode(', ', array_intersect_key($this->nomes($ids), array_flip($ids)));
                    if ($antes === null) {
                        $id = $this->db->inserir('profissionais', $limpos);
                        $this->auditoria->registar('profissional.criado', 'profissionais', $id, null, $limpos + ['servicos' => $nomes($servicos)]);
                    } else {
                        $this->db->actualizar('profissionais', (int) $id, $limpos);
                        $this->auditoria->registarDiferencas('profissional.actualizado', 'profissionais', (int) $id, ['servicos' => $nomes($antes['servicos'])] + $antes, $limpos + ['servicos' => $nomes($servicos)]);
                    }
                    if ($servicos !== ($antes['servicos'] ?? [])) {
                        $this->db->executar('DELETE FROM profissional_servicos WHERE profissional_id = ?', [$id]);
                        foreach ($servicos as $servico) {
                            $this->db->inserir('profissional_servicos', ['profissional_id' => $id, 'servico_id' => $servico]);
                        }
                        $this->refazerVagas($antes['postos'] ?? []);
                    }

                    return (int) $id;
                }));
        } catch (\Throwable $erro) {
            if ($limpos['fotografia'] !== null && $limpos['fotografia'] !== $antiga) {
                Fotografia::apagar($limpos['fotografia']);
            }
            throw $erro;
        }
        if ($antiga !== null && $limpos['fotografia'] !== $antiga) {
            Fotografia::apagar($antiga);
        }

        return $id;
    }

    public function definirActivo(int $id, bool $activo, Ambito $ambito): void
    {
        $p = $this->gerivel($id, $ambito);
        $this->db->transaccao(function () use ($id, $activo, $p): void {
            $this->trancar($p['postos'], $id);
            $marcadas = $activo ? 0 : (int) $this->db->valor(
                "SELECT COUNT(*) FROM marcacoes WHERE profissional_id = ? AND (estado IN ('EM_FILA', 'EM_ATENDIMENTO') OR (estado = 'CONFIRMADA' AND TIMESTAMP(data, hora) >= NOW()))",
                [$id],
            );
            if ($marcadas > 0) {
                throw new ErroDominio('TEM_MARCACOES', t('medico.tem_marcacoes', ['n' => $marcadas]));
            }
            if ($this->db->executar('UPDATE profissionais SET activo = ? WHERE id = ? AND activo <> ?', [(int) $activo, $id, (int) $activo])->rowCount() !== 1) {
                return; // duplo clique
            }
            $this->auditoria->registar($activo ? 'profissional.activado' : 'profissional.desactivado', 'profissionais', $id);
            $this->refazerVagas($p['postos']);
        });
    }

    /** @return array<int, list<array{string, string}>> */
    public function horario(int $id, int $posto): array
    {
        return Horario::deLinhas($this->db->linhas(
            'SELECT dia_semana, hora_inicio, hora_fim FROM horarios_profissional WHERE profissional_id = ? AND posto_id = ? ORDER BY dia_semana, hora_inicio',
            [$id, $posto],
        ));
    }

    /** RF-73: dentro do horário da clínica, e sem estar em dois sítios ao mesmo tempo. @param array<string, mixed> $dados */
    public function definirHorario(int $id, int $posto, array $dados, Ambito $ambito): void
    {
        $this->obter($id, $ambito);
        if (!isset($this->postos->activos($ambito, true)[$posto])) {
            throw new NaoEncontrado();
        }
        $horario = Horario::validar($dados['horario'] ?? null);

        $this->db->transaccao(function () use ($id, $posto, $horario): void {
            $this->trancar([$posto], $id);
            $aberto = $this->postos->horario($posto);
            $outros = [];
            foreach ($this->db->linhas('SELECT h.dia_semana, h.hora_inicio, h.hora_fim, p.nome FROM horarios_profissional h JOIN postos p ON p.id = h.posto_id WHERE h.profissional_id = ? AND h.posto_id <> ?', [$id, $posto]) as $l) {
                $outros[(int) $l['dia_semana']][] = $l;
            }
            $erros = [];
            foreach ($horario as $dia => $intervalos) {
                if (Horario::cruzar($intervalos, $aberto[$dia]) !== $intervalos) {
                    $erros["horario.{$dia}"] = [$aberto[$dia] === [] ? t('medico.clinica_fechada') : t('medico.fora_do_horario', ['horas' => Horario::texto($aberto[$dia])])];
                    continue;
                }
                foreach ($outros[$dia] ?? [] as $l) {
                    $la = [substr($l['hora_inicio'], 0, 5), substr($l['hora_fim'], 0, 5)];
                    if (Horario::cruzar($intervalos, [$la]) !== []) {
                        $erros["horario.{$dia}"] = [t('medico.noutra_clinica', ['clinica' => $l['nome'], 'horas' => Horario::texto([$la])])];
                    }
                }
            }
            if ($erros !== []) {
                throw new ErroValidacao($erros);
            }

            $antes = $this->horario($id, $posto);
            if ($antes === $horario) {
                return;
            }
            $this->db->executar('DELETE FROM horarios_profissional WHERE profissional_id = ? AND posto_id = ?', [$id, $posto]);
            foreach ($horario as $dia => $intervalos) {
                foreach ($intervalos as [$inicio, $fim]) {
                    $this->db->inserir('horarios_profissional', ['profissional_id' => $id, 'posto_id' => $posto, 'dia_semana' => $dia, 'hora_inicio' => $inicio, 'hora_fim' => $fim]);
                }
            }
            $this->auditoria->registar('profissional.horario_alterado', 'profissionais', $id, ['posto_id' => $posto] + $antes, ['posto_id' => $posto] + $horario);
            $this->gerador->actualizarPosto($posto);
        });
    }

    /** Pela ordem das marcações: primeiro os postos, depois o médico. @param list<int> $postos */
    private function trancar(array $postos, int $medico): void
    {
        sort($postos);
        foreach ($postos as $posto) {
            $this->db->linha('SELECT id FROM postos WHERE id = ? FOR UPDATE', [$posto]);
        }
        $this->db->linha('SELECT id FROM profissionais WHERE id = ? FOR UPDATE', [$medico]);
    }

    /** @param list<int> $postos */
    private function refazerVagas(array $postos): void
    {
        sort($postos);
        foreach ($postos as $posto) {
            if ($this->db->valor('SELECT 1 FROM postos WHERE id = ? AND activo = 1', [$posto]) !== false) {
                $this->gerador->actualizarPosto($posto);
            }
        }
    }

    /** @return array<string, mixed> */
    private function gerivel(int $id, Ambito $ambito): array
    {
        $p = $this->obter($id, $ambito);

        return $p['pode_gerir'] ? $p : throw new ErroDominio('SEM_PERMISSAO', t('medico.sem_poder'), 403);
    }

    /** As consultas válidas do formulário, mais as que já tinha e que não aparecem lá. @param list<int> $tinha @return list<int> */
    private function escolhidos(mixed $lista, array $tinha): array
    {
        $possiveis = array_keys($this->servicos());
        $pedidos = array_map(intval(...), array_filter(is_array($lista) ? $lista : [], static fn (mixed $v): bool => is_scalar($v) && ctype_digit((string) $v)));
        $ids = array_values(array_unique([...array_intersect($pedidos, $possiveis), ...array_diff($tinha, $possiveis)]));
        sort($ids);
        if ($ids === []) {
            throw new ErroValidacao(['servicos' => [t('medico.sem_consultas')]]);
        }

        return $ids;
    }

    /** @param list<int> $servicos @return array<int, string> */
    private function nomes(array $servicos): array
    {
        return $servicos === [] ? [] : array_column($this->db->linhas('SELECT id, nome FROM servicos WHERE id IN (' . implode(',', $servicos) . ') ORDER BY nome'), 'nome', 'id');
    }

    private static function visivel(Ambito $ambito): string
    {
        return $ambito->global() ? '1 = 1' : '(NOT EXISTS (' . self::LUGARES . ') OR EXISTS (' . self::LUGARES . ' AND ' . $ambito->sql('h.posto_id') . '))';
    }

    /** @return list<int> */
    private function ids(string $sql, int ...$parametros): array
    {
        return array_map(intval(...), array_column($this->db->linhas($sql, $parametros), 'id'));
    }
}
