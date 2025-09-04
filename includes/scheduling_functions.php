<?php
/**
 * Pablogate Scheduling Functions
 * Verwaltet Zeitplanung für Playlists und Devices
 */

/**
 * Erstellt einen neuen Zeitplan für eine Playlist
 */
function createPlaylistSchedule($playlistId, $deviceId, $startTime, $endTime, $daysOfWeek, $userId, $startDate = null, $endDate = null) {
    try {
        $db = getDB();
        
        // Berechtigung prüfen
        if (!hasPlaylistPermission($playlistId, $userId) || !hasDevicePermission($deviceId, $userId)) {
            return false;
        }
        
        $stmt = $db->prepare("
            INSERT INTO playlist_schedules (
                playlist_id, device_id, start_time, end_time, 
                days_of_week, start_date, end_date
            ) VALUES (
                :playlist_id, :device_id, :start_time, :end_time,
                :days_of_week, :start_date, :end_date
            )
        ");
        
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->bindParam(':device_id', $deviceId);
        $stmt->bindParam(':start_time', $startTime);
        $stmt->bindParam(':end_time', $endTime);
        $stmt->bindParam(':days_of_week', $daysOfWeek);
        $stmt->bindParam(':start_date', $startDate);
        $stmt->bindParam(':end_date', $endDate);
        
        $stmt->execute();
        
        $scheduleId = $db->lastInsertId();
        
        // Activity loggen
        logActivity($userId, 'schedule_created', [
            'schedule_id' => $scheduleId,
            'playlist_id' => $playlistId,
            'device_id' => $deviceId,
            'time_range' => "$startTime - $endTime",
            'days' => $daysOfWeek
        ]);
        
        return $scheduleId;
        
    } catch (Exception $e) {
        error_log("Create playlist schedule error: " . $e->getMessage());
        return false;
    }
}

/**
 * Lädt alle Zeitpläne für einen Benutzer
 */
function getUserSchedules($userId) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT 
                ps.*,
                p.name as playlist_name,
                ud.device_name,
                CASE 
                    WHEN ps.start_date IS NULL AND ps.end_date IS NULL THEN 'Wiederkehrend'
                    WHEN ps.start_date IS NOT NULL AND ps.end_date IS NOT NULL THEN CONCAT('Vom ', ps.start_date, ' bis ', ps.end_date)
                    WHEN ps.start_date IS NOT NULL THEN CONCAT('Ab ', ps.start_date)
                    ELSE 'Bis ' + ps.end_date
                END as date_range
            FROM playlist_schedules ps
            JOIN playlists p ON ps.playlist_id = p.id
            JOIN user_devices ud ON ps.device_id = ud.id
            WHERE p.user_id = :user_id AND ps.is_active = 1
            ORDER BY ps.start_time ASC, ps.created_at DESC
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        return $stmt->fetchAll();
        
    } catch (Exception $e) {
        error_log("Get user schedules error: " . $e->getMessage());
        return [];
    }
}

/**
 * Lädt aktive Zeitpläne für ein Device
 */
function getActiveSchedulesForDevice($deviceId) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT 
                ps.*,
                p.name as playlist_name,
                p.description as playlist_description
            FROM playlist_schedules ps
            JOIN playlists p ON ps.playlist_id = p.id
            WHERE ps.device_id = :device_id 
            AND ps.is_active = 1
            AND (ps.start_date IS NULL OR ps.start_date <= CURDATE())
            AND (ps.end_date IS NULL OR ps.end_date >= CURDATE())
            ORDER BY ps.start_time ASC
        ");
        $stmt->bindParam(':device_id', $deviceId);
        $stmt->execute();
        
        return $stmt->fetchAll();
        
    } catch (Exception $e) {
        error_log("Get active schedules for device error: " . $e->getMessage());
        return [];
    }
}

/**
 * Bestimmt die aktuelle Playlist für ein Device basierend auf Zeitplan
 */
function getCurrentPlaylistForDevice($deviceId) {
    try {
        $db = getDB();
        
        $currentTime = date('H:i:s');
        $currentDay = strtolower(date('l')); // monday, tuesday, etc.
        
        $stmt = $db->prepare("
            SELECT 
                ps.playlist_id,
                p.name as playlist_name,
                ps.start_time,
                ps.end_time
            FROM playlist_schedules ps
            JOIN playlists p ON ps.playlist_id = p.id
            WHERE ps.device_id = :device_id 
            AND ps.is_active = 1
            AND FIND_IN_SET(:current_day, ps.days_of_week) > 0
            AND ps.start_time <= :current_time
            AND ps.end_time >= :current_time
            AND (ps.start_date IS NULL OR ps.start_date <= CURDATE())
            AND (ps.end_date IS NULL OR ps.end_date >= CURDATE())
            ORDER BY ps.start_time DESC
            LIMIT 1
        ");
        
        $stmt->bindParam(':device_id', $deviceId);
        $stmt->bindParam(':current_day', $currentDay);
        $stmt->bindParam(':current_time', $currentTime);
        $stmt->execute();
        
        $result = $stmt->fetch();
        
        if ($result) {
            return [
                'playlist_id' => $result['playlist_id'],
                'playlist_name' => $result['playlist_name'],
                'schedule_info' => "{$result['start_time']} - {$result['end_time']}"
            ];
        }
        
        return null;
        
    } catch (Exception $e) {
        error_log("Get current playlist for device error: " . $e->getMessage());
        return null;
    }
}

/**
 * Aktualisiert einen Zeitplan
 */
function updatePlaylistSchedule($scheduleId, $userId, $data) {
    try {
        $db = getDB();
        
        // Berechtigung prüfen
        $stmt = $db->prepare("
            SELECT ps.*, p.user_id 
            FROM playlist_schedules ps
            JOIN playlists p ON ps.playlist_id = p.id
            WHERE ps.id = :schedule_id AND p.user_id = :user_id
        ");
        $stmt->bindParam(':schedule_id', $scheduleId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        if (!$stmt->fetch()) {
            return false;
        }
        
        // Update-Felder zusammenstellen
        $updateFields = [];
        $params = [':schedule_id' => $scheduleId];
        
        if (isset($data['start_time'])) {
            $updateFields[] = 'start_time = :start_time';
            $params[':start_time'] = $data['start_time'];
        }
        
        if (isset($data['end_time'])) {
            $updateFields[] = 'end_time = :end_time';
            $params[':end_time'] = $data['end_time'];
        }
        
        if (isset($data['days_of_week'])) {
            $updateFields[] = 'days_of_week = :days_of_week';
            $params[':days_of_week'] = $data['days_of_week'];
        }
        
        if (isset($data['start_date'])) {
            $updateFields[] = 'start_date = :start_date';
            $params[':start_date'] = $data['start_date'];
        }
        
        if (isset($data['end_date'])) {
            $updateFields[] = 'end_date = :end_date';
            $params[':end_date'] = $data['end_date'];
        }
        
        if (isset($data['is_active'])) {
            $updateFields[] = 'is_active = :is_active';
            $params[':is_active'] = $data['is_active'];
        }
        
        if (empty($updateFields)) {
            return false;
        }
        
        $updateFields[] = 'updated_at = NOW()';
        
        $stmt = $db->prepare("
            UPDATE playlist_schedules 
            SET " . implode(', ', $updateFields) . "
            WHERE id = :schedule_id
        ");
        
        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value);
        }
        
        $stmt->execute();
        
        // Activity loggen
        logActivity($userId, 'schedule_updated', [
            'schedule_id' => $scheduleId,
            'changes' => $data
        ]);
        
        return true;
        
    } catch (Exception $e) {
        error_log("Update playlist schedule error: " . $e->getMessage());
        return false;
    }
}

/**
 * Löscht einen Zeitplan
 */
function deletePlaylistSchedule($scheduleId, $userId) {
    try {
        $db = getDB();
        
        // Berechtigung prüfen
        $stmt = $db->prepare("
            SELECT ps.*, p.user_id 
            FROM playlist_schedules ps
            JOIN playlists p ON ps.playlist_id = p.id
            WHERE ps.id = :schedule_id AND p.user_id = :user_id
        ");
        $stmt->bindParam(':schedule_id', $scheduleId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        $schedule = $stmt->fetch();
        if (!$schedule) {
            return false;
        }
        
        // Zeitplan löschen
        $stmt = $db->prepare("DELETE FROM playlist_schedules WHERE id = :schedule_id");
        $stmt->bindParam(':schedule_id', $scheduleId);
        $stmt->execute();
        
        // Activity loggen
        logActivity($userId, 'schedule_deleted', [
            'schedule_id' => $scheduleId,
            'playlist_id' => $schedule['playlist_id'],
            'device_id' => $schedule['device_id']
        ]);
        
        return true;
        
    } catch (Exception $e) {
        error_log("Delete playlist schedule error: " . $e->getMessage());
        return false;
    }
}

/**
 * Prüft ob ein Benutzer Berechtigung für eine Playlist hat
 */
function hasPlaylistPermission($playlistId, $userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT id FROM playlists WHERE id = :playlist_id AND user_id = :user_id");
        $stmt->bindParam(':playlist_id', $playlistId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        return $stmt->fetch() !== false;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Prüft ob ein Benutzer Berechtigung für ein Device hat
 */
function hasDevicePermission($deviceId, $userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT id FROM user_devices WHERE id = :device_id AND user_id = :user_id");
        $stmt->bindParam(':device_id', $deviceId);
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        return $stmt->fetch() !== false;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Lädt Zeitplan-Statistiken für einen Benutzer
 */
function getScheduleStats($userId) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total_schedules,
                COUNT(CASE WHEN is_active = 1 THEN 1 END) as active_schedules,
                COUNT(CASE WHEN start_date IS NULL AND end_date IS NULL THEN 1 END) as recurring_schedules,
                COUNT(CASE WHEN start_date IS NOT NULL OR end_date IS NOT NULL THEN 1 END) as date_limited_schedules
            FROM playlist_schedules ps
            JOIN playlists p ON ps.playlist_id = p.id
            WHERE p.user_id = :user_id
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        
        return $stmt->fetch();
        
    } catch (Exception $e) {
        error_log("Get schedule stats error: " . $e->getMessage());
        return [
            'total_schedules' => 0,
            'active_schedules' => 0,
            'recurring_schedules' => 0,
            'date_limited_schedules' => 0
        ];
    }
}

/**
 * Automatische Playlist-Zuweisung basierend auf Zeitplan
 */
function updateDevicePlaylistsFromSchedule() {
    try {
        $db = getDB();
        
        // Alle aktiven Devices laden
        $stmt = $db->prepare("
            SELECT id, user_id, device_name, current_playlist_id
            FROM user_devices 
            WHERE is_active = 1
        ");
        $stmt->execute();
        $devices = $stmt->fetchAll();
        
        $updatedCount = 0;
        
        foreach ($devices as $device) {
            $scheduledPlaylist = getCurrentPlaylistForDevice($device['id']);
            
            if ($scheduledPlaylist) {
                // Playlist basierend auf Zeitplan zuweisen
                if ($device['current_playlist_id'] != $scheduledPlaylist['playlist_id']) {
                    $updateStmt = $db->prepare("
                        UPDATE user_devices 
                        SET current_playlist_id = :playlist_id, last_command = NOW()
                        WHERE id = :device_id
                    ");
                    $updateStmt->bindParam(':playlist_id', $scheduledPlaylist['playlist_id']);
                    $updateStmt->bindParam(':device_id', $device['id']);
                    $updateStmt->execute();
                    
                    $updatedCount++;
                    
                    // Activity loggen
                    logActivity($device['user_id'], 'auto_playlist_assignment', [
                        'device_id' => $device['id'],
                        'device_name' => $device['device_name'],
                        'playlist_id' => $scheduledPlaylist['playlist_id'],
                        'playlist_name' => $scheduledPlaylist['playlist_name'],
                        'schedule_info' => $scheduledPlaylist['schedule_info']
                    ]);
                }
            }
        }
        
        return $updatedCount;
        
    } catch (Exception $e) {
        error_log("Update device playlists from schedule error: " . $e->getMessage());
        return 0;
    }
}

?>