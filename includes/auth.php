<?php
/**
 * Pablogate Authentication Functions
 * Enhanced session management and security
 */

/**
 * Check if user is logged in, redirect if not
 */
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: index.php');
        exit;
    }
    
    // Session-Timeout prüfen
    if (!checkSessionTimeout()) {
        header('Location: index.php?timeout=1');
        exit;
    }
}

/**
 * Get current user ID from session
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current username from session
 */
function getCurrentUsername() {
    return $_SESSION['username'] ?? 'Unbekannt';
}

/**
 * Check if user owns a file (based on filename prefix)
 */
function userOwnsFile($filename, $userId) {
    return strpos($filename, $userId . '_') === 0;
}

/**
 * Enhanced logout with logging
 */
function logoutUser() {
    if (isset($_SESSION['user_id'])) {
        // Activity loggen
        logActivity($_SESSION['user_id'], 'user_logout', [
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        ]);
    }
    
    session_destroy();
    header('Location: index.php');
    exit;
}

/**
 * CSRF-Token für Formulare generieren
 */
function getCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = generateCSRFToken();
    }
    return $_SESSION['csrf_token'];
}

/**
 * CSRF-Token validieren
 */
function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Rate Limiting für Login-Versuche
 */
function checkLoginAttempts($username, $ip) {
    try {
        $db = getDB();
        
        // Letzte 15 Minuten prüfen
        $stmt = $db->prepare("
            SELECT COUNT(*) as attempts 
            FROM system_logs 
            WHERE action = 'failed_login' 
            AND (details LIKE :username OR details LIKE :ip)
            AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)
        ");
        $usernamePattern = '%"username":"' . $username . '"%';
        $ipPattern = '%"ip":"' . $ip . '"%';
        $stmt->bindParam(':username', $usernamePattern);
        $stmt->bindParam(':ip', $ipPattern);
        $stmt->execute();
        
        $result = $stmt->fetch();
        return (int)$result['attempts'] < MAX_LOGIN_ATTEMPTS;
        
    } catch (Exception $e) {
        error_log("Check login attempts error: " . $e->getMessage());
        return true; // Bei Fehler: erlauben
    }
}

/**
 * Fehlgeschlagene Anmeldung loggen
 */
function logFailedLogin($username, $ip) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            INSERT INTO system_logs (action, details, ip_address) 
            VALUES ('failed_login', :details, :ip)
        ");
        $details = json_encode([
            'username' => $username,
            'ip' => $ip,
            'timestamp' => date('Y-m-d H:i:s')
        ]);
        $stmt->bindParam(':details', $details);
        $stmt->bindParam(':ip', $ip);
        $stmt->execute();
    } catch (Exception $e) {
        error_log("Log failed login error: " . $e->getMessage());
    }
}

/**
 * Benutzer-Berechtigung prüfen
 */
function hasPermission($userId, $resource, $action = 'read') {
    // Hier können später komplexere Berechtigungen implementiert werden
    // Für jetzt: alle eingeloggten Benutzer haben alle Berechtigungen
    return $userId !== null;
}

/**
 * Admin-Berechtigung prüfen
 */
function isAdmin($userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT is_admin FROM users WHERE id = :user_id
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        $user = $stmt->fetch();
        
        return $user && (bool)$user['is_admin'];
    } catch (Exception $e) {
        error_log("Check admin permission error: " . $e->getMessage());
        return false;
    }
}

?>