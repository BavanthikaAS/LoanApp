<?php
/**
 * Database Configuration and Connection
 * Handles DB_HOST with optional port (e.g. localhost:3307)
 */

require_once __DIR__ . '/env.php';

// Database configuration from environment variables
define('DB_HOST', env('DB_HOST', 'localhost'));
define('DB_USERNAME', env('DB_USERNAME', 'root'));
define('DB_PASSWORD', env('DB_PASSWORD', ''));
define('DB_NAME', env('DB_NAME', 'loan_tracking_db'));

class Database {
    private $connection;
    private static $instance = null;

    private function __construct() {
        try {
            // Split host and port
            $host_parts = explode(':', DB_HOST, 2);
            $servername = $host_parts[0];
            $port = isset($host_parts[1]) ? (int)$host_parts[1] : 3306;

            // Ensure empty string password is passed correctly
            $password = (DB_PASSWORD === '""' || DB_PASSWORD === "''") ? '' : DB_PASSWORD;

            $this->connection = new mysqli(
                $servername,
                DB_USERNAME,
                $password,
                DB_NAME,
                $port
            );
            
            if ($this->connection->connect_error) {
                throw new Exception("Connection failed: " . $this->connection->connect_error);
            }
            
            // Set charset
            $this->connection->set_charset("utf8mb4");
            
        } catch (Exception $e) {
            error_log("Database connection error: " . $e->getMessage());
            die("Database connection failed. Please check your configuration.");
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->connection;
    }

    public function closeConnection() {
        if ($this->connection) {
            $this->connection->close();
        }
    }
}

// Global function to get database connection
function getDB() {
    return Database::getInstance()->getConnection();
}

// Initialize tables (optional)
function createTables() {
    $db = getDB();
    
    $users_table = "
    CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) UNIQUE DEFAULT NULL,
        mobile VARCHAR(15) UNIQUE DEFAULT NULL,
        password VARCHAR(255) DEFAULT NULL,
        role ENUM('superadmin', 'admin', 'user') DEFAULT 'user',
        status ENUM('active', 'inactive') DEFAULT 'active',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $otp_table = "
    CREATE TABLE IF NOT EXISTS otp_verification (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        otp_code VARCHAR(6) NOT NULL,
        expiry_time TIMESTAMP NOT NULL,
        is_verified TINYINT(1) DEFAULT 0,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    
    $uploads_table = "
    CREATE TABLE IF NOT EXISTS uploads (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        file_path VARCHAR(500) NOT NULL,
        file_type VARCHAR(100) NOT NULL,
        geo_location TEXT,
        timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        ai_result TEXT,
        status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
        admin_notes TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    
    $db->query($users_table);
    $db->query($otp_table);
    $db->query($uploads_table);
}

// Run table creation on load
createTables();
