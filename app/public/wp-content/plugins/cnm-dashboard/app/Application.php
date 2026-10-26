<?php
namespace CNM\Dashboard\App;

use Exception;
use CNM\Dashboard\App\Modules\ModuleManager;
use CNM\Dashboard\Routing\Router;

/**
 * Main Application Kernel
 * 
 * Sets up core managers and manages the service provider lifecycle.
 */
class Application {
    /**
     * The Container instance.
     *
     * @var Container
     */
    protected Container $container;

    /**
     * The plugin base directory path.
     *
     * @var string
     */
    protected string $basePath;

    /**
     * Indicates whether the application has booted.
     *
     * @var bool
     */
    protected bool $booted = false;

    /**
     * Registered service providers.
     *
     * @var array
     */
    protected array $serviceProviders = [];

    /**
     * Constructor.
     *
     * @param string $basePath Path to the plugin root directory.
     */
    public function __construct(string $basePath) {
        $this->basePath = rtrim($basePath, '/\\');
        $this->container = Container::getInstance();
        $this->bootstrapContainer();
    }

    /**
     * Bootstrap the Container with core components.
     *
     * @return void
     */
    protected function bootstrapContainer(): void {
        $this->container->singleton(Application::class, $this);
        $this->container->singleton(Container::class, $this->container);
        
        $this->container->singleton(Config::class, function() {
            return new Config($this->basePath . DIRECTORY_SEPARATOR . 'config');
        });

        $this->container->singleton(View::class, function() {
            return new View($this->basePath . DIRECTORY_SEPARATOR . 'templates');
        });

        $this->container->singleton(AssetManager::class, function() {
            // Calculate base plugins URL for assets enqueues
            $assetsUrl = plugins_url('assets', $this->basePath . '/cnm-dashboard.php');
            return new AssetManager($assetsUrl, '1.0.0');
        });

        $this->container->singleton(Router::class, function() {
            return new Router();
        });

        $this->container->singleton('wpdb', function() {
            global $wpdb;
            return $wpdb;
        });
        $this->container->singleton(\wpdb::class, function() {
            global $wpdb;
            return $wpdb;
        });

        $this->container->singleton(ModuleManager::class, function($container) {
            return new ModuleManager($container, $container->make(Config::class));
        });
    }

    /**
     * Get the Container instance.
     *
     * @return Container
     */
    public function getContainer(): Container {
        return $this->container;
    }

    /**
     * Get the plugin base path, optionally appending a sub-path.
     *
     * @param string $path
     * @return string
     */
    public function basePath(string $path = ''): string {
        return $this->basePath . ($path ? DIRECTORY_SEPARATOR . ltrim($path, '/\\') : '');
    }

    /**
     * Boot the application and its service providers.
     *
     * @return void
     * @throws Exception
     */
    public function boot(): void {
        if ($this->booted) {
            return;
        }

        // Register all service providers
        $this->registerServiceProviders();

        // Boot all registered service providers
        foreach ($this->serviceProviders as $provider) {
            $provider->boot();
        }

        // Bootstrap modules
        $this->container->make(ModuleManager::class)->bootstrap();

        // Register Router REST routes
        $this->container->make(Router::class)->registerRoutes();

        $this->booted = true;
    }

    /**
     * Register all configured service providers.
     *
     * @return void
     * @throws Exception
     */
    protected function registerServiceProviders(): void {
        $config = $this->container->make(Config::class);
        $providers = $config->get('services.providers', []);

        foreach ($providers as $providerClass) {
            if (!class_exists($providerClass)) {
                continue;
            }
            
            $provider = new $providerClass($this->container);
            if ($provider instanceof ServiceProvider) {
                $provider->register();
                $this->serviceProviders[] = $provider;
            }
        }
    }
}
