<?php
/**
 * Pablogate REST API
 * Zentrale API für externe Integration
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-API-Key');

// OPTIONS-Request für CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once '../config/config.php';
require_once '../config/database.php';
require_once '../includes/functions.php';

// API-Key Authentifizierung
function authenticateAPI() {
    $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? $_GET['api_key'] ?? null;
    
    if (!$apiKey) {
        sendErrorResponse('API-Key erforderlich', 401);
    }
    
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT u.id, u.username, u.business_name 
            FROM users u
            WHERE u.api_key = :api_key AND u.is_active = 1
        ");
        $stmt->bindParam(':api_key', $apiKey);
        $stmt->execute();
        $user = $stmt->fetch();
        
        if (!$user) {
            sendErrorResponse('Ungültiger API-Key', 401);
        }
        
        return $user;
        
    } catch (Exception $e) {
        error_log("API authentication error: " . $e->getMessage());
        sendErrorResponse('Authentifizierungsfehler', 500);
    }
}

// API-Endpunkte
$requestUri = $_SERVER['REQUEST_URI'];
$path = parse_url($requestUri, PHP_URL_PATH);
$pathParts = explode('/', trim($path, '/'));

// API-Pfad extrahieren (nach /api/)
$apiPath = array_slice($pathParts, array_search('api', $pathParts) + 1);

if (empty($apiPath)) {
    sendErrorResponse('API-Endpunkt nicht gefunden', 404);
}

$endpoint = $apiPath[0];
$resource = $apiPath[1] ?? null;
$id = $apiPath[2] ?? null;

try {
    switch ($endpoint) {
        case 'media':
            handleMediaAPI($resource, $id);
            break;
        case 'playlists':
            handlePlaylistsAPI($resource, $id);
            break;
        case 'devices':
            handleDevicesAPI($resource, $id);
            break;
        case 'schedules':
            handleSchedulesAPI($resource, $id);
            break;
        case 'stats':
            handleStatsAPI($resource);
            break;
        case 'system':
            handleSystemAPI($resource);
            break;
        default:
            sendErrorResponse('Unbekannter API-Endpunkt', 404);
    }
} catch (Exception $e) {
    error_log("API error: " . $e->getMessage());
    sendErrorResponse('Server-Fehler', 500);
}

/**
 * Media API
 */
function handleMediaAPI($resource, $id) {
    $user = authenticateAPI();
    
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'GET':
            if ($id) {
                getMediaItem($id, $user['id']);
            } else {
                getMediaList($user['id']);
            }
            break;
        case 'POST':
            createMedia($user['id']);
            break;
        case 'PUT':
            if ($id) {
                updateMedia($id, $user['id']);
            } else {
                sendErrorResponse('Media ID erforderlich', 400);
            }
            break;
        case 'DELETE':
            if ($id) {
                deleteMedia($id, $user['id']);
            } else {
                sendErrorResponse('Media ID erforderlich', 400);
            }
            break;
        default:
            sendErrorResponse('Method not allowed', 405);
    }
}

/**
 * Playlists API
 */
function handlePlaylistsAPI($resource, $id) {
    $user = authenticateAPI();
    
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'GET':
            if ($id) {
                getPlaylist($id, $user['id']);
            } else {
                getPlaylists($user['id']);
            }
            break;
        case 'POST':
            createPlaylist($user['id']);
            break;
        case 'PUT':
            if ($id) {
                updatePlaylist($id, $user['id']);
            } else {
                sendErrorResponse('Playlist ID erforderlich', 400);
            }
            break;
        case 'DELETE':
            if ($id) {
                deletePlaylist($id, $user['id']);
            } else {
                sendErrorResponse('Playlist ID erforderlich', 400);
            }
            break;
        default:
            sendErrorResponse('Method not allowed', 405);
    }
}

/**
 * Devices API
 */
function handleDevicesAPI($resource, $id) {
    $user = authenticateAPI();
    
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'GET':
            if ($id) {
                getDevice($id, $user['id']);
            } else {
                getDevices($user['id']);
            }
            break;
        case 'POST':
            createDevice($user['id']);
            break;
        case 'PUT':
            if ($id) {
                updateDevice($id, $user['id']);
            } else {
                sendErrorResponse('Device ID erforderlich', 400);
            }
            break;
        case 'DELETE':
            if ($id) {
                deleteDevice($id, $user['id']);
            } else {
                sendErrorResponse('Device ID erforderlich', 400);
            }
            break;
        default:
            sendErrorResponse('Method not allowed', 405);
    }
}

/**
 * Schedules API
 */
function handleSchedulesAPI($resource, $id) {
    $user = authenticateAPI();
    
    switch ($_SERVER['REQUEST_METHOD']) {
        case 'GET':
            if ($id) {
                getSchedule($id, $user['id']);
            } else {
                getSchedules($user['id']);
            }
            break;
        case 'POST':
            createSchedule($user['id']);
            break;
        case 'PUT':
            if ($id) {
                updateSchedule($id, $user['id']);
            } else {
                sendErrorResponse('Schedule ID erforderlich', 400);
            }
            break;
        case 'DELETE':
            if ($id) {
                deleteSchedule($id, $user['id']);
            } else {
                sendErrorResponse('Schedule ID erforderlich', 400);
            }
            break;
        default:
            sendErrorResponse('Method not allowed', 405);
    }
}

/**
 * Stats API
 */
function handleStatsAPI($resource) {
    $user = authenticateAPI();
    
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        sendErrorResponse('Method not allowed', 405);
    }
    
    $stats = getSystemStats($user['id']);
    sendSuccessResponse('Statistiken geladen', $stats);
}

/**
 * System API
 */
function handleSystemAPI($resource) {
    $user = authenticateAPI();
    
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
        sendErrorResponse('Method not allowed', 405);
    }
    
    switch ($resource) {
        case 'info':
            $info = [
                'system_name' => SYSTEM_NAME,
                'version' => SYSTEM_VERSION,
                'user' => [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'business_name' => $user['business_name']
                ],
                'timestamp' => date('Y-m-d H:i:s')
            ];
            sendSuccessResponse('System-Info geladen', $info);
            break;
        case 'health':
            $health = [
                'status' => 'ok',
                'database' => checkDatabaseHealth(),
                'storage' => checkStorageHealth($user['id']),
                'timestamp' => date('Y-m-d H:i:s')
            ];
            sendSuccessResponse('System-Health geladen', $health);
            break;
        default:
            sendErrorResponse('Unbekannte System-Ressource', 404);
    }
}

// Hilfsfunktionen für API-Endpunkte

function getMediaList($userId) {
    require_once '../includes/media_functions.php';
    $media = getUserMedia($userId);
    sendSuccessResponse('Media-Liste geladen', $media);
}

function getMediaItem($mediaId, $userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT * FROM media 
            WHERE id = :media_id AND user_id = :user_id
        ");
        $stmt->bindParam(':media_id', $mediaId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        $media = $stmt->fetch();
        
        if ($media) {
            sendSuccessResponse('Media-Item geladen', $media);
        } else {
            sendErrorResponse('Media-Item nicht gefunden', 404);
        }
    } catch (Exception $e) {
        sendErrorResponse('Fehler beim Laden des Media-Items', 500);
    }
}

function getPlaylists($userId) {
    require_once '../includes/playlist_functions.php';
    $playlists = getUserPlaylists($userId);
    sendSuccessResponse('Playlist-Liste geladen', $playlists);
}

function getPlaylist($playlistId, $userId) {
    require_once '../includes/playlist_functions.php';
    $playlist = getPlaylist($playlistId, $userId);
    
    if ($playlist) {
        $media = getPlaylistMedia($playlistId, $userId);
        $playlist['media'] = $media;
        sendSuccessResponse('Playlist geladen', $playlist);
    } else {
        sendErrorResponse('Playlist nicht gefunden', 404);
    }
}

function getDevices($userId) {
    require_once '../includes/playlist_functions.php';
    $devices = getUserDevices($userId);
    sendSuccessResponse('Device-Liste geladen', $devices);
}

function getDevice($deviceId, $userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT ud.*, p.name as playlist_name
            FROM user_devices ud
            LEFT JOIN playlists p ON ud.current_playlist_id = p.id
            WHERE ud.id = :device_id AND ud.user_id = :user_id
        ");
        $stmt->bindParam(':device_id', $deviceId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        $device = $stmt->fetch();
        
        if ($device) {
            sendSuccessResponse('Device geladen', $device);
        } else {
            sendErrorResponse('Device nicht gefunden', 404);
        }
    } catch (Exception $e) {
        sendErrorResponse('Fehler beim Laden des Devices', 500);
    }
}

function getSchedules($userId) {
    require_once '../includes/scheduling_functions.php';
    $schedules = getUserSchedules($userId);
    sendSuccessResponse('Schedule-Liste geladen', $schedules);
}

function getSchedule($scheduleId, $userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT ps.*, p.name as playlist_name, ud.device_name
            FROM playlist_schedules ps
            JOIN playlists p ON ps.playlist_id = p.id
            JOIN user_devices ud ON ps.device_id = ud.id
            WHERE ps.id = :schedule_id AND p.user_id = :user_id
        ");
        $stmt->bindParam(':schedule_id', $scheduleId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        $schedule = $stmt->fetch();
        
        if ($schedule) {
            sendSuccessResponse('Schedule geladen', $schedule);
        } else {
            sendErrorResponse('Schedule nicht gefunden', 404);
        }
    } catch (Exception $e) {
        sendErrorResponse('Fehler beim Laden des Schedules', 500);
    }
}

function checkDatabaseHealth() {
    try {
        $db = getDB();
        $stmt = $db->query("SELECT 1");
        return ['status' => 'ok', 'connection' => true];
    } catch (Exception $e) {
        return ['status' => 'error', 'connection' => false, 'error' => $e->getMessage()];
    }
}

function checkStorageHealth($userId) {
    try {
        $usage = calculateUserStorageUsage($userId);
        $limit = getUserStorageLimit($userId);
        $percentage = $limit > 0 ? ($usage / $limit) * 100 : 0;
        
        return [
            'status' => $percentage > 90 ? 'warning' : 'ok',
            'used' => $usage,
            'limit' => $limit,
            'percentage' => round($percentage, 2)
        ];
    } catch (Exception $e) {
        return ['status' => 'error', 'error' => $e->getMessage()];
    }
}

?>