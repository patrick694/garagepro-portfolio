<?php

declare(strict_types=1);

namespace GaragePro\Core;

/**
 * Lightweight DI Container (PSR-11 compatible interface).
 *
 * Supports:
 * - Singleton registration (shared instances)
 * - Factory registration (new instance per get())
 * - Auto-wiring via reflection (constructor injection)
 * - Interface → implementation binding
 */
class Container
{
    private static ?self $instance = null;

    /** @var array<string, callable> Factories for lazy creation */
    private array $factories = [];

    /** @var array<string, mixed> Resolved singletons */
    private array $singletons = [];

    /** @var array<string, bool> Which registrations are shared (singleton) */
    private array $shared = [];

    /** @var array<string, string> Interface → implementation aliases */
    private array $aliases = [];

    private function __construct()
    {
    }

    /**
     * Get the global container instance.
     */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Reset container (for testing).
     */
    public static function reset(): void
    {
        self::$instance = null;
    }

    /**
     * Register a shared (singleton) service.
     */
    public function singleton(string $id, callable|string|null $factory = null): void
    {
        $this->shared[$id] = true;

        if ($factory === null) {
            // Self-binding: auto-wire when requested
            $this->factories[$id] = fn() => $this->build($id);
        } elseif (is_string($factory)) {
            // Alias: resolve another class
            $this->aliases[$id] = $factory;
        } else {
            $this->factories[$id] = $factory;
        }
    }

    /**
     * Register a factory (new instance each time).
     */
    public function bind(string $id, callable|string|null $factory = null): void
    {
        $this->shared[$id] = false;

        if ($factory === null) {
            $this->factories[$id] = fn() => $this->build($id);
        } elseif (is_string($factory)) {
            $this->aliases[$id] = $factory;
        } else {
            $this->factories[$id] = $factory;
        }
    }

    /**
     * Store an already-resolved instance.
     */
    public function instance(string $id, mixed $value): void
    {
        $this->singletons[$id] = $value;
        $this->shared[$id] = true;
    }

    /**
     * Resolve a service from the container.
     */
    public function get(string $id): mixed
    {
        // Already resolved as singleton?
        if (isset($this->singletons[$id])) {
            return $this->singletons[$id];
        }

        // Alias?
        if (isset($this->aliases[$id])) {
            return $this->get($this->aliases[$id]);
        }

        // Has a factory?
        if (isset($this->factories[$id])) {
            $instance = ($this->factories[$id])($this);

            if ($this->shared[$id] ?? false) {
                $this->singletons[$id] = $instance;
            }

            return $instance;
        }

        // Auto-wire: try to build it
        if (class_exists($id)) {
            $instance = $this->build($id);

            // Cache if it was registered as shared
            if ($this->shared[$id] ?? false) {
                $this->singletons[$id] = $instance;
            }

            return $instance;
        }

        throw new \RuntimeException("Container: service '{$id}' not found");
    }

    /**
     * Check if a service is registered.
     */
    public function has(string $id): bool
    {
        return isset($this->singletons[$id])
            || isset($this->factories[$id])
            || isset($this->aliases[$id])
            || class_exists($id);
    }

    /**
     * Auto-wire: build a class by inspecting its constructor.
     */
    private function build(string $class): object
    {
        if (!class_exists($class)) {
            throw new \RuntimeException("Container: cannot auto-wire '{$class}' — class not found");
        }

        $reflector = new \ReflectionClass($class);

        if (!$reflector->isInstantiable()) {
            throw new \RuntimeException("Container: '{$class}' is not instantiable");
        }

        $constructor = $reflector->getConstructor();

        // No constructor = no dependencies
        if ($constructor === null) {
            return new $class();
        }

        $params = $constructor->getParameters();
        $args = [];

        foreach ($params as $param) {
            $type = $param->getType();

            if ($type instanceof \ReflectionNamedType && !$type->isBuiltin()) {
                // Resolve typed dependency
                try {
                    $args[] = $this->get($type->getName());
                } catch (\RuntimeException $e) {
                    if ($param->isDefaultValueAvailable()) {
                        $args[] = $param->getDefaultValue();
                    } elseif ($type->allowsNull()) {
                        $args[] = null;
                    } else {
                        throw $e;
                    }
                }
            } elseif ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
            } elseif ($param->allowsNull()) {
                $args[] = null;
            } else {
                throw new \RuntimeException(
                    "Container: cannot resolve parameter '{$param->getName()}' for '{$class}'"
                );
            }
        }

        return $reflector->newInstanceArgs($args);
    }
}
