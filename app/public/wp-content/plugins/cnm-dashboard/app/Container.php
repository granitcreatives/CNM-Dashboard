<?php
namespace CNM\Dashboard\App;

use Exception;
use ReflectionClass;

/**
 * Dependency Injection & IoC Container
 * 
 * Manages class bindings, singletons, and resolves constructor dependencies.
 */
class Container {
    /**
     * The array of registered bindings.
     *
     * @var array
     */
    protected array $bindings = [];

    /**
     * The array of resolved singleton instances.
     *
     * @var array
     */
    protected array $instances = [];

    /**
     * The active global container instance.
     *
     * @var Container|null
     */
    protected static ?Container $instance = null;

    /**
     * Get the active global container instance (Singleton).
     *
     * @return Container
     */
    public static function getInstance(): Container {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Register a class binding in the container.
     *
     * @param string $abstract
     * @param mixed $concrete
     * @param bool $shared
     * @return void
     */
    public function bind(string $abstract, $concrete = null, bool $shared = false): void {
        if ($concrete === null) {
            $concrete = $abstract;
        }
        $this->bindings[$abstract] = [
            'concrete' => $concrete,
            'shared' => $shared,
        ];
    }

    /**
     * Register a class binding as a singleton in the container.
     *
     * @param string $abstract
     * @param mixed $concrete
     * @return void
     */
    public function singleton(string $abstract, $concrete = null): void {
        $this->bind($abstract, $concrete, true);
    }

    /**
     * Check if a binding exists.
     *
     * @param string $abstract
     * @return bool
     */
    public function has(string $abstract): bool {
        return isset($this->bindings[$abstract]) || isset($this->instances[$abstract]);
    }

    /**
     * Check if a binding exists (alias of has).
     *
     * @param string $abstract
     * @return bool
     */
    public function bound(string $abstract): bool {
        return $this->has($abstract);
    }

    /**
     * Remove a registered binding and any resolved instance.
     *
     * @param string $abstract
     * @return void
     */
    public function unbind(string $abstract): void {
        unset($this->bindings[$abstract], $this->instances[$abstract]);
    }

    /**
     * Register an existing instance as shared in the container.
     *
     * @param string $abstract
     * @param mixed  $instance
     * @return void
     */
    public function instance(string $abstract, $instance): void {
        $this->instances[$abstract] = $instance;
    }

    /**
     * Retrieve an instance from the container (alias of make).
     *
     * @param string $abstract
     * @return mixed
     * @throws Exception
     */
    public function get(string $abstract) {
        return $this->make($abstract);
    }

    /**
     * Resolve the given type from the container.
     *
     * @param string $abstract
     * @return mixed
     * @throws Exception
     */
    public function make(string $abstract) {
        if (isset($this->instances[$abstract])) {
            return $this->instances[$abstract];
        }

        $concrete = $abstract;
        $shared = false;

        if (isset($this->bindings[$abstract])) {
            $concrete = $this->bindings[$abstract]['concrete'];
            $shared = $this->bindings[$abstract]['shared'];
        }

        if (is_object($concrete) && !($concrete instanceof \Closure)) {
            $object = $concrete;
        } elseif ($concrete instanceof \Closure) {
            $object = $concrete($this);
        } else {
            $object = $this->resolve($concrete);
        }

        if ($shared) {
            $this->instances[$abstract] = $object;
        }

        return $object;
    }

    /**
     * Resolve a concrete class using Reflection.
     *
     * @param string $concrete
     * @return mixed
     * @throws Exception
     */
    protected function resolve(string $concrete) {
        if (!class_exists($concrete)) {
            throw new Exception("Target class [$concrete] does not exist.");
        }

        $reflector = new ReflectionClass($concrete);

        if (!$reflector->isInstantiable()) {
            throw new Exception("Target class [$concrete] is not instantiable.");
        }

        $constructor = $reflector->getConstructor();

        if ($constructor === null) {
            return new $concrete();
        }

        $parameters = $constructor->getParameters();
        $dependencies = $this->resolveDependencies($parameters);

        return $reflector->newInstanceArgs($dependencies);
    }

    /**
     * Resolve constructor dependencies.
     *
     * @param array $parameters
     * @return array
     * @throws Exception
     */
    protected function resolveDependencies(array $parameters): array {
        $dependencies = [];

        foreach ($parameters as $parameter) {
            $dependency = $parameter->getType();

            if ($dependency === null) {
                if ($parameter->isDefaultValueAvailable()) {
                    $dependencies[] = $parameter->getDefaultValue();
                } else {
                    throw new Exception("Unresolvable dependency resolved for [{$parameter->getName()}].");
                }
            } else {
                $depName = $dependency->getName();
                if ($this->bound($depName)) {
                    $dependencies[] = $this->make($depName);
                } elseif ($parameter->isDefaultValueAvailable()) {
                    $dependencies[] = $parameter->getDefaultValue();
                } else {
                    $dependencies[] = $this->make($depName);
                }
            }
        }

        return $dependencies;
    }
}
