<?php
namespace CNM\Dashboard\App\Modules;

use CNM\Dashboard\App\Container;

/**
 * Base Abstract Module
 * 
 * Provides base implementations for modules.
 */
abstract class AbstractModule implements ModuleInterface {
    /**
     * The Container instance.
     *
     * @var Container
     */
    protected Container $container;

    /**
     * Constructor.
     *
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }

    /**
     * Register services/bindings.
     *
     * @return void
     */
    public function register(): void {
        // Optional default implementation
    }

    /**
     * Boot the module hooks.
     *
     * @return void
     */
    public function boot(): void {
        // Optional default implementation
    }

    /**
     * Get module dependencies.
     *
     * @return array
     */
    public function getDependencies(): array {
        return [];
    }

    /**
     * Get unique name of the module.
     *
     * @return string
     */
    abstract public function getName(): string;
}
