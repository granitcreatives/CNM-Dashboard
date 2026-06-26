<?php
namespace CNM\Dashboard\App;

/**
 * PSR-4 Autoloader Implementation
 * 
 * Handles mapping namespaces to corresponding directories dynamically.
 */
class Autoloader {
    /**
     * Map of namespace prefixes to base directories.
     *
     * @var array
     */
    protected static array $prefixes = [];

    /**
     * Register the autoloader.
     *
     * @return void
     */
    public static function register(): void {
        spl_autoload_register([self::class, 'load']);
    }

    /**
     * Add a namespace mapping.
     *
     * @param string $prefix  The namespace prefix.
     * @param string $baseDir The base directory corresponding to the prefix.
     * @return void
     */
    public static function addNamespace(string $prefix, string $baseDir): void {
        $prefix = trim($prefix, '\\') . '\\';
        $baseDir = rtrim($baseDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        self::$prefixes[$prefix][] = $baseDir;
    }

    /**
     * Loads the class file for a given class name.
     *
     * @param string $class The fully-qualified class name.
     * @return bool True if loaded, false otherwise.
     */
    public static function load(string $class): bool {
        $prefix = $class;

        while (false !== $pos = strrpos($prefix, '\\')) {
            $prefix = substr($class, 0, $pos + 1);
            $relativeClass = substr($class, $pos + 1);
            
            if (isset(self::$prefixes[$prefix])) {
                foreach (self::$prefixes[$prefix] as $baseDir) {
                    $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relativeClass) . '.php';
                    if (file_exists($file)) {
                        require_once $file;
                        return true;
                    }
                }
            }
            $prefix = rtrim($prefix, '\\');
        }
        return false;
    }
}
