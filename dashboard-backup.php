<?php
/**
 * Pablogage - Dashboard mit DB-Speicherung
 * Version 53
 */

session_start();
header('Content-Type: text/html; charset=utf-8');

// Login-Check
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

require_once 'config/database.php';

$error = '';
$success = '';

// Bulk-Delete verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete']) && isset($_POST['selected_files'])) {
    $selectedFiles = $_POST['selected_files'];
    $deletedCount = 0;
    $errors = [];
    
    try {
        $db = getDB();
        $db->beginTransaction();
        
        foreach ($selectedFiles as $mediaId) {
            // Media-Info aus DB laden
            $stmt = $db->prepare("SELECT stored_filename FROM media WHERE id = :id AND user_id = :user_id");
            $stmt->bindParam(':id', $mediaId);
            $stmt->bindParam(':user_id', $_SESSION['user_id']);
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
                $deleteStmt->bindParam(':user_id', $_SESSION['user_id']);
                $deleteStmt->execute();
                
                $deletedCount++;
            } else {
                $errors[] = "Media ID $mediaId nicht gefunden";
            }
        }
        
        $db->commit();
        
        if ($deletedCount > 0) {
            $success = $deletedCount . ' Datei(en) erfolgreich gelöscht.';
            if (!empty($errors)) {
                $success .= ' Probleme bei: ' . implode(', ', $errors);
            }
        } else {
            $error = 'Keine Dateien gelöscht. Probleme: ' . implode(', ', $errors);
        }
        
    } catch (Exception $e) {
        $db->rollBack();
        $error = 'Fehler beim Löschen: ' . $e->getMessage();
    }
    
    // REDIRECT nach Delete um F5-Duplikation zu vermeiden
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit;
}

// Multi-File-Upload verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload']) && isset($_FILES['media'])) {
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
        $allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'mp4', 'webm', 'mov'];
        $maxSize = 100 * 1024 * 1024; // 100MB
        
        for ($i = 0; $i < $fileCount; $i++) {
            $fileName = $files['name'][$i];
            $fileError = $files['error'][$i];
            $fileTmpName = $files['tmp_name'][$i];
            $fileSize = $files['size'][$i];
            $mimeType = $files['type'][$i];
            
            if ($fileError === UPLOAD_ERR_OK) {
                $originalName = $fileName;
                $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
                
                // Validierung pro Datei
                if (!in_array($extension, $allowedTypes)) {
                    $errors[] = $originalName . ': Dateityp nicht erlaubt';
                    continue;
                }
                
                if ($fileSize > $maxSize) {
                    $errors[] = $originalName . ': Datei zu groß (max 100MB)';
                    continue;
                }
                
                // Display-Name = Original-Name (bei Multi-Upload kein Custom-Name)
                $displayName = $originalName;
                
                // Sicherer Dateiname für Speicherung
                $storedFilename = $_SESSION['user_id'] . '_' . time() . '_' . uniqid() . '.' . $extension;
                $uploadPath = 'uploads/' . $storedFilename;
                
                if (move_uploaded_file($fileTmpName, $uploadPath)) {
                    // In Datenbank speichern
                    try {
                        $fileType = in_array($extension, ['jpg', 'jpeg', 'png', 'gif']) ? 'image' : 'video';
                        
                        $stmt = $db->prepare("
                            INSERT INTO media (
                                user_id, original_filename, display_name, stored_filename, 
                                file_extension, file_size, file_type, mime_type
                            ) VALUES (
                                :user_id, :original_filename, :display_name, :stored_filename,
                                :file_extension, :file_size, :file_type, :mime_type
                            )
                        ");
                        
                        $stmt->bindParam(':user_id', $_SESSION['user_id']);
                        $stmt->bindParam(':original_filename', $originalName);
                        $stmt->bindParam(':display_name', $displayName);
                        $stmt->bindParam(':stored_filename', $storedFilename);
                        $stmt->bindParam(':file_extension', $extension);
                        $stmt->bindParam(':file_size', $fileSize);
                        $stmt->bindParam(':file_type', $fileType);
                        $stmt->bindParam(':mime_type', $mimeType);
                        
                        $stmt->execute();
                        
                        $uploadedCount++;
                        $successFiles[] = $displayName;
                        
                    } catch (Exception $e) {
                        // Bei DB-Fehler: Datei wieder löschen
                        unlink($uploadPath);
                        $errors[] = $originalName . ': DB-Fehler - ' . $e->getMessage();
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

// User-Info laden
try {
    $db = getDB();
    $stmt = $db->prepare("SELECT username, business_name FROM users WHERE id = :user_id");
    $stmt->bindParam(':user_id', $_SESSION['user_id']);
    $stmt->execute();
    $userInfo = $stmt->fetch();
    
    // Media aus Datenbank laden (statt scandir)
    $stmt = $db->prepare("
        SELECT id, original_filename, display_name, stored_filename, file_extension, 
               file_size, file_type, is_active, display_duration, upload_date
        FROM media 
        WHERE user_id = :user_id 
        ORDER BY upload_date DESC
    ");
    $stmt->bindParam(':user_id', $_SESSION['user_id']);
    $stmt->execute();
    $uploadedFiles = $stmt->fetchAll();
    
} catch (Exception $e) {
    $error = 'Fehler beim Laden der Daten: ' . $e->getMessage();
    $userInfo = null;
    $uploadedFiles = [];
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Pablogage</title>
    
    <script>
        // Global functions - defined BEFORE HTML
        function checkDeleteButton() {
            const checkboxes = document.querySelectorAll('.file-checkbox:checked');
            const deleteButton = document.getElementById('deleteButton');
            const deleteCount = document.getElementById('deleteCount');
            
            console.log('checkDeleteButton: found', checkboxes.length, 'checked boxes');
            
            if (deleteCount) deleteCount.textContent = checkboxes.length;
            
            if (deleteButton) {
                if (checkboxes.length > 0) {
                    deleteButton.disabled = false;
                    deleteButton.style.backgroundColor = '#dc3545';
                    deleteButton.style.opacity = '1';
                } else {
                    deleteButton.disabled = true;
                    deleteButton.style.backgroundColor = '#ccc';
                    deleteButton.style.opacity = '0.6';
                }
            }
            
            // Visual feedback
            document.querySelectorAll('.media-item').forEach(item => {
                const checkbox = item.querySelector('.file-checkbox');
                if (checkbox && checkbox.checked) {
                    item.style.backgroundColor = '#ffe6e6';
                    item.style.borderColor = '#dc3545';
                } else {
                    item.style.backgroundColor = '#f8f9fa';
                    item.style.borderColor = '#e9ecef';
                }
            });
        }
        
        function selectAllFiles() {
            const checkboxes = document.querySelectorAll('.file-checkbox');
            const selectAllBtn = document.querySelector('.select-all-btn');
            
            console.log('selectAllFiles: found', checkboxes.length, 'checkboxes');
            
            if (checkboxes.length === 0) return;
            
            const allChecked = Array.from(checkboxes).every(cb => cb.checked);
            console.log('All currently checked:', allChecked);
            
            checkboxes.forEach(checkbox => {
                checkbox.checked = !allChecked;
            });
            
            if (selectAllBtn) {
                selectAllBtn.textContent = allChecked ? 'Alle auswählen' : 'Alle abwählen';
            }
            
            checkDeleteButton();
        }
        
        function showSelectedFiles() {
            const files = document.getElementById('mediaFile').files;
            const selectedDiv = document.getElementById('selectedFile');
            const uploadButton = document.getElementById('uploadButton');
            
            if (files.length > 0) {
                let totalSize = 0;
                let fileList = '';
                let imageCount = 0;
                let videoCount = 0;
                
                for (let i = 0; i < files.length; i++) {
                    const file = files[i];
                    const size = file.size / 1024 / 1024;
                    totalSize += size;
                    
                    if (file.type.startsWith('image/')) {
                        imageCount++;
                    } else {
                        videoCount++;
                    }
                    
                    fileList += `<div style="margin:5px 0; padding:8px; background:white; border-radius:4px; font-size:0.9rem;">
                        📎 ${file.name} (${size.toFixed(1)} MB)
                    </div>`;
                }
                
                const summary = `${files.length} Datei(en) ausgewählt`;
                const types = [];
                if (imageCount > 0) types.push(`${imageCount} Bild(er)`);
                if (videoCount > 0) types.push(`${videoCount} Video(s)`);
                const typeText = types.length > 0 ? ` - ${types.join(', ')}` : '';
                
                selectedDiv.innerHTML = `
                    <div style="font-weight:600; margin-bottom:10px;">
                        📎 ${summary}${typeText} (${totalSize.toFixed(1)} MB gesamt)
                    </div>
                    ${fileList}
                `;
                selectedDiv.style.display = 'block';
                
                uploadButton.disabled = false;
                uploadButton.textContent = `📤 ${files.length} Datei(en) hochladen`;
            }
        }
        
        function confirmDelete() {
            const checkboxes = document.querySelectorAll('.file-checkbox:checked');
            const count = checkboxes.length;
            
            console.log('confirmDelete called with', count, 'files selected');
            
            if (count === 0) {
                alert('Keine Dateien ausgewählt.');
                return;
            }
            
            const fileNames = Array.from(checkboxes).map(cb => {
                const mediaItem = cb.closest('.media-item');
                return mediaItem.querySelector('.media-filename').textContent;
            });
            console.log('Files to delete:', fileNames);
            showDeleteModal(count, fileNames);
        }
        
        function showDeleteModal(count, fileNames) {
            // Create modal HTML
            const modalHtml = `
                <div class="modal-overlay" id="deleteModal">
                    <div class="modal">
                        <h3>🗑️ Dateien löschen</h3>
                        <p><strong>${count} Datei(en) wirklich löschen?</strong></p>
                        <div class="file-list">
                            ${fileNames.map(name => `• ${name}`).join('<br>')}
                        </div>
                        <p style="color:#dc3545; font-size:0.9rem;">
                            ⚠️ Diese Aktion kann nicht rückgängig gemacht werden.
                        </p>
                        <div class="modal-buttons">
                            <button class="modal-btn btn-cancel" onclick="hideDeleteModal()">Abbrechen</button>
                            <button class="modal-btn btn-confirm" onclick="performDelete()">Löschen</button>
                        </div>
                    </div>
                </div>
            `;
            
            // Add to page
            document.body.insertAdjacentHTML('beforeend', modalHtml);
            
            // Show with animation
            setTimeout(() => {
                document.getElementById('deleteModal').classList.add('show');
            }, 10);
        }
        
        function hideDeleteModal() {
            const modal = document.getElementById('deleteModal');
            modal.classList.remove('show');
            setTimeout(() => {
                modal.remove();
            }, 300);
        }
        
        function performDelete() {
            console.log('performDelete called');
            
            // Hide modal first
            hideDeleteModal();
            
            // Get selected files (now using media IDs)
            const checkboxes = document.querySelectorAll('.file-checkbox:checked');
            const selectedFiles = Array.from(checkboxes).map(cb => cb.value);
            
            console.log('Media IDs to delete via Ajax:', selectedFiles);
            
            // Create FormData manually
            const formData = new FormData();
            formData.append('bulk_delete', '1');
            
            // Add each selected file ID
            selectedFiles.forEach(mediaId => {
                formData.append('selected_files[]', mediaId);
            });
            
            // Show loading state
            const deleteButton = document.getElementById('deleteButton');
            const originalText = deleteButton.innerHTML;
            deleteButton.innerHTML = '⏳ Lösche...';
            deleteButton.disabled = true;
            
            console.log('Sending Ajax request...');
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => {
                console.log('Ajax response received:', response.status);
                return response.text();
            })
            .then(html => {
                console.log('Delete successful, reloading page...');
                // Reload page to show results
                window.location.reload();
            })
            .catch(error => {
                console.error('Delete error:', error);
                deleteButton.innerHTML = originalText;
                deleteButton.disabled = false;
                alert('Fehler beim Löschen der Dateien: ' + error.message);
            });
        }
    </script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 1rem;
        }
        
        .container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
            max-width: 800px;
            margin: 0 auto;
            overflow: hidden;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 2rem;
            text-align: center;
            position: relative;
        }
        
        .logout-btn {
            position: absolute;
            top: 1rem;
            right: 1rem;
            background: rgba(255,255,255,0.2);
            color: white;
            padding: 0.5rem 1rem;
            text-decoration: none;
            border-radius: 6px;
            font-size: 0.9rem;
        }
        
        .content {
            padding: 2rem;
        }
        
        .error {
            background: #fee;
            color: #c33;
            padding: 1rem;
            border-radius: 6px;
            margin-bottom: 1rem;
            text-align: center;
            border: 1px solid #fcc;
        }
        
        .success {
            background: #d4edda;
            color: #155724;
            padding: 1rem;
            border-radius: 6px;
            margin-bottom: 1rem;
            text-align: center;
            border: 1px solid #c3e6cb;
        }
        
        .upload-box {
            background: #f8f9fa;
            border: 2px dashed #667eea;
            border-radius: 8px;
            padding: 2rem;
            text-align: center;
            margin: 1rem 0;
            cursor: pointer;
        }
        
        .upload-box:hover {
            border-color: #5a67d8;
            background: #f0f4ff;
        }
        
        .upload-btn {
            background: #28a745;
            color: white;
            padding: 12px 24px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            margin-top: 1rem;
        }
        
        .upload-btn:hover {
            background: #218838;
        }
        
        .upload-btn:disabled {
            background: #ccc;
        }
        
        .file-input {
            display: none;
        }
        
        /* Media Display Styles */
        .media-section {
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 1px solid #eee;
        }
        
        .media-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 1rem;
            margin-top: 1rem;
        }
        
        .media-item {
            background: #f8f9fa;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            padding: 1rem;
            text-align: center;
            position: relative;
        }
        
        .media-preview {
            width: 100%;
            height: 120px;
            background: #fff;
            border-radius: 6px;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        
        .media-preview img {
            max-width: 100%;
            max-height: 100%;
            object-fit: cover;
        }
        
        .media-preview .file-icon {
            font-size: 2rem;
            color: #666;
        }
        
        .media-filename {
            font-size: 0.9rem;
            font-weight: 600;
            color: #333;
            margin-bottom: 0.3rem;
            word-break: break-word;
        }
        
        .media-info {
            font-size: 0.8rem;
            color: #666;
            line-height: 1.3;
        }
        
        .media-status {
            margin-top: 0.5rem;
            padding: 0.3rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        /* Custom Modal Dialog */
        .modal-overlay {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            opacity: 0;
            visibility: hidden;
            transition: all 0.3s ease;
        }
        
        .modal-overlay.show {
            opacity: 1;
            visibility: visible;
        }
        
        .modal {
            background: white;
            border-radius: 12px;
            padding: 2rem;
            max-width: 400px;
            width: 90%;
            box-shadow: 0 20px 40px rgba(0,0,0,0.3);
            transform: scale(0.8);
            transition: transform 0.3s ease;
        }
        
        .modal-overlay.show .modal {
            transform: scale(1);
        }
        
        .modal h3 {
            color: #333;
            margin-bottom: 1rem;
            text-align: center;
        }
        
        .modal p {
            color: #666;
            margin-bottom: 1rem;
            line-height: 1.5;
        }
        
        .file-list {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            max-height: 150px;
            overflow-y: auto;
            font-family: monospace;
            font-size: 0.9rem;
            color: #333;
        }
        
        .modal-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 1.5rem;
        }
        
        .modal-btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            min-width: 100px;
        }
        
        .btn-confirm {
            background: #dc3545;
            color: white;
        }
        
        .btn-cancel {
            background: #6c757d;
            color: white;
        }
        
        /* Bulk Delete Styles */
        .bulk-controls {
            background: #f8f9fa;
            padding: 1rem;
            border-radius: 6px;
            margin: 1rem 0;
            display: block;
        }
        
        .bulk-btn {
            background: #dc3545;
            color: white;
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        .bulk-btn:hover {
            background: #c82333;
        }
        
        .bulk-btn:disabled {
            background: #ccc;
            cursor: not-allowed;
        }
        
        .select-all-btn {
            background: #6c757d;
            color: white;
            padding: 6px 12px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
            margin-right: 10px;
        }
        
        .file-checkbox {
            position: absolute;
            top: 8px;
            left: 8px;
            width: 18px;
            height: 18px;
            cursor: pointer;
        }
        
        @media (max-width: 480px) {
            .container {
                margin: 0;
                border-radius: 0;
                min-height: 100vh;
            }
            
            .header {
                padding: 1.5rem 1rem;
            }
            
            .logout-btn {
                position: static;
                margin-top: 1rem;
            }
            
            .content {
                padding: 1rem;
            }
            
            .media-grid {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <a href="index.php?logout=1" class="logout-btn">Abmelden</a>
            <h1><?= htmlspecialchars($userInfo['business_name'] ?? 'Dashboard') ?></h1>
            <p>Willkommen, <?= htmlspecialchars($_SESSION['username']) ?>!</p>
        </div>
        
        <!-- Content -->
        <div class="content">
            <!-- Messages -->
            <?php if ($success): ?>
                <div class="success"><?= htmlspecialchars($success) ?></div>
            <?php endif; ?>
            
            <?php if ($error): ?>
                <div class="error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <!-- Upload Section -->
            <h3>📸 Medien hochladen</h3>
            <p style="color:#666; margin-bottom:1rem;">Lade Bilder und Videos für deinen Digital Signage Player hoch. Du kannst mehrere Dateien gleichzeitig auswählen.</p>
            
            <form method="POST" enctype="multipart/form-data" id="uploadForm">
                <div class="upload-box" onclick="document.getElementById('mediaFile').click()">
                    <div style="font-size:1.2rem; color:#667eea; font-weight:600; margin-bottom:0.5rem;">
                        📱 Datei(en) auswählen
                    </div>
                    <div style="color:#666; font-size:0.9rem;">
                        JPEG, PNG, GIF, MP4, WebM<br>
                        Maximum: 100MB pro Datei<br>
                        <strong>Mehrere Dateien gleichzeitig möglich!</strong>
                    </div>
                </div>
                
                <input type="file" id="mediaFile" name="media[]" class="file-input" 
                       accept="image/*,video/*" multiple onchange="showSelectedFiles()">
                
                <div id="selectedFile" style="display:none; margin:1rem 0; padding:10px; background:#e7f3ff; border-radius:6px;"></div>
                
                <!-- Upload Progress Bar -->
                <div id="uploadProgress" style="display:none; margin:1rem 0;">
                    <div style="background:#e9ecef; border-radius:6px; height:20px; overflow:hidden;">
                        <div id="progressBar" style="background:#28a745; height:100%; width:0%; transition:width 0.3s; display:flex; align-items:center; justify-content:center; color:white; font-size:12px; font-weight:600;"></div>
                    </div>
                    <div id="progressText" style="text-align:center; margin-top:5px; font-size:0.9rem; color:#666;"></div>
                </div>
                
                <button type="submit" name="upload" class="upload-btn" id="uploadButton" disabled>
                    📤 Datei hochladen
                </button>
            </form>
            
            <!-- Media Section -->
            <div class="media-section">
                <h3>📁 Deine hochgeladenen Dateien (<?= count($uploadedFiles) ?>)</h3>
                
                <?php if (empty($uploadedFiles)): ?>
                    <p style="text-align:center; color:#666; padding:2rem; background:#f8f9fa; border-radius:8px; margin-top:1rem;">
                        Noch keine Dateien hochgeladen.<br>
                        <strong>Lade deine ersten Bilder oder Videos hoch!</strong>
                    </p>
                <?php else: ?>
                    <!-- Bulk Controls -->
                    <div id="bulkControls" class="bulk-controls">
                        <form method="POST" id="bulkDeleteForm">
                            <button type="button" class="select-all-btn" onclick="selectAllFiles()">Alle auswählen</button>
                            <button type="button" class="bulk-btn" id="deleteButton" onclick="confirmDelete()" disabled>
                                <span id="deleteCount">0</span> Datei(en) löschen
                            </button>
                        </form>
                    </div>
                    
                    <div class="media-grid">
                        <?php foreach ($uploadedFiles as $file): ?>
                            <div class="media-item" id="item_<?= $file['id'] ?>">
                                <input type="checkbox" class="file-checkbox" 
                                       name="selected_files[]" 
                                       value="<?= $file['id'] ?>"
                                       form="bulkDeleteForm"
                                       onchange="checkDeleteButton()"
                                       onclick="checkDeleteButton()">
                                
                                <div class="media-preview">
                                    <?php if ($file['file_type'] === 'image'): ?>
                                        <img src="uploads/<?= htmlspecialchars($file['stored_filename']) ?>" alt="<?= htmlspecialchars($file['display_name']) ?>">
                                    <?php else: ?>
                                        <div class="file-icon">🎥</div>
                                    <?php endif; ?>
                                </div>
                                
                                <div class="media-filename"><?= htmlspecialchars($file['display_name']) ?></div>
                                
                                <div class="media-info">
                                    <?= ucfirst($file['file_type']) ?> • <?= round($file['file_size'] / 1024 / 1024, 1) ?> MB<br>
                                    <?= date('d.m.Y H:i', strtotime($file['upload_date'])) ?><br>
                                    <small>Dauer: <?= $file['display_duration'] ?>s</small>
                                </div>
                                
                                <div class="media-status <?= $file['is_active'] ? 'status-active' : 'status-inactive' ?>">
                                    <?= $file['is_active'] ? '✅ Aktiv' : '⏸️ Inaktiv' ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Info -->
            <div style="background:#f8f9fa; padding:1.5rem; border-radius:8px; margin-top:2rem;">
                <h3>ℹ️ Account Info</h3>
                <p><strong>User ID:</strong> <?= $_SESSION['user_id'] ?></p>
                <p><strong>Username:</strong> <?= htmlspecialchars($_SESSION['username']) ?></p>
                <p><strong>Business:</strong> <?= htmlspecialchars($userInfo['business_name'] ?? 'Nicht gesetzt') ?></p>
                <p><strong>Dateien gesamt:</strong> <?= count($uploadedFiles) ?></p>
            </div>
            
            <div style="background:#fff3cd; color:#856404; padding:1rem; border-radius:6px; margin-top:1rem;">
                <p><strong>Coming Soon:</strong> Player-Link, Sortierung, Aktivieren/Deaktivieren</p>
            </div>
        </div>
    </div>
    
    <script>
        // Upload mit Progress Bar (Multi-File)
        document.getElementById('uploadForm').addEventListener('submit', function(e) {
            const files = document.getElementById('mediaFile').files;
            const uploadButton = document.getElementById('uploadButton');
            const progressDiv = document.getElementById('uploadProgress');
            const progressBar = document.getElementById('progressBar');
            const progressText = document.getElementById('progressText');
            
            if (files.length > 0) {
                // Progress anzeigen
                progressDiv.style.display = 'block';
                uploadButton.style.display = 'none';
                
                // Gesamtgröße berechnen
                let totalSize = 0;
                for (let i = 0; i < files.length; i++) {
                    totalSize += files[i].size;
                }
                totalSize = totalSize / 1024 / 1024; // MB
                
                // Upload-Zeit schätzen (basierend auf Gesamtgröße)
                const uploadTime = Math.max(3, Math.min(45, totalSize / 2)); // 3-45 Sekunden
                const increment = 100 / (uploadTime * 10); // 100ms Intervalle
                
                let progress = 0;
                progressText.textContent = `Uploading ${files.length} Datei(en)... 0%`;
                
                const progressInterval = setInterval(function() {
                    progress += increment;
                    
                    if (progress >= 95) {
                        progress = 95; // Bei 95% stoppen bis Server-Response
                        clearInterval(progressInterval);
                        progressText.textContent = `${files.length} Datei(en) werden verarbeitet...`;
                    }
                    
                    progressBar.style.width = progress + '%';
                    progressBar.textContent = Math.round(progress) + '%';
                    
                    if (progress < 95) {
                        progressText.textContent = `Uploading ${files.length} Datei(en)... ${Math.round(progress)}%`;
                    }
                }, 100);
                
                // Nach Form-Submit zu 100% setzen
                setTimeout(function() {
                    progressBar.style.width = '100%';
                    progressBar.textContent = '100%';
                    progressText.textContent = `${files.length} Datei(en) erfolgreich hochgeladen!`;
                }, uploadTime * 1000);
            }
        });
    </script>
</body>
</html>