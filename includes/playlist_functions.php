<?php
/**
 * Playlist Functions für Pablogate Digital Signage
 * Verwaltet Playlists, Device-Zuordnungen und Media-Playlist-Verknüpfungen
 */

/**
 * Erstellt eine neue Playlist für einen User
 */
function createPlaylist($userId, $name, $description = '') {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            INSERT INTO playlists (user_id, name, description) 
            VALUES (:user_id, :name, :description)
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':name', $name);
        $stmt->bindParam(':description', $description);
        $stmt->execute();
        
        return $db->lastInsertId();
        
    } catch (Exception $e) {
        error_log("Create playlist error: " . $e->getMessage());
        return false;
    }
}

/**
 * Lädt alle Playlists eines Users mit zusätzlichen Infos
 */
function getUserPlaylists($userId) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT 
                p.*,
                COUNT(DISTINCT pm.media_id) as media_count,
                COUNT(DISTINCT ud.id) as device_count,
                GROUP_CONCAT(DISTINCT ud.device_name SEPARATOR ', ') as device_names
            FROM playlists p
            LEFT JOIN playlist_media pm ON p.id = pm.playlist_id
            LEFT JOIN user_devices ud ON p.id = ud.current_playlist_id AND ud.is_active = 1
            WHERE p.user_id = :user_id AND p.is_active = 1
            GROUP BY p.id
            ORDER BY p.created_at DESC
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        return $stmt->fetchAll();
        
    } catch (Exception $e) {
        error_log("Get user playlists error: " . $e->getMessage());
        return [];
    }
}

/**
 * Lädt eine spezifische Playlist mit Details
 */
function getPlaylist($playlistId, $userId) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT p.*,
                   COUNT(DISTINCT pm.media_id) as media_count,
                   COUNT(DISTINCT ud.id) as device_count
            FROM playlists p
            LEFT JOIN playlist_media pm ON p.id = pm.playlist_id
            LEFT JOIN user_devices ud ON p.id = ud.current_playlist_id AND ud.is_active = 1
            WHERE p.id = :playlist_id AND p.user_id = :user_id
            GROUP BY p.id
        ");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        return $stmt->fetch();
        
    } catch (Exception $e) {
        error_log("Get playlist error: " . $e->getMessage());
        return false;
    }
}

/**
 * Lädt alle Medien einer Playlist (sortiert)
 */
function getPlaylistMedia($playlistId, $userId) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT 
                m.*,
                pm.sort_order,
                pm.added_at
            FROM media m
            JOIN playlist_media pm ON m.id = pm.media_id
            JOIN playlists p ON pm.playlist_id = p.id
            WHERE p.id = :playlist_id 
              AND p.user_id = :user_id
              AND m.is_active = 1
            ORDER BY pm.sort_order ASC, pm.added_at ASC
        ");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        return $stmt->fetchAll();
        
    } catch (Exception $e) {
        error_log("Get playlist media error: " . $e->getMessage());
        return [];
    }
}

/**
 * Fügt ein Medium zu einer Playlist hinzu
 */
function addMediaToPlaylist($playlistId, $mediaId, $userId) {
    try {
        $db = getDB();
        
        // Prüfen ob Playlist dem User gehört
        $stmt = $db->prepare("SELECT id FROM playlists WHERE id = :playlist_id AND user_id = :user_id");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        if (!$stmt->fetch()) {
            return false;
        }
        
        // Prüfen ob Medium dem User gehört
        $stmt = $db->prepare("SELECT id FROM media WHERE id = :media_id AND user_id = :user_id");
        $stmt->bindParam(':media_id', $mediaId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        if (!$stmt->fetch()) {
            return false;
        }
        
        // Nächste Sort-Order finden
        $stmt = $db->prepare("SELECT COALESCE(MAX(sort_order), 0) + 1 as next_order FROM playlist_media WHERE playlist_id = :playlist_id");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->execute();
        $nextOrder = $stmt->fetch()['next_order'];
        
        // Medium hinzufügen (IGNORE für Duplikate)
        $stmt = $db->prepare("
            INSERT IGNORE INTO playlist_media (playlist_id, media_id, sort_order) 
            VALUES (:playlist_id, :media_id, :sort_order)
        ");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->bindParam(':media_id', $mediaId);
        $stmt->bindParam(':sort_order', $nextOrder);
        $stmt->execute();
        
        // Playlist updated_at aktualisieren
        $stmt = $db->prepare("UPDATE playlists SET updated_at = NOW() WHERE id = :playlist_id");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->execute();
        
        return $stmt->rowCount() > 0;
        
    } catch (Exception $e) {
        error_log("Add media to playlist error: " . $e->getMessage());
        return false;
    }
}

/**
 * Entfernt ein Medium aus einer Playlist
 */
function removeMediaFromPlaylist($playlistId, $mediaId, $userId) {
    try {
        $db = getDB();
        
        // Prüfen ob Playlist dem User gehört
        $stmt = $db->prepare("SELECT id FROM playlists WHERE id = :playlist_id AND user_id = :user_id");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        if (!$stmt->fetch()) {
            return false;
        }
        
        // Medium aus Playlist entfernen
        $stmt = $db->prepare("DELETE FROM playlist_media WHERE playlist_id = :playlist_id AND media_id = :media_id");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->bindParam(':media_id', $mediaId);
        $stmt->execute();
        
        // Sort-Order neu organisieren
        reorganizePlaylistOrder($playlistId);
        
        // Playlist updated_at aktualisieren
        $stmt = $db->prepare("UPDATE playlists SET updated_at = NOW() WHERE id = :playlist_id");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->execute();
        
        return true;
        
    } catch (Exception $e) {
        error_log("Remove media from playlist error: " . $e->getMessage());
        return false;
    }
}

/**
 * Reorganisiert die Sort-Order einer Playlist (lückenlose Nummerierung)
 */
function reorganizePlaylistOrder($playlistId) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT media_id FROM playlist_media 
            WHERE playlist_id = :playlist_id 
            ORDER BY sort_order ASC, added_at ASC
        ");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->execute();
        $mediaIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
        
        // Neue Order zuweisen
        $order = 1;
        foreach ($mediaIds as $mediaId) {
            $updateStmt = $db->prepare("UPDATE playlist_media SET sort_order = :order WHERE playlist_id = :playlist_id AND media_id = :media_id");
            $updateStmt->bindParam(':order', $order);
            $updateStmt->bindParam(':playlist_id', $playlistId);
            $updateStmt->bindParam(':media_id', $mediaId);
            $updateStmt->execute();
            $order++;
        }
        
    } catch (Exception $e) {
        error_log("Reorganize playlist order error: " . $e->getMessage());
    }
}

/**
 * Lädt alle User-Devices mit aktueller Playlist-Info
 */
function getUserDevices($userId) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT 
                ud.*,
                p.name as playlist_name,
                TIMESTAMPDIFF(MINUTE, ud.last_seen, NOW()) as minutes_offline
            FROM user_devices ud
            LEFT JOIN playlists p ON ud.current_playlist_id = p.id
            WHERE ud.user_id = :user_id AND ud.is_active = 1
            ORDER BY ud.created_at DESC
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        return $stmt->fetchAll();
        
    } catch (Exception $e) {
        error_log("Get user devices error: " . $e->getMessage());
        return [];
    }
}

/**
 * Erstellt ein neues Device mit Token
 */
function createDevice($userId, $deviceName) {
    try {
        $db = getDB();
        
        // Eindeutigen Token generieren
        $token = 'pb_' . $userId . '_' . md5($deviceName . microtime() . rand());
        
        $stmt = $db->prepare("
            INSERT INTO user_devices (user_id, device_name, device_token) 
            VALUES (:user_id, :device_name, :device_token)
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':device_name', $deviceName);
        $stmt->bindParam(':device_token', $token);
        $stmt->execute();
        
        return [
            'device_id' => $db->lastInsertId(),
            'token' => $token
        ];
        
    } catch (Exception $e) {
        error_log("Create device error: " . $e->getMessage());
        return false;
    }
}

/**
 * Ändert die Playlist eines Devices
 * WICHTIG: Entfernt automatisch die Playlist von anderen Devices (falls exklusiv gewünscht)
 */
function changeDevicePlaylist($deviceId, $playlistId, $userId) {
    try {
        $db = getDB();
        
        // Prüfen ob Device dem User gehört
        $stmt = $db->prepare("SELECT id FROM user_devices WHERE id = :device_id AND user_id = :user_id");
        $stmt->bindParam(':device_id', $deviceId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        if (!$stmt->fetch()) {
            return false;
        }
        
        // Prüfen ob Playlist dem User gehört (falls nicht NULL)
        if ($playlistId > 0) {
            $stmt = $db->prepare("SELECT id FROM playlists WHERE id = :playlist_id AND user_id = :user_id");
            $stmt->bindParam(':playlist_id', $playlistId);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            
            if (!$stmt->fetch()) {
                return false;
            }
        }
        
        // Playlist zuordnen (NULL für keine Playlist)
        $playlistIdForUpdate = $playlistId > 0 ? $playlistId : null;
        
        $stmt = $db->prepare("
            UPDATE user_devices 
            SET current_playlist_id = :playlist_id, last_command = NOW() 
            WHERE id = :device_id
        ");
        $stmt->bindParam(':playlist_id', $playlistIdForUpdate);
        $stmt->bindParam(':device_id', $deviceId);
        $stmt->execute();
        
        return true;
        
    } catch (Exception $e) {
        error_log("Change device playlist error: " . $e->getMessage());
        return false;
    }
}

/**
 * Sendet einen Command an ein Device (für später)
 */
function sendDeviceCommand($deviceId, $command, $userId) {
    try {
        $db = getDB();
        
        // Prüfen ob Device dem User gehört
        $stmt = $db->prepare("SELECT id FROM user_devices WHERE id = :device_id AND user_id = :user_id");
        $stmt->bindParam(':device_id', $deviceId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        if (!$stmt->fetch()) {
            return false;
        }
        
        // Command-Timestamp aktualisieren
        $stmt = $db->prepare("UPDATE user_devices SET last_command = NOW() WHERE id = :device_id");
        $stmt->bindParam(':device_id', $deviceId);
        $stmt->execute();
        
        // Hier könnte später ein Command-Queue-System implementiert werden
        
        return true;
        
    } catch (Exception $e) {
        error_log("Send device command error: " . $e->getMessage());
        return false;
    }
}

/**
 * Device-Status-Summary für Dashboard
 */
function getDeviceStatusSummary($userId) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total_devices,
                COUNT(CASE WHEN status = 'online' THEN 1 END) as online_devices,
                COUNT(CASE WHEN current_playlist_id IS NOT NULL THEN 1 END) as active_devices
            FROM user_devices 
            WHERE user_id = :user_id AND is_active = 1
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        $result = $stmt->fetch();
        
        return [
            'total_devices' => (int)$result['total_devices'],
            'online_devices' => (int)$result['online_devices'],
            'active_devices' => (int)$result['active_devices']
        ];
        
    } catch (Exception $e) {
        error_log("Get device status summary error: " . $e->getMessage());
        return [
            'total_devices' => 0,
            'online_devices' => 0,
            'active_devices' => 0
        ];
    }
}

/**
 * Lädt Media für Player basierend auf Device-Token
 */
function getPlayerMedia($deviceToken) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT 
                m.display_name,
                m.stored_filename,
                m.file_type,
                m.mime_type,
                m.display_duration,
                pm.sort_order
            FROM user_devices ud
            JOIN playlists p ON ud.current_playlist_id = p.id
            JOIN playlist_media pm ON p.id = pm.playlist_id
            JOIN media m ON pm.media_id = m.id
            WHERE ud.device_token = :token 
              AND ud.is_active = 1 
              AND m.is_active = 1
            ORDER BY pm.sort_order ASC
        ");
        $stmt->bindParam(':token', $deviceToken);
        $stmt->execute();
        
        return $stmt->fetchAll();
        
    } catch (Exception $e) {
        error_log("Get player media error: " . $e->getMessage());
        return [];
    }
}

/**
 * Device als online markieren (für Player)
 */
function updateDeviceStatus($deviceToken, $status = 'online') {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            UPDATE user_devices 
            SET status = :status, last_seen = NOW() 
            WHERE device_token = :token
        ");
        $stmt->bindParam(':status', $status);
        $stmt->bindParam(':token', $deviceToken);
        $stmt->execute();
        
        return $stmt->rowCount() > 0;
        
    } catch (Exception $e) {
        error_log("Update device status error: " . $e->getMessage());
        return false;
    }
}

?>