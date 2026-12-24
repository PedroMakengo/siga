<?php

declare(strict_types=1);

namespace App\Modules\Metricas\Services;

use App\Shared\Ambito;
use App\Shared\Exceptions\ErroValidacao;
use App\Shared\Exceptions\NaoEncontrado;
use DateTimeImmutable;

/** Período, província, posto e serviço escolhidos, sempre dentro dos postos a que o funcionário tem acesso. */
final class Filtro
{
    public const MAXIMO_DIAS = 366;
    private const OMISSAO_DIAS = 30;

    private function __construct(
        public readonly Ambito $ambito,
        public readonly string $de,
        public readonly string $ate,
        public readonly ?string $provincia = null,
        public readonly ?int $posto = null,
        public readonly ?int $servico = null,
    ) {
    }

    /** @param array<string, mixed> $dados de, ate, provincia, posto_id, servico_id. Sem datas, são os últimos 30 dias */
    public static function ler(array $dados, Ambito $ambito): self
    {
        $hoje = new DateTimeImmutable('today');
        $ate = self::data($dados, 'ate') ?? $hoje;
        $de = self::data($dados, 'de') ?? min($ate, $hoje)->modify('-' . (self::OMISSAO_DIAS - 1) . ' days');
        if ($de > $ate) {
            throw new ErroValidacao(['de' => [t('metricas.datas_trocadas')]]);
        }
        if ($de->diff($ate)->days >= self::MAXIMO_DIAS) {
            throw new ErroValidacao(['de' => [t('metricas.periodo_maximo')]]);
        }
        $posto = self::id($dados, 'posto_id');
        if ($posto !== null && !$ambito->permite($posto)) {
            throw new NaoEncontrado();
        }

        return new self($ambito, $de->format('Y-m-d'), $ate->format('Y-m-d'), texto_ou_nulo($dados['provincia'] ?? null), $posto, self::id($dados, 'servico_id'));
    }

    public function dias(): int
    {
        return (int) (new DateTimeImmutable($this->de))->diff(new DateTimeImmutable($this->ate))->days + 1;
    }

    /** O período com os mesmos dias que acaba na véspera deste. */
    public function anterior(): self
    {
        $n = $this->dias();
        $recuar = static fn (string $data): string => (new DateTimeImmutable($data))->modify("-{$n} days")->format('Y-m-d');

        return new self($this->ambito, $recuar($this->de), $recuar($this->ate), $this->provincia, $this->posto, $this->servico);
    }

    /**
     * Condição para uma tabela com `data`, `posto_id` e, se houver, `servico_id`, ligada a `postos p`.
     *
     * @return array{string, list<mixed>}
     */
    public function sql(string $t, bool $comServico = true): array
    {
        [$onde, $parametros] = $this->sqlPostos();
        $onde = "{$t}.data BETWEEN ? AND ? AND {$onde}";
        array_unshift($parametros, $this->de, $this->ate);
        if ($comServico && $this->servico !== null) {
            $onde .= " AND {$t}.servico_id = ?";
            $parametros[] = $this->servico;
        }

        return [$onde, $parametros];
    }

    /** @return array{string, list<mixed>} */
    public function sqlPostos(): array
    {
        $onde = $this->ambito->sql('p.id');
        $parametros = [];
        foreach (['p.id' => $this->posto, 'p.provincia' => $this->provincia] as $coluna => $valor) {
            if ($valor !== null) {
                $onde .= " AND {$coluna} = ?";
                $parametros[] = $valor;
            }
        }

        return [$onde, $parametros];
    }

    /** @return array<string, string> como vai no endereço */
    public function valores(): array
    {
        return ['de' => $this->de, 'ate' => $this->ate, 'provincia' => (string) $this->provincia, 'posto_id' => (string) $this->posto, 'servico_id' => (string) $this->servico];
    }

    /** @param array<string, mixed> $dados */
    private static function data(array $dados, string $campo): ?DateTimeImmutable
    {
        $texto = texto_ou_nulo($dados[$campo] ?? null);
        if ($texto === null) {
            return null;
        }
        $data = DateTimeImmutable::createFromFormat('!Y-m-d', $texto);
        if ($data === false || $data->format('Y-m-d') !== $texto) {
            throw new ErroValidacao([$campo => [t('validacao.data')]]);
        }

        return $data;
    }

    /** @param array<string, mixed> $dados */
    private static function id(array $dados, string $campo): ?int
    {
        $texto = texto_ou_nulo($dados[$campo] ?? null);
        if ($texto !== null && (!ctype_digit($texto) || strlen($texto) > 18)) {
            throw new ErroValidacao([$campo => [t('validacao.inteiro')]]);
        }

        return $texto === null ? null : (int) $texto;
    }
}
