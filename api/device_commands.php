<?php
/**
 * Pablogate Device Commands API
 * Verwaltet Befehle für Digital Signage Devices
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// OPTIONS-Request für CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// Session starten für Authentifizierung
session_start();

try {
    $db = getDB();
    
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'GET':
            handleGetCommands();
            break;
        case 'POST':
            handleCreateCommand();
            break;
        case 'PUT':
            handleUpdateCommand();
            break;
        case 'DELETE':
            handleDeleteCommand();
            break;
        default:
            sendErrorResponse('Method not allowed', 405);
    }
    
} catch (Exception $e) {
    error_log("Device Commands API error: " . $e->getMessage());
    sendErrorResponse('Server-Fehler', 500);
}

/**
 * Befehle für ein Device abrufen
 */
function handleGetCommands() {
    global $db;
    
    $deviceId = $_GET['device_id'] ?? null;
    $status = $_GET['status'] ?? 'pending';
    
    if (!$deviceId) {
        sendErrorResponse('Device ID erforderlich', 400);
    }
    
    // Device-Besitzer prüfen
    $stmt = $db->prepare("
        SELECT user_id FROM user_devices 
        WHERE id = :device_id AND user_id = :user_id
    ");
    $stmt->bindParam(':device_id', $deviceId);
    $stmt->bindParam(':user_id', getCurrentUserId());
    $stmt->execute();
    
    if (!$stmt->fetch()) {
        sendErrorResponse('Device nicht gefunden oder keine Berechtigung', 403);
    }
    
    // Befehle laden
    $stmt = $db->prepare("
        SELECT 
            dc.*,
            ud.device_name
        FROM device_commands dc
        JOIN user_devices ud ON dc.device_id = ud.id
        WHERE dc.device_id = :device_id 
        AND dc.status = :status
        ORDER BY dc.created_at DESC
        LIMIT 50
    ");
    $stmt->bindParam(':device_id', $deviceId);
    $stmt->bindParam(':status', $status);
    $stmt->execute();
    
    $commands = $stmt->fetchAll();
    
    sendSuccessResponse('Befehle geladen', $commands);
}

/**
 * Neuen Befehl erstellen
 */
function handleCreateCommand() {
    global $db;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        sendErrorResponse('Ungültige JSON-Daten', 400);
    }
    
    $deviceId = $input['device_id'] ?? null;
    $command = $input['command'] ?? null;
    $parameters = $input['parameters'] ?? null;
    
    if (!$deviceId || !$command) {
        sendErrorResponse('Device ID und Befehl erforderlich', 400);
    }
    
    // Device-Besitzer prüfen
    $stmt = $db->prepare("
        SELECT user_id FROM user_devices 
        WHERE id = :device_id AND user_id = :user_id
    ");
    $stmt->bindParam(':device_id', $deviceId);
    $stmt->bindParam(':user_id', getCurrentUserId());
    $stmt->execute();
    
    if (!$stmt->fetch()) {
        sendErrorResponse('Device nicht gefunden oder keine Berechtigung', 403);
    }
    
    // Befehl erstellen
    $stmt = $db->prepare("
        INSERT INTO device_commands (device_id, command, parameters, status) 
        VALUES (:device_id, :command, :parameters, 'pending')
    ");
    $stmt->bindParam(':device_id', $deviceId);
    $stmt->bindParam(':command', $command);
    $stmt->bindParam(':parameters', $parameters ? json_encode($parameters) : null);
    $stmt->execute();
    
    $commandId = $db->lastInsertId();
    
    // Activity loggen
    logActivity(getCurrentUserId(), 'device_command_created', [
        'device_id' => $deviceId,
        'command' => $command,
        'command_id' => $commandId
    ]);
    
    sendSuccessResponse('Befehl erstellt', [
        'command_id' => $commandId,
        'status' => 'pending'
    ]);
}

/**
 * Befehl-Status aktualisieren
 */
function handleUpdateCommand() {
    global $db;
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        sendErrorResponse('Ungültige JSON-Daten', 400);
    }
    
    $commandId = $input['command_id'] ?? null;
    $status = $input['status'] ?? null;
    
    if (!$commandId || !$status) {
        sendErrorResponse('Command ID und Status erforderlich', 400);
    }
    
    // Gültige Status-Werte prüfen
    $validStatuses = ['pending', 'sent', 'acknowledged', 'failed'];
    if (!in_array($status, $validStatuses)) {
        sendErrorResponse('Ungültiger Status', 400);
    }
    
    // Befehl-Besitzer prüfen
    $stmt = $db->prepare("
        SELECT dc.*, ud.user_id 
        FROM device_commands dc
        JOIN user_devices ud ON dc.device_id = ud.id
        WHERE dc.id = :command_id AND ud.user_id = :user_id
    ");
    $stmt->bindParam(':command_id', $commandId);
    $stmt->bindParam(':user_id', getCurrentUserId());
    $stmt->execute();
    
    $command = $stmt->fetch();
    if (!$command) {
        sendErrorResponse('Befehl nicht gefunden oder keine Berechtigung', 403);
    }
    
    // Status aktualisieren
    $updateFields = ['status = :status'];
    $params = [':command_id' => $commandId, ':status' => $status];
    
    if ($status === 'sent') {
        $updateFields[] = 'sent_at = NOW()';
    } elseif ($status === 'acknowledged') {
        $updateFields[] = 'acknowledged_at = NOW()';
    }
    
    $stmt = $db->prepare("
        UPDATE device_commands 
        SET " . implode(', ', $updateFields) . "
        WHERE id = :command_id
    ");
    
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    
    // Activity loggen
    logActivity(getCurrentUserId(), 'device_command_updated', [
        'command_id' => $commandId,
        'old_status' => $command['status'],
        'new_status' => $status
    ]);
    
    sendSuccessResponse('Befehl aktualisiert', [
        'command_id' => $commandId,
        'status' => $status
    ]);
}

/**
 * Befehl löschen
 */
function handleDeleteCommand() {
    global $db;
    
    $commandId = $_GET['command_id'] ?? null;
    
    if (!$commandId) {
        sendErrorResponse('Command ID erforderlich', 400);
    }
    
    // Befehl-Besitzer prüfen
    $stmt = $db->prepare("
        SELECT dc.*, ud.user_id 
        FROM device_commands dc
        JOIN user_devices ud ON dc.device_id = ud.id
        WHERE dc.id = :command_id AND ud.user_id = :user_id
    ");
    $stmt->bindParam(':command_id', $commandId);
    $stmt->bindParam(':user_id', getCurrentUserId());
    $stmt->execute();
    
    $command = $stmt->fetch();
    if (!$command) {
        sendErrorResponse('Befehl nicht gefunden oder keine Berechtigung', 403);
    }
    
    // Befehl löschen
    $stmt = $db->prepare("DELETE FROM device_commands WHERE id = :command_id");
    $stmt->bindParam(':command_id', $commandId);
    $stmt->execute();
    
    // Activity loggen
    logActivity(getCurrentUserId(), 'device_command_deleted', [
        'command_id' => $commandId,
        'command' => $command['command']
    ]);
    
    sendSuccessResponse('Befehl gelöscht');
}

?>