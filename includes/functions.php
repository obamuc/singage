<?php
/**
 * Pablogate - General Utility Functions
 * Zentrale Hilfsfunktionen für das Digital Signage System
 */

/**
 * Passwort-Hashing mit bcrypt
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_DEFAULT);
}

/**
 * Passwort-Verifikation
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Eindeutigen Dateinamen generieren
 */
function generateUniqueFilename($originalName, $userId) {
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $timestamp = time();
    $uniqueId = uniqid();
    return $userId . '_' . $timestamp . '_' . $uniqueId . '.' . $extension;
}

/**
 * Dateityp basierend auf Extension bestimmen
 */
function getFileType($extension) {
    $imageTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $videoTypes = ['mp4', 'webm', 'mov', 'avi', 'mkv'];
    
    $ext = strtolower($extension);
    
    if (in_array($ext, $imageTypes)) {
        return 'image';
    } elseif (in_array($ext, $videoTypes)) {
        return 'video';
    }
    
    return 'unknown';
}

/**
 * MIME-Type validieren
 */
function isValidMimeType($mimeType, $fileType) {
    $validMimes = [
        'image' => ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'],
        'video' => ['video/mp4', 'video/webm', 'video/quicktime', 'video/x-msvideo']
    ];
    
    return isset($validMimes[$fileType]) && in_array($mimeType, $validMimes[$fileType]);
}

/**
 * Dateigröße formatieren
 */
function formatFileSize($bytes) {
    return formatBytes($bytes);
}

/**
 * Relative Zeit anzeigen (z.B. "vor 2 Stunden")
 */
function timeAgo($datetime) {
    $time = time() - strtotime($datetime);
    
    if ($time < 60) return 'vor ' . $time . ' Sekunden';
    if ($time < 3600) return 'vor ' . floor($time/60) . ' Minuten';
    if ($time < 86400) return 'vor ' . floor($time/3600) . ' Stunden';
    if ($time < 2592000) return 'vor ' . floor($time/86400) . ' Tagen';
    
    return date('d.m.Y H:i', strtotime($datetime));
}

/**
 * JSON-Response senden
 */
function sendJsonResponse($data, $httpCode = 200) {
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Erfolgreiche JSON-Response
 */
function sendSuccessResponse($message = 'Erfolgreich', $data = null) {
    $response = ['success' => true, 'message' => $message];
    if ($data !== null) {
        $response['data'] = $data;
    }
    sendJsonResponse($response);
}

/**
 * Fehler-JSON-Response
 */
function sendErrorResponse($message = 'Fehler aufgetreten', $httpCode = 400) {
    sendJsonResponse(['success' => false, 'message' => $message], $httpCode);
}

/**
 * CSRF-Token generieren
 */
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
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
 * Benutzer-Berechtigung prüfen
 */
function hasPermission($userId, $resource, $action = 'read') {
    // Hier können später komplexere Berechtigungen implementiert werden
    return true; // Für jetzt: alle Benutzer haben alle Berechtigungen
}

/**
 * Storage-Usage für User berechnen
 */
function calculateUserStorageUsage($userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT SUM(file_size) as total_size FROM media WHERE user_id = :user_id");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        $result = $stmt->fetch();
        
        return (int)($result['total_size'] ?? 0);
        
    } catch (Exception $e) {
        error_log("Calculate storage usage error: " . $e->getMessage());
        return 0;
    }
}

/**
 * Storage-Limit für User prüfen
 */
function checkStorageLimit($userId, $additionalSize = 0) {
    $currentUsage = calculateUserStorageUsage($userId);
    $userLimit = getUserStorageLimit($userId);
    
    return ($currentUsage + $additionalSize) <= $userLimit;
}

/**
 * Storage-Limit für User abrufen
 */
function getUserStorageLimit($userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT storage_limit FROM users WHERE id = :user_id");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        $result = $stmt->fetch();
        
        return (int)($result['storage_limit'] ?? DEFAULT_STORAGE_LIMIT);
        
    } catch (Exception $e) {
        error_log("Get user storage limit error: " . $e->getMessage());
        return DEFAULT_STORAGE_LIMIT;
    }
}

/**
 * Device-Status aktualisieren
 */
function updateDeviceOnlineStatus($deviceToken) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            UPDATE user_devices 
            SET status = 'online', last_seen = NOW() 
            WHERE device_token = :token
        ");
        $stmt->bindParam(':token', $deviceToken);
        $stmt->execute();
        
        return $stmt->rowCount() > 0;
        
    } catch (Exception $e) {
        error_log("Update device status error: " . $e->getMessage());
        return false;
    }
}

/**
 * Offline-Devices markieren (älter als 5 Minuten)
 */
function markOfflineDevices() {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            UPDATE user_devices 
            SET status = 'offline' 
            WHERE last_seen < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
        ");
        $stmt->execute();
        
        return $stmt->rowCount();
        
    } catch (Exception $e) {
        error_log("Mark offline devices error: " . $e->getMessage());
        return 0;
    }
}

/**
 * Playlist-Duration berechnen
 */
function calculatePlaylistDuration($playlistId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT SUM(m.display_duration) as total_duration
            FROM playlist_media pm
            JOIN media m ON pm.media_id = m.id
            WHERE pm.playlist_id = :playlist_id AND m.is_active = 1
        ");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->execute();
        $result = $stmt->fetch();
        
        return (int)($result['total_duration'] ?? 0);
        
    } catch (Exception $e) {
        error_log("Calculate playlist duration error: " . $e->getMessage());
        return 0;
    }
}

/**
 * System-Statistiken abrufen
 */
function getSystemStats($userId = null) {
    try {
        $db = getDB();
        $stats = [];
        
        // Media-Statistiken
        $sql = "SELECT 
                    COUNT(*) as total_media,
                    COUNT(CASE WHEN file_type = 'image' THEN 1 END) as images,
                    COUNT(CASE WHEN file_type = 'video' THEN 1 END) as videos,
                    SUM(file_size) as total_size
                FROM media";
        
        $params = [];
        if ($userId) {
            $sql .= " WHERE user_id = :user_id";
            $params[':user_id'] = $userId;
        }
        
        $stmt = $db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $stats['media'] = $stmt->fetch();
        
        // Playlist-Statistiken
        $sql = "SELECT COUNT(*) as total_playlists FROM playlists";
        $params = [];
        if ($userId) {
            $sql .= " WHERE user_id = :user_id";
            $params[':user_id'] = $userId;
        }
        
        $stmt = $db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $stats['playlists'] = $stmt->fetch();
        
        // Device-Statistiken
        $sql = "SELECT 
                    COUNT(*) as total_devices,
                    COUNT(CASE WHEN status = 'online' THEN 1 END) as online_devices
                FROM user_devices";
        $params = [];
        if ($userId) {
            $sql .= " WHERE user_id = :user_id";
            $params[':user_id'] = $userId;
        }
        
        $stmt = $db->prepare($sql);
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        $stmt->execute();
        $stats['devices'] = $stmt->fetch();
        
        return $stats;
        
    } catch (Exception $e) {
        error_log("Get system stats error: " . $e->getMessage());
        return [];
    }
}

?>