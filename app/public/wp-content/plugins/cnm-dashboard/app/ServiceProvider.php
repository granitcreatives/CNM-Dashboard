<?php
namespace CNM\Dashboard\App;

/**
 * Service Provider Base Class
 * 
 * Provides structural definitions for register and boot lifecycle events.
 */
abstract class ServiceProvider {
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
     * Register bindings in the container.
     *
     * @return void
     */
    abstract public function register(): void;

    /**
     * Boot registered services.
     *
     * @return void
     */
    public function boot(): void {
        // Optional hook to run during boot phase
    }
}
