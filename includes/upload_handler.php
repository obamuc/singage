<?php
/**
 * Pablogate Upload Handler mit Security-Verbesserungen
 * Handles multi-file uploads with enhanced validation
 */

function handleFileUpload() {
    global $error, $success;
    
    if (!($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload']) && isset($_FILES['media']))) {
        return;
    }
    
    $files = $_FILES['media'];
    $uploadedCount = 0;
    $errors = [];
    $successFiles = [];
    
    // Prüfen ob einzelne Datei oder mehrere
    if (is_array($files['name'])) {
        $fileCount = count($files['name']);
    } else {
        // Einzelne Datei - in Array umwandeln für einheitliche Behandlung
        $files = [
            'name' => [$files['name']],
            'type' => [$files['type']],
            'tmp_name' => [$files['tmp_name']],
            'error' => [$files['error']],
            'size' => [$files['size']]
        ];
        $fileCount = 1;
    }
    
    try {
        $db = getDB();
        
        // Validation-Konfiguration
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'mp4', 'webm', 'mov'];
        $allowedMimeTypes = [
            'image/jpeg', 'image/jpg', 'image/png', 'image/gif',
            'video/mp4', 'video/webm', 'video/quicktime'
        ];
        $maxSize = 50 * 1024 * 1024; // 50MB
        
        for ($i = 0; $i < $fileCount; $i++) {
            $fileName = $files['name'][$i];
            $fileError = $files['error'][$i];
            $fileTmpName = $files['tmp_name'][$i];
            $fileSize = $files['size'][$i];
            $mimeType = $files['type'][$i];
            
            if ($fileError === UPLOAD_ERR_OK) {
                $originalName = $fileName;
                $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                
                // Erweiterte Validierung - MIME-Type und File-Header prüfen
                
                // 1. Extension-Check
                if (!in_array($extension, $allowedExtensions)) {
                    $errors[] = $originalName . ': Dateityp nicht erlaubt';
                    continue;
                }
                
                // 2. MIME-Type vom Browser prüfen
                if (!in_array($mimeType, $allowedMimeTypes)) {
                    $errors[] = $originalName . ': MIME-Type nicht erlaubt (' . $mimeType . ')';
                    continue;
                }
                
                // 3. File-Header-Validierung (echte Datei-Inhalte prüfen)
                if (extension_loaded('fileinfo')) {
                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $realMimeType = finfo_file($finfo, $fileTmpName);
                    finfo_close($finfo);
                    
                    if (!in_array($realMimeType, $allowedMimeTypes)) {
                        $errors[] = $originalName . ': Datei-Inhalt stimmt nicht mit Extension überein';
                        continue;
                    }
                } else {
                    // Fallback: finfo nicht verfügbar, nur MIME-Type vom Browser prüfen
                    error_log("Warning: fileinfo extension not available, using browser MIME-Type only");
                }
                
                // 4. Gefährliche Extensions in Dateinamen verbieten
                if (preg_match('/\.(php|exe|bat|sh|js|html|htm)$/i', $originalName)) {
                    $errors[] = $originalName . ': Potentiell gefährlicher Dateiname';
                    continue;
                }
                
                // 5. File-Size-Limit
                if ($fileSize > $maxSize) {
                    $errors[] = $originalName . ': Datei zu groß (max 50MB)';
                    continue;
                }
                
                // File-Type für Ordnerstruktur bestimmen
                $fileType = in_array($extension, ['jpg', 'jpeg', 'png', 'gif']) ? 'image' : 'video';
                
                // Display-Name = Original-Name (bei Multi-Upload kein Custom-Name)
                $displayName = $originalName;
                
                // Ordnerstruktur erstellen
                $userDir = 'uploads/user_' . $_SESSION['user_id'];
                $typeDir = $userDir . '/' . ($fileType === 'image' ? 'images' : 'videos');
                
                // Ordner erstellen falls nicht vorhanden
                if (!is_dir($userDir)) {
                    mkdir($userDir, 0755, true);
                }
                if (!is_dir($typeDir)) {
                    mkdir($typeDir, 0755, true);
                }
                
                // Sicherer Dateiname (ohne user_id prefix, da schon im Ordner)
                $storedFilename = time() . '_' . uniqid() . '.' . $extension;
                $uploadPath = $typeDir . '/' . $storedFilename;
                $relativeStoredPath = 'user_' . $_SESSION['user_id'] . '/' . ($fileType === 'image' ? 'images' : 'videos') . '/' . $storedFilename;
                
                if (move_uploaded_file($fileTmpName, $uploadPath)) {
                    // In Datenbank speichern mit relativem Pfad
                    if (saveMediaToDB($_SESSION['user_id'], $originalName, $displayName, $relativeStoredPath, $extension, $fileSize, $mimeType, $fileType)) {
                        try {
                            $db = getDB();
                            $mediaId = $db->lastInsertId();
                            
                            // Wenn wir in einem Playlist-Context sind, Media automatisch hinzufügen
                            if (isset($_GET['id']) && !empty($_GET['id'])) {
                                $playlistId = (int)$_GET['id'];
                                addMediaToPlaylist($playlistId, $mediaId, $_SESSION['user_id']);
                            }
                            
                            // Storage-Usage aktualisieren
                            $updateStmt = $db->prepare("
                                UPDATE users 
                                SET storage_used = storage_used + :file_size 
                                WHERE id = :user_id
                            ");
                            $updateStmt->bindParam(':file_size', $fileSize);
                            $updateStmt->bindParam(':user_id', $_SESSION['user_id']);
                            $updateStmt->execute();
                            
                        } catch (Exception $e) {
                            error_log("Post-upload processing error: " . $e->getMessage());
                        }

                        $uploadedCount++;
                        $successFiles[] = $displayName;
                    } else {
                        // Bei DB-Fehler: Datei wieder löschen
                        unlink($uploadPath);
                        $errors[] = $originalName . ': DB-Fehler';
                    }
                } else {
                    $errors[] = $originalName . ': Fehler beim Speichern';
                }
            } else {
                $errors[] = $originalName . ': Upload-Fehler ' . $fileError;
            }
        }
        
        // Erfolgs-/Fehlermeldungen zusammenfassen
        if ($uploadedCount > 0) {
            $success = $uploadedCount . ' Datei(en) erfolgreich hochgeladen';
            if ($uploadedCount <= 3) {
                $success .= ': ' . implode(', ', $successFiles);
            }
        }
        
        if (!empty($errors)) {
            $errorMsg = 'Probleme bei ' . count($errors) . ' Datei(en)';
            if (count($errors) <= 3) {
                $errorMsg .= ': ' . implode('; ', $errors);
            }
            
            if ($uploadedCount > 0) {
                $success .= '. ' . $errorMsg;
            } else {
                $error = $errorMsg;
            }
        }
        
    } catch (Exception $e) {
        $error = 'Schwerwiegender Upload-Fehler: ' . $e->getMessage();
    }
}
?>

