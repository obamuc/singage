<?php
/**
 * Pablogage - Database Configuration
 * Verbindung zu All-Inkl MySQL Datenbank
 */

// All-Inkl Datenbankverbindung
define('DB_HOST', 'localhost');           // Bei All-Inkl meist localhost
define('DB_NAME', 'd0447036');            // Deine Datenbank
define('DB_USER', 'd0447036');    // Dein DB-Username aus KAS
define('DB_PASS', 'db!Iwak13it');    // Dein DB-Passwort aus KAS
define('DB_CHARSET', 'utf8mb4');

// PDO-Verbindung erstellen
class Database {
    private static $instance = null;
    private $connection;
    
    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];
            
            $this->connection = new PDO($dsn, DB_USER, DB_PASS, $options);
            
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            die("Database connection failed. Please try again later.");
        }
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    public function getConnection() {
        return $this->connection;
    }
    
    // Test-Methode für Verbindung
    public function testConnection() {
        try {
            $stmt = $this->connection->query("SELECT COUNT(*) FROM users");
            return $stmt->fetchColumn() !== false;
        } catch (PDOException $e) {
            return false;
        }
    }
}

// Globale Funktion für einfachen Zugriff
function getDB() {
    return Database::getInstance()->getConnection();
}

?>