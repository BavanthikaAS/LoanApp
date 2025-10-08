
<?php
/**
 * Environment Variables Loader
 * 
 * Simple .env file parser for PHP
 * Loads key=value pairs into $_ENV and getenv()
 */

class EnvLoader {
    
    /**
     * Load environment variables from .env file
     */
    public static function load($file_path) {
        if (!file_exists($file_path)) {
            throw new Exception(".env file not found at: $file_path");
        }
        
        $lines = file($file_path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        
        foreach ($lines as $line) {
            // Skip comments
            if (strpos(trim($line), '#') === 0) {
                continue;
            }
            
            // Parse key=value pairs
            if (strpos($line, '=') !== false) {
                list($key, $value) = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);
                
                // Remove wrapping quotes if present
                if ((substr($value, 0, 1) === '"' && substr($value, -1) === '"') ||
                    (substr($value, 0, 1) === "'" && substr($value, -1) === "'")) {
                    $value = substr($value, 1, -1);
                }
                
                // Set environment variable
                $_ENV[$key] = $value;
                putenv("$key=$value");
            }
        }
    }
    
    /**
     * Get environment variable with optional default
     */
    public static function get($key, $default = null) {
        return $_ENV[$key] ?? getenv($key) ?: $default;
    }
    
    /**
     * Check if environment variable exists
     */
    public static function has($key) {
        return isset($_ENV[$key]) || getenv($key) !== false;
    }
}

// Auto-load .env file if this file is included
$env_file = __DIR__ . '/../.env';
if (file_exists($env_file)) {
    try {
        EnvLoader::load($env_file);
    } catch (Exception $e) {
        error_log("Failed to load .env file: " . $e->getMessage());
    }
}

/**
 * Helper function to get environment variable
 */
function env($key, $default = null) {
    return EnvLoader::get($key, $default);
}
