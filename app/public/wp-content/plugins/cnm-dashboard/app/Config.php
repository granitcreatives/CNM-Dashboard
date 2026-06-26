<?php
namespace CNM\Dashboard\App;

/**
 * Configuration Manager
 * 
 * Loads and retrieves application configurations using nested dot-notation.
 */
class Config {
    /**
     * Loaded configuration items.
     *
     * @var array
     */
    protected array $items = [];

    /**
     * Constructor.
     *
     * @param string $configPath Path to the config directory.
     */
    public function __construct(string $configPath) {
        $this->loadConfigFiles($configPath);
    }

    /**
     * Load all configuration files in the config folder.
     *
     * @param string $path
     * @return void
     */
    protected function loadConfigFiles(string $path): void {
        if (!is_dir($path)) {
            return;
        }

        $files = glob($path . '/*.php');
        if ($files === false) {
            return;
        }

        foreach ($files as $file) {
            $key = basename($file, '.php');
            $data = include $file;
            if (is_array($data)) {
                $this->items[$key] = $data;
            }
        }
    }

    /**
     * Get a configuration item using dot-notation.
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function get(string $key, $default = null) {
        $parts = explode('.', $key);
        $array = $this->items;

        foreach ($parts as $part) {
            if (!is_array($array) || !array_key_exists($part, $array)) {
                return $default;
            }
            $array = $array[$part];
        }

        return $array;
    }

    /**
     * Set a configuration item at runtime.
     *
     * @param string $key
     * @param mixed $value
     * @return void
     */
    public function set(string $key, $value): void {
        $parts = explode('.', $key);
        $array = &$this->items;

        foreach ($parts as $part) {
            if (!isset($array[$part]) || !is_array($array[$part])) {
                $array[$part] = [];
            }
            $array = &$array[$part];
        }

        $array = $value;
    }
}
