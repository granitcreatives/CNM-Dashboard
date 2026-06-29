<?php
namespace CNM\Dashboard\App\Modules;

use Exception;
use CNM\Dashboard\App\Container;
use CNM\Dashboard\App\Config;

/**
 * Module Manager
 * 
 * Manages the lifecycle, sorting, and dependencies of active feature modules.
 */
class ModuleManager {
    /**
     * The Container instance.
     *
     * @var Container
     */
    protected Container $container;

    /**
     * The Config instance.
     *
     * @var Config
     */
    protected Config $config;

    /**
     * Registered modules instances.
     *
     * @var array
     */
    protected array $modules = [];

    /**
     * Booted modules list.
     *
     * @var array
     */
    protected array $booted = [];

    /**
     * Constructor.
     *
     * @param Container $container
     * @param Config    $config
     */
    public function __construct(Container $container, Config $config) {
        $this->container = $container;
        $this->config = $config;
    }

    /**
     * Load, register, and boot all configured active modules.
     *
     * @return void
     * @throws Exception
     */
    public function bootstrap(): void {
        $activeModules = $this->config->get('modules.active', []);
        
        // 1. Instantiation
        foreach ($activeModules as $moduleKey => $isEnabled) {
            if (!$isEnabled) {
                continue;
            }

            $class = $this->getModuleClassName($moduleKey);
            if (!class_exists($class)) {
                // Fail gracefully if class doesn't exist
                error_log("CNM Module Manager warning: Module class [{$class}] not found.");
                continue;
            }

            $module = new $class($this->container);
            if ($module instanceof ModuleInterface) {
                $this->modules[$module->getName()] = $module;
            }
        }

        // 2. Sort by dependencies
        $sortedModules = $this->sortModules($this->modules);

        // 3. Register Services
        foreach ($sortedModules as $module) {
            try {
                $module->register();
            } catch (Exception $e) {
                error_log("CNM Module Manager: Failed to register [{$module->getName()}]: " . $e->getMessage());
            }
        }

        // 4. Boot Modules
        foreach ($sortedModules as $module) {
            try {
                $module->boot();
                $this->booted[$module->getName()] = true;
            } catch (Exception $e) {
                error_log("CNM Module Manager: Failed to boot [{$module->getName()}]: " . $e->getMessage());
            }
        }
    }

    /**
     * Convert module kebab-case key to fully-qualified class name.
     *
     * @param string $key
     * @return string
     */
    protected function getModuleClassName(string $key): string {
        if ($key === 'predicted-rank') {
            return 'CNM\\Dashboard\\Modules\\PredictedRankEngine\\PredictedRankModule';
        }
        if ($key === 'potential-rank') {
            return 'CNM\\Dashboard\\Modules\\PotentialRankEngine\\PotentialRankModule';
        }

        $parts = explode('-', $key);
        $pascalParts = array_map('ucfirst', $parts);
        $pascalKey = implode('', $pascalParts);

        return 'CNM\\Dashboard\\Modules\\' . $pascalKey . '\\' . $pascalKey . 'Module';
    }

    /**
     * Topologically sort modules based on dependencies.
     *
     * @param array $modules
     * @return array
     * @throws Exception
     */
    protected function sortModules(array $modules): array {
        $sorted = [];
        $resolved = [];
        $seen = [];

        foreach ($modules as $name => $module) {
            $this->resolveDependencies($module, $modules, $resolved, $seen, $sorted);
        }

        return $sorted;
    }

    /**
     * Resolve dependencies recursively (DFS).
     *
     * @param ModuleInterface $module
     * @param array           $allModules
     * @param array           $resolved
     * @param array           $seen
     * @param array           $sorted
     * @return void
     * @throws Exception
     */
    protected function resolveDependencies(
        ModuleInterface $module,
        array $allModules,
        array &$resolved,
        array &$seen,
        array &$sorted
    ): void {
        $name = $module->getName();

        if (isset($resolved[$name])) {
            return;
        }

        if (isset($seen[$name])) {
            throw new Exception("Circular dependency detected in module: {$name}");
        }

        $seen[$name] = true;

        foreach ($module->getDependencies() as $dependencyName) {
            if (!isset($allModules[$dependencyName])) {
                throw new Exception("Missing dependency [{$dependencyName}] required by module [{$name}].");
            }
            $this->resolveDependencies($allModules[$dependencyName], $allModules, $resolved, $seen, $sorted);
        }

        unset($seen[$name]);
        $resolved[$name] = true;
        $sorted[$name] = $module;
    }

    /**
     * Check if a module is booted.
     *
     * @param string $name
     * @return bool
     */
    public function isBooted(string $name): bool {
        return isset($this->booted[$name]);
    }
}
