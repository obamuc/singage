<?php
/**
 * Pablogate Player Heartbeat API
 * Empfängt Status-Updates von Digital Signage Playern
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// OPTIONS-Request für CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Nur POST-Requests erlauben
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

try {
    // JSON-Input lesen
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['token'])) {
        sendErrorResponse('Token erforderlich', 400);
    }
    
    $token = $input['token'];
    $currentMedia = $input['current_media'] ?? 0;
    $status = $input['status'] ?? 'unknown';
    
    // Device-Token validieren
    $db = getDB();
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
    
    // Device-Status aktualisieren
    $stmt = $db->prepare("
        UPDATE user_devices 
        SET status = :status, last_seen = NOW() 
        WHERE id = :device_id
    ");
    $stmt->bindParam(':status', $status);
    $stmt->bindParam(':device_id', $device['id']);
    $stmt->execute();
    
    // Activity loggen
    logActivity($device['user_id'], 'player_heartbeat', [
        'device_id' => $device['id'],
        'device_name' => $device['device_name'],
        'current_media' => $currentMedia,
        'status' => $status
    ]);
    
    // Erfolgreiche Antwort
    sendSuccessResponse('Heartbeat empfangen', [
        'device_id' => $device['id'],
        'status' => $status,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    
} catch (Exception $e) {
    error_log("Heartbeat API error: " . $e->getMessage());
    sendErrorResponse('Server-Fehler', 500);
}
?>