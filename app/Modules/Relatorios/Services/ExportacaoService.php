<?php

declare(strict_types=1);

namespace App\Modules\Relatorios\Services;

use App\Core\Config;
use App\Core\Database;
use App\Modules\Auditoria\Services\AuditoriaService;
use App\Modules\Auth\Repositories\FuncionarioRepository;
use App\Modules\Notificacoes\Services\NotificacaoService;
use App\Shared\Exceptions\NaoEncontrado;
use Psr\Log\LoggerInterface;
use Throwable;

/** Os relatórios pequenos saem logo. Os grandes são feitos pelo cron e avisa-se por email quando estão prontos. */
final class ExportacaoService
{
    public const LINHAS_IMEDIATAS = 50_000;
    public const DIAS_GUARDADA = 7;

    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly RelatorioService $relatorios,
        private readonly FuncionarioRepository $funcionarios,
        private readonly NotificacaoService $notificacoes,
        private readonly AuditoriaService $auditoria,
        private readonly LoggerInterface $log,
        private readonly int $limite = self::LINHAS_IMEDIATAS,
    ) {
    }

    /**
     * @param array<string, mixed> $dados
     * @param array<string, mixed> $funcionario
     * @return array{nome: string, conteudo: string}|null null se ficou para o cron
     */
    public function pedir(string $tipo, string $formato, array $dados, array $funcionario): ?array
    {
        $filtro = $this->relatorios->filtro($tipo, $formato, $dados, $funcionario);
        $this->auditoria->registar('relatorio.exportado', 'relatorios', null, null, ['tipo' => $tipo, 'formato' => $formato] + array_filter($filtro->valores(), static fn (string $v): bool => $v !== ''));
        if ($this->relatorios->linhas($tipo, $filtro) > $this->limite) {
            $this->db->inserir('exportacoes', ['funcionario_id' => $funcionario['id'], 'tipo' => $tipo, 'formato' => $formato, 'filtros' => json_encode($filtro->valores(), JSON_THROW_ON_ERROR)]);

            return null;
        }
        $ficheiro = self::pasta() . '/' . bin2hex(random_bytes(16)) . '.tmp';
        try {
            $this->relatorios->gravar($tipo, $formato, $filtro, $ficheiro);

            return ['nome' => $this->relatorios->nome($tipo, $formato, $filtro), 'conteudo' => (string) file_get_contents($ficheiro)];
        } finally {
            @unlink($ficheiro);
        }
    }

    /** @return int relatórios feitos */
    public function gerarPendentes(): int
    {
        // Se o processo morreu a meio, desiste ao fim de uma hora.
        $this->db->executar("UPDATE exportacoes SET estado = 'FALHOU' WHERE estado = 'A_GERAR' AND iniciado_em < NOW() - INTERVAL 1 HOUR");
        $feitos = 0;
        foreach ($this->db->linhas("SELECT * FROM exportacoes WHERE estado = 'PENDENTE' ORDER BY id LIMIT 3") as $e) {
            if ($this->db->executar("UPDATE exportacoes SET estado = 'A_GERAR', iniciado_em = NOW() WHERE id = ? AND estado = 'PENDENTE'", [$e['id']])->rowCount() === 1) {
                $feitos += $this->gerar($e) ? 1 : 0;
            }
        }

        return $feitos;
    }

    /** @param array<string, mixed> $e */
    private function gerar(array $e): bool
    {
        $ficheiro = bin2hex(random_bytes(16)) . ".{$e['formato']}";
        try {
            // Com as permissões de agora: podem ter mudado desde o pedido.
            $funcionario = $this->funcionarios->activo((int) $e['funcionario_id']) ?? throw new NaoEncontrado();
            $filtro = $this->relatorios->filtro($e['tipo'], $e['formato'], json_decode($e['filtros'], true), $funcionario);
            $this->relatorios->gravar($e['tipo'], $e['formato'], $filtro, self::pasta() . "/{$ficheiro}");
            $this->db->transaccao(function () use ($e, $ficheiro, $funcionario): void {
                $this->db->executar("UPDATE exportacoes SET estado = 'PRONTA', ficheiro = ?, pronto_em = NOW() WHERE id = ?", [$ficheiro, $e['id']]);
                $this->notificacoes->enfileirar('exportacao_pronta', 'EMAIL', $funcionario['email'], ['nome' => $funcionario['nome'], 'relatorio' => t("relatorio.{$e['tipo']}"),
                    'dias' => (string) self::DIAS_GUARDADA, 'link' => $this->config->get('app.url') . '/admin/relatorios'], unica: "exportacao:{$e['id']}");
            });

            return true;
        } catch (Throwable $erro) {
            $this->log->error('Falhou uma exportação', ['id' => $e['id'], 'erro' => $erro->getMessage()]);
            @unlink(self::pasta() . "/{$ficheiro}");
            $this->db->executar("UPDATE exportacoes SET estado = 'FALHOU' WHERE id = ?", [$e['id']]);

            return false;
        }
    }

    /** @return list<array<string, mixed>> */
    public function doFuncionario(int $funcionario): array
    {
        return $this->db->linhas('SELECT id, tipo, formato, filtros, estado, criado_em, pronto_em FROM exportacoes WHERE funcionario_id = ? ORDER BY id DESC LIMIT 20', [$funcionario]);
    }

    /** Só quem pediu a pode descarregar. @return array{nome: string, caminho: string} */
    public function ficheiro(int $id, int $funcionario): array
    {
        $e = $this->db->linha("SELECT tipo, formato, ficheiro, criado_em FROM exportacoes WHERE id = ? AND funcionario_id = ? AND estado = 'PRONTA'", [$id, $funcionario]) ?? throw new NaoEncontrado();
        $caminho = self::pasta() . "/{$e['ficheiro']}";
        if (!is_file($caminho)) {
            throw new NaoEncontrado();
        }

        return ['nome' => "siga-{$e['tipo']}-" . substr($e['criado_em'], 0, 10) . ".{$e['formato']}", 'caminho' => $caminho];
    }

    /** Têm dados pessoais: não ficam no servidor mais tempo do que o preciso. */
    public function apagarAntigas(): int
    {
        $antigas = $this->db->linhas('SELECT id, ficheiro FROM exportacoes WHERE criado_em < NOW() - INTERVAL ? DAY', [self::DIAS_GUARDADA]);
        foreach ($antigas as $e) {
            if ($e['ficheiro'] !== null && is_file($caminho = self::pasta() . "/{$e['ficheiro']}")) {
                unlink($caminho);
            }
            $this->db->executar('DELETE FROM exportacoes WHERE id = ?', [$e['id']]);
        }

        return count($antigas);
    }

    private static function pasta(): string
    {
        return dirname(__DIR__, 4) . '/storage/exportacoes';
    }
}
