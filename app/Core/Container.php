<?php

declare(strict_types=1);

namespace App\Core;

use ReflectionClass;
use ReflectionNamedType;
use RuntimeException;

/** Contentor de dependências mínimo: resolve os construtores pelos tipos. */
final class Container
{
    /** @var array<string, object> */
    private array $instancias = [];

    /** @var array<string, callable(self): object> */
    private array $fabricas = [];

    public function __construct()
    {
        $this->instancias[self::class] = $this;
    }

    public function instancia(string $classe, object $objecto): void
    {
        $this->instancias[$classe] = $objecto;
    }

    /** @param callable(self): object $fabrica */
    public function fabrica(string $classe, callable $fabrica): void
    {
        $this->fabricas[$classe] = $fabrica;
    }

    /**
     * @template T of object
     * @param class-string<T> $classe
     * @return T
     */
    public function get(string $classe): object
    {
        /** @var T */
        return $this->instancias[$classe] ??= isset($this->fabricas[$classe])
            ? ($this->fabricas[$classe])($this)
            : $this->construir($classe);
    }

    private function construir(string $classe): object
    {
        if (!class_exists($classe)) {
            throw new RuntimeException("Classe não encontrada: {$classe}");
        }

        $argumentos = [];
        foreach ((new ReflectionClass($classe))->getConstructor()?->getParameters() ?? [] as $parametro) {
            $tipo = $parametro->getType();
            if ($tipo instanceof ReflectionNamedType && !$tipo->isBuiltin()) {
                $argumentos[] = $this->get($tipo->getName());
            } elseif ($parametro->isDefaultValueAvailable()) {
                $argumentos[] = $parametro->getDefaultValue();
            } else {
                throw new RuntimeException("Não sei resolver \${$parametro->getName()} de {$classe}");
            }
        }

        return new $classe(...$argumentos);
    }
}
