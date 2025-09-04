<?php
/**
 * Pablogate Device Status API
 * Verwaltet Status-Updates von Digital Signage Devices
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// OPTIONS-Request für CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

try {
    $db = getDB();
    
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'GET':
            handleGetDeviceStatus();
            break;
        case 'POST':
            handleUpdateDeviceStatus();
            break;
        default:
            sendErrorResponse('Method not allowed', 405);
    }
    
} catch (Exception $e) {
    error_log("Device Status API error: " . $e->getMessage());
    sendErrorResponse('Server-Fehler', 500);
}

/**
 * Device-Status abrufen
 */
function handleGetDeviceStatus() {
    global $db;
    
    $token = $_GET['token'] ?? null;
    $userId = $_GET['user_id'] ?? null;
    
    if ($token) {
        // Status für spezifisches Device
        $stmt = $db->prepare("
            SELECT 
                ud.*,
                p.name as playlist_name,
                TIMESTAMPDIFF(SECOND, ud.last_seen, NOW()) as seconds_since_last_seen
            FROM user_devices ud
            LEFT JOIN playlists p ON ud.current_playlist_id = p.id
            WHERE ud.device_token = :token AND ud.is_active = 1
        ");
        $stmt->bindParam(':token', $token);
        $stmt->execute();
        
        $device = $stmt->fetch();
        
        if (!$device) {
            sendErrorResponse('Device nicht gefunden', 404);
        }
        
        sendSuccessResponse('Device-Status geladen', $device);
        
    } elseif ($userId) {
        // Alle Devices eines Users
        $stmt = $db->prepare("
            SELECT 
                ud.*,
                p.name as playlist_name,
                TIMESTAMPDIFF(SECOND, ud.last_seen, NOW()) as seconds_since_last_seen,
                COUNT(dc.id) as pending_commands
            FROM user_devices ud
            LEFT JOIN playlists p ON ud.current_playlist_id = p.id
            LEFT JOIN device_commands dc ON ud.id = dc.device_id AND dc.status = 'pending'
            WHERE ud.user_id = :user_id AND ud.is_active = 1
            GROUP BY ud.id
            ORDER BY ud.last_seen DESC
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        $devices = $stmt->fetchAll();
        
        sendSuccessResponse('Device-Status geladen', $devices);
        
    } else {
        sendErrorResponse('Token oder User ID erforderlich', 400);
    }
}

/**
 * Device-Status aktualisieren
 */
function handleUpdateDeviceStatus() {
    global $db;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['token'])) {
        sendErrorResponse('Token erforderlich', 400);
    }
    
    $token = $input['token'];
    $status = $input['status'] ?? 'online';
    $currentMedia = $input['current_media'] ?? null;
    $playlistId = $input['playlist_id'] ?? null;
    $errorMessage = $input['error_message'] ?? null;
    
    // Device finden
    $stmt = $db->prepare("
        SELECT id, user_id, device_name 
        FROM user_devices 
        WHERE device_token = :token AND is_active = 1
    ");
    $stmt->bindParam(':token', $token);
    $stmt->execute();
    $device = $stmt->fetch();
    
    if (!$device) {
        sendErrorResponse('Ungültiger Token', 401);
    }
    
    // Status aktualisieren
    $updateFields = ['status = :status', 'last_seen = NOW()'];
    $params = [
        ':device_id' => $device['id'],
        ':status' => $status
    ];
    
    if ($playlistId !== null) {
        $updateFields[] = 'current_playlist_id = :playlist_id';
        $params[':playlist_id'] = $playlistId;
    }
    
    $stmt = $db->prepare("
        UPDATE user_devices 
        SET " . implode(', ', $updateFields) . "
        WHERE id = :device_id
    ");
    
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    
    // Activity loggen
    logActivity($device['user_id'], 'device_status_update', [
        'device_id' => $device['id'],
        'device_name' => $device['device_name'],
        'status' => $status,
        'current_media' => $currentMedia,
        'playlist_id' => $playlistId,
        'error_message' => $errorMessage
    ]);
    
    // Bei Fehler-Status: System-Log erstellen
    if ($status === 'error' && $errorMessage) {
        error_log("Device Error - {$device['device_name']}: $errorMessage");
    }
    
    sendSuccessResponse('Status aktualisiert', [
        'device_id' => $device['id'],
        'status' => $status,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
}

?>