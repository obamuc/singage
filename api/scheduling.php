<?php
/**
 * Pablogate Scheduling API
 * Verwaltet Zeitplanung für Playlists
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
require_once '../includes/scheduling_functions.php';

// Session starten für Authentifizierung
session_start();

try {
    $db = getDB();
    
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'GET':
            handleGetSchedules();
            break;
        case 'POST':
            handleCreateSchedule();
            break;
        case 'PUT':
            handleUpdateSchedule();
            break;
        case 'DELETE':
            handleDeleteSchedule();
            break;
        default:
            sendErrorResponse('Method not allowed', 405);
    }
    
} catch (Exception $e) {
    error_log("Scheduling API error: " . $e->getMessage());
    sendErrorResponse('Server-Fehler', 500);
}

/**
 * Zeitpläne abrufen
 */
function handleGetSchedules() {
    $userId = getCurrentUserId();
    $deviceId = $_GET['device_id'] ?? null;
    
    if (!$userId) {
        sendErrorResponse('Nicht authentifiziert', 401);
    }
    
    if ($deviceId) {
        // Zeitpläne für spezifisches Device
        $schedules = getActiveSchedulesForDevice($deviceId);
    } else {
        // Alle Zeitpläne des Benutzers
        $schedules = getUserSchedules($userId);
    }
    
    sendSuccessResponse('Zeitpläne geladen', $schedules);
}

/**
 * Neuen Zeitplan erstellen
 */
function handleCreateSchedule() {
    $userId = getCurrentUserId();
    
    if (!$userId) {
        sendErrorResponse('Nicht authentifiziert', 401);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        sendErrorResponse('Ungültige JSON-Daten', 400);
    }
    
    $playlistId = $input['playlist_id'] ?? null;
    $deviceId = $input['device_id'] ?? null;
    $startTime = $input['start_time'] ?? null;
    $endTime = $input['end_time'] ?? null;
    $daysOfWeek = $input['days_of_week'] ?? null;
    $startDate = $input['start_date'] ?? null;
    $endDate = $input['end_date'] ?? null;
    
    // Validierung
    if (!$playlistId || !$deviceId || !$startTime || !$endTime || !$daysOfWeek) {
        sendErrorResponse('Playlist ID, Device ID, Start-Zeit, End-Zeit und Wochentage sind erforderlich', 400);
    }
    
    // Zeit-Validierung
    if (strtotime($startTime) >= strtotime($endTime)) {
        sendErrorResponse('Start-Zeit muss vor End-Zeit liegen', 400);
    }
    
    // Wochentage validieren
    $validDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    $daysArray = is_array($daysOfWeek) ? $daysOfWeek : explode(',', $daysOfWeek);
    foreach ($daysArray as $day) {
        if (!in_array(trim($day), $validDays)) {
            sendErrorResponse('Ungültige Wochentage', 400);
        }
    }
    
    $daysString = is_array($daysOfWeek) ? implode(',', $daysOfWeek) : $daysOfWeek;
    
    $scheduleId = createPlaylistSchedule(
        $playlistId, 
        $deviceId, 
        $startTime, 
        $endTime, 
        $daysString, 
        $userId, 
        $startDate, 
        $endDate
    );
    
    if ($scheduleId) {
        sendSuccessResponse('Zeitplan erstellt', [
            'schedule_id' => $scheduleId,
            'playlist_id' => $playlistId,
            'device_id' => $deviceId
        ]);
    } else {
        sendErrorResponse('Fehler beim Erstellen des Zeitplans', 500);
    }
}

/**
 * Zeitplan aktualisieren
 */
function handleUpdateSchedule() {
    $userId = getCurrentUserId();
    
    if (!$userId) {
        sendErrorResponse('Nicht authentifiziert', 401);
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input || !isset($input['schedule_id'])) {
        sendErrorResponse('Schedule ID erforderlich', 400);
    }
    
    $scheduleId = $input['schedule_id'];
    unset($input['schedule_id']); // Nicht in Update-Daten enthalten
    
    // Validierung der Update-Daten
    if (isset($input['start_time']) && isset($input['end_time'])) {
        if (strtotime($input['start_time']) >= strtotime($input['end_time'])) {
            sendErrorResponse('Start-Zeit muss vor End-Zeit liegen', 400);
        }
    }
    
    if (isset($input['days_of_week'])) {
        $validDays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
        $daysArray = is_array($input['days_of_week']) ? $input['days_of_week'] : explode(',', $input['days_of_week']);
        foreach ($daysArray as $day) {
            if (!in_array(trim($day), $validDays)) {
                sendErrorResponse('Ungültige Wochentage', 400);
            }
        }
        
        if (is_array($input['days_of_week'])) {
            $input['days_of_week'] = implode(',', $input['days_of_week']);
        }
    }
    
    $success = updatePlaylistSchedule($scheduleId, $userId, $input);
    
    if ($success) {
        sendSuccessResponse('Zeitplan aktualisiert', [
            'schedule_id' => $scheduleId
        ]);
    } else {
        sendErrorResponse('Fehler beim Aktualisieren des Zeitplans', 500);
    }
}

/**
 * Zeitplan löschen
 */
function handleDeleteSchedule() {
    $userId = getCurrentUserId();
    
    if (!$userId) {
        sendErrorResponse('Nicht authentifiziert', 401);
    }
    
    $scheduleId = $_GET['schedule_id'] ?? null;
    
    if (!$scheduleId) {
        sendErrorResponse('Schedule ID erforderlich', 400);
    }
    
    $success = deletePlaylistSchedule($scheduleId, $userId);
    
    if ($success) {
        sendSuccessResponse('Zeitplan gelöscht');
    } else {
        sendErrorResponse('Fehler beim Löschen des Zeitplans', 500);
    }
}

?>