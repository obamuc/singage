<?php
/**
 * Pablogate - Main Configuration
 * Zentrale Konfigurationsdatei für das Digital Signage System
 */

// Session-Konfiguration
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));

// Zeitzone
date_default_timezone_set('Europe/Berlin');

// Fehlerbehandlung
error_reporting(E_ALL);
ini_set('display_errors', 0); // In Produktion auf 0 setzen
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/../logs/error.log');

// Upload-Konfiguration
define('MAX_FILE_SIZE', 50 * 1024 * 1024); // 50MB
define('ALLOWED_IMAGE_TYPES', ['jpg', 'jpeg', 'png', 'gif', 'webp']);
define('ALLOWED_VIDEO_TYPES', ['mp4', 'webm', 'mov', 'avi']);
define('UPLOAD_PATH', __DIR__ . '/../uploads/');
define('TEMP_PATH', __DIR__ . '/../temp/');

// Sicherheitskonfiguration
define('PASSWORD_MIN_LENGTH', 6);
define('SESSION_TIMEOUT', 3600); // 1 Stunde
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOGIN_LOCKOUT_TIME', 900); // 15 Minuten

// Player-Konfiguration
define('DEFAULT_DISPLAY_DURATION', 10); // Sekunden
define('PLAYER_REFRESH_INTERVAL', 30); // Sekunden
define('MAX_PLAYLIST_ITEMS', 100);

// System-Konfiguration
define('SYSTEM_NAME', 'Pablogate');
define('SYSTEM_VERSION', '1.0.0');
define('DEFAULT_STORAGE_LIMIT', 1073741824); // 1GB

// Logging-Konfiguration
define('LOG_LEVEL', 'INFO'); // DEBUG, INFO, WARNING, ERROR
define('LOG_FILE', __DIR__ . '/../logs/system.log');

// Ordner erstellen falls nicht vorhanden
$directories = [
    __DIR__ . '/../uploads',
    __DIR__ . '/../temp',
    __DIR__ . '/../logs'
];

foreach ($directories as $dir) {
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

// Autoloader für Includes
spl_autoload_register(function ($class) {
    $file = __DIR__ . '/../includes/' . strtolower($class) . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// Utility-Funktionen
function formatBytes($bytes, $precision = 2) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    
    for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
        $bytes /= 1024;
    }
    
    return round($bytes, $precision) . ' ' . $units[$i];
}

function sanitizeInput($input) {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

function generateSecureToken($length = 32) {
    return bin2hex(random_bytes($length));
}

function logActivity($userId, $action, $details = null) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO system_logs (user_id, action, details, ip_address, user_agent) 
            VALUES (:user_id, :action, :details, :ip_address, :user_agent)
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':action', $action);
        $stmt->bindParam(':details', $details ? json_encode($details) : null);
        $stmt->bindParam(':ip_address', $_SERVER['REMOTE_ADDR'] ?? null);
        $stmt->bindParam(':user_agent', $_SERVER['HTTP_USER_AGENT'] ?? null);
        $stmt->execute();
    } catch (Exception $e) {
        error_log("Log activity error: " . $e->getMessage());
    }
}

// Session-Timeout prüfen
function checkSessionTimeout() {
    if (isset($_SESSION['last_activity']) && 
        (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
        session_destroy();
        return false;
    }
    $_SESSION['last_activity'] = time();
    return true;
}

?>