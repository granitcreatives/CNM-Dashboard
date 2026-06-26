<?php
/**
 * Global Helper Functions
 * 
 * Provides global shortcut accessors to core subsystems.
 */

if (!function_exists('cnm_app')) {
    /**
     * Resolve a class from the application container.
     *
     * @param string|null $abstract Class name or binding key.
     * @return mixed|\CNM\Dashboard\App\Application
     */
    function cnm_app(?string $abstract = null) {
        $container = \CNM\Dashboard\App\Container::getInstance();
        if ($abstract === null) {
            return $container->make(\CNM\Dashboard\App\Application::class);
        }
        return $container->make($abstract);
    }
}

if (!function_exists('cnm_config')) {
    /**
     * Retrieve configuration items.
     *
     * @param string $key     Configuration key using dot-notation.
     * @param mixed  $default Default value if configuration is missing.
     * @return mixed
     */
    function cnm_config(string $key, $default = null) {
        return cnm_app(\CNM\Dashboard\App\Config::class)->get($key, $default);
    }
}

if (!function_exists('cnm_log')) {
    /**
     * Access the application log writer wrapper.
     *
     * @return object
     */
    function cnm_log(): object {
        return new class {
            /**
             * Log message via native error_log.
             *
             * @param string $level
             * @param string $message
             */
            public function log(string $level, string $message): void {
                error_log(sprintf('[CNM %s] %s', strtoupper($level), $message));
            }

            public function info(string $message): void {
                $this->log('info', $message);
            }

            public function warning(string $message): void {
                $this->log('warning', $message);
            }

            public function error(string $message): void {
                $this->log('error', $message);
            }

            public function debug(string $message): void {
                $this->log('debug', $message);
            }
        };
    }
}

if (!function_exists('cnm_view')) {
    /**
     * Render a view template file directly.
     *
     * @param string $view
     * @param array  $data
     * @return string
     */
    function cnm_view(string $view, array $data = []): string {
        return cnm_app(\CNM\Dashboard\App\View::class)->renderViewOnly($view, $data);
    }
}
