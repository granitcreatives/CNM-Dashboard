<?php
namespace CNM\Dashboard\App\Modules;

use CNM\Dashboard\App\Container;

/**
 * Module Interface
 * 
 * Enforces key lifecycles for all platform modules.
 */
interface ModuleInterface {
    /**
     * Constructor.
     *
     * @param Container $container
     */
    public function __construct(Container $container);

    /**
     * Register bindings and services for the module.
     *
     * @return void
     */
    public function register(): void;

    /**
     * Boot the module and hook into WordPress events.
     *
     * @return void
     */
    public function boot(): void;

    /**
     * Get the unique machine name of the module.
     *
     * @return string
     */
    public function getName(): string;

    /**
     * Get list of module dependencies.
     *
     * @return array
     */
    public function getDependencies(): array;
}
