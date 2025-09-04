<?php
/**
 * Pablogate Media Functions
 * Database operations for media management
 */

/**
 * Save media information to database
 */
function saveMediaToDB($userId, $originalName, $displayName, $storedFilename, $extension, $fileSize, $mimeType, $fileType) {
    try {
        $db = getDB();
        
        $stmt = $db->prepare("
            INSERT INTO media (
                user_id, original_filename, display_name, stored_filename, 
                file_extension, file_size, file_type, mime_type
            ) VALUES (
                :user_id, :original_filename, :display_name, :stored_filename,
                :file_extension, :file_size, :file_type, :mime_type
            )
        ");
        
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':original_filename', $originalName);
        $stmt->bindParam(':display_name', $displayName);
        $stmt->bindParam(':stored_filename', $storedFilename);
        $stmt->bindParam(':file_extension', $extension);
        $stmt->bindParam(':file_size', $fileSize);
        $stmt->bindParam(':file_type', $fileType);
        $stmt->bindParam(':mime_type', $mimeType);
        
        return $stmt->execute();
        
    } catch (Exception $e) {
        error_log("Media DB Save Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Get all media for a user
 */
function getUserMedia($userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            SELECT id, original_filename, display_name, stored_filename, file_extension, 
                   file_size, file_type, is_active, display_duration, upload_date
            FROM media 
            WHERE user_id = :user_id 
            ORDER BY upload_date DESC
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        return $stmt->fetchAll();
        
    } catch (Exception $e) {
        error_log("Get User Media Error: " . $e->getMessage());
        return [];
    }
}

/**
 * Delete multiple media items
 */
function bulkDeleteMedia($userId, $mediaIds) {
    try {
        $db = getDB();
        $db->beginTransaction();
        
        $deletedCount = 0;
        $errors = [];
        
        foreach ($mediaIds as $mediaId) {
            // Media-Info aus DB laden
            $stmt = $db->prepare("SELECT stored_filename FROM media WHERE id = :id AND user_id = :user_id");
            $stmt->bindParam(':id', $mediaId);
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            $media = $stmt->fetch();
            
            if ($media) {
                $filePath = 'uploads/' . $media['stored_filename'];
                
                // Datei löschen
                if (file_exists($filePath)) {
                    unlink($filePath);
                }
                
                // DB-Eintrag löschen
                $deleteStmt = $db->prepare("DELETE FROM media WHERE id = :id AND user_id = :user_id");
                $deleteStmt->bindParam(':id', $mediaId);
                $deleteStmt->bindParam(':user_id', $userId);
                $deleteStmt->execute();
                
                $deletedCount++;
            } else {
                $errors[] = "Media ID $mediaId nicht gefunden";
            }
        }
        
        $db->commit();
        return ['deleted' => $deletedCount, 'errors' => $errors];
        
    } catch (Exception $e) {
        $db->rollBack();
        error_log("Bulk Delete Error: " . $e->getMessage());
        return ['deleted' => 0, 'errors' => ['Datenbankfehler: ' . $e->getMessage()]];
    }
}

/**
 * Toggle media active status
 */
function toggleMediaStatus($userId, $mediaId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            UPDATE media 
            SET is_active = NOT is_active 
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->bindParam(':id', $mediaId);
        $stmt->bindParam(':user_id', $userId);
        return $stmt->execute();
        
    } catch (Exception $e) {
        error_log("Toggle Media Status Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Update media display duration
 */
function updateMediaDuration($userId, $mediaId, $duration) {
    try {
        $db = getDB();
        $stmt = $db->prepare("
            UPDATE media 
            SET display_duration = :duration 
            WHERE id = :id AND user_id = :user_id
        ");
        $stmt->bindParam(':duration', $duration);
        $stmt->bindParam(':id', $mediaId);
        $stmt->bindParam(':user_id', $userId);
        return $stmt->execute();
        
    } catch (Exception $e) {
        error_log("Update Media Duration Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Generate secure player token for user
 */
function generatePlayerToken($userId) {
    return 'pb_' . $userId . '_' . bin2hex(random_bytes(16));
}

/**
 * Get or create player token for user
 */
function getUserPlayerToken($userId) {
    try {
        $db = getDB();
        
        // Prüfen ob User bereits Token hat
        $stmt = $db->prepare("SELECT device_token FROM user_devices WHERE user_id = :user_id AND is_active = 1 LIMIT 1");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        $device = $stmt->fetch();
        
        if ($device) {
            return $device['device_token'];
        }
        
        // Neuen Token erstellen
        $token = generatePlayerToken($userId);
        $stmt = $db->prepare("
            INSERT INTO user_devices (user_id, device_name, device_token) 
            VALUES (:user_id, :device_name, :device_token)
        ");
        $stmt->bindParam(':user_id', $userId);
        $stmt->bindParam(':device_name', $deviceName = 'Mein Display');
        $stmt->bindParam(':device_token', $token);
        $stmt->execute();
        
        return $token;
        
    } catch (Exception $e) {
        error_log("Get Player Token Error: " . $e->getMessage());
        return false;
    }
}

/**
 * Get user information
 */
function getUserInfo($userId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT username, business_name FROM users WHERE id = :user_id");
        $stmt->bindParam(':user_id', $userId);
        $stmt->execute();
        return $stmt->fetch();
        
    } catch (Exception $e) {
        error_log("Get User Info Error: " . $e->getMessage());
        return null;
    }
}
?>