<?php
/**
 * Pablogage Playlist Dashboard - Multi-Playlist Version
 * Version 4.0 - Playlist-specific Media Management
 */

session_start();
header('Content-Type: text/html; charset=utf-8');

// Include modules
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/media_functions.php';
require_once 'includes/playlist_functions.php';
require_once 'includes/upload_handler.php';

// Check authentication
requireLogin();

$error = '';
$success = '';
$playlistId = (int)($_GET['id'] ?? 0);
$playlist = null;

// Validate playlist ownership
if ($playlistId) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM playlists WHERE id = :id AND user_id = :user_id");
        $stmt->bindParam(':id', $playlistId);
        $stmt->bindParam(':user_id', getCurrentUserId());
        $stmt->execute();
        $playlist = $stmt->fetch();
    } catch (Exception $e) {
        $error = 'Fehler beim Laden der Playlist: ' . $e->getMessage();
    }
}

if (!$playlist) {
    header('Location: dashboard.php');
    exit;
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'add_to_playlist':
            $mediaId = (int)($_POST['media_id'] ?? 0);
            if (addMediaToPlaylist($playlistId, $mediaId, getCurrentUserId())) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Fehler beim Hinzufügen']);
            }
            exit;
            
        case 'remove_from_playlist':
            $mediaId = (int)($_POST['media_id'] ?? 0);
            if (removeMediaFromPlaylist($playlistId, $mediaId, getCurrentUserId())) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Fehler beim Entfernen']);
            }
            exit;
            
        case 'toggle_media':
            $mediaId = (int)($_POST['media_id'] ?? 0);
            if (toggleMediaStatus(getCurrentUserId(), $mediaId)) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Fehler beim Ändern']);
            }
            exit;
            
        case 'update_duration':
            $mediaId = (int)($_POST['media_id'] ?? 0);
            $duration = (int)($_POST['duration'] ?? 0);
            if ($duration >= 5 && $duration <= 60) {
                if (updateMediaDuration(getCurrentUserId(), $mediaId, $duration)) {
                    echo json_encode(['success' => true]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Fehler beim Speichern']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Anzeigezeit muss zwischen 5 und 60 Sekunden liegen']);
            }
            exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion']);
    exit;
}

// Handle bulk delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_delete']) && isset($_POST['selected_files'])) {
    $result = bulkDeleteMedia(getCurrentUserId(), $_POST['selected_files']);
    
    if ($result['deleted'] > 0) {
        $success = $result['deleted'] . ' Datei(en) erfolgreich gelöscht.';
        if (!empty($result['errors'])) {
            $success .= ' Probleme bei: ' . implode(', ', $result['errors']);
        }
    } else {
        $error = 'Keine Dateien gelöscht. Probleme: ' . implode(', ', $result['errors']);
    }
    
    header('Location: ' . $_SERVER['PHP_SELF'] . '?id=' . $playlistId);
    exit;
}

// Handle file upload
handleFileUpload();

// Load data
$userInfo = getUserInfo(getCurrentUserId());
$playlistMedia = getPlaylistMedia($playlistId, getCurrentUserId());
$availableMedia = getUserMedia(getCurrentUserId());

// Filter out already added media
$availableMedia = array_filter($availableMedia, function($media) use ($playlistMedia) {
    foreach ($playlistMedia as $playlistItem) {
        if ($playlistItem['id'] == $media['id']) {
            return false;
        }
    }
    return true;
});

if (!$userInfo) {
    $error = 'Fehler beim Laden der User-Daten';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Playlist: <?= htmlspecialchars($playlist['name']) ?> - Pablogate</title>
    <link rel="stylesheet" href="assets/css/dashboard.css">
    <style>
        .playlist-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1.5rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .playlist-info h2 {
            margin: 0;
            font-size: 1.5rem;
        }
        
        .playlist-stats {
            text-align: right;
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .section-toggle {
            background: #f8f9fa;
            border: none;
            border-radius: 8px;
            padding: 1rem;
            cursor: pointer;
            width: 100%;
            text-align: left;
            font-weight: 600;
            font-size: 1.1rem;
            color: #333;
            margin-bottom: 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .section-toggle:hover {
            background: #e9ecef;
        }
        
        .section-content {
            display: block;
        }
        
        .section-content.collapsed {
            display: none;
        }
        
        .add-media-btn {
            background: #28a745;
            color: white;
            border: none;
            padding: 0.3rem 0.6rem;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
        }
        
        .remove-media-btn {
            background: #dc3545;
            color: white;
            border: none;
            padding: 0.3rem 0.6rem;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.8rem;
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <a href="dashboard.php" class="logout-btn">← Zurück</a>
            <h1><?= htmlspecialchars($userInfo['business_name'] ?? 'Playlist Editor') ?></h1>
            <p>Bearbeite deine Playlist</p>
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
            
            <!-- Playlist Header -->
            <div class="playlist-header">
                <div class="playlist-info">
                    <h2><?= htmlspecialchars($playlist['name']) ?></h2>
                    <p>Erstellt am <?= date('d.m.Y H:i', strtotime($playlist['created_at'])) ?></p>
                </div>
                <div class="playlist-stats">
                    <div><?= count($playlistMedia) ?>/10 Medien</div>
                    <div>Aktualisiert: <?= date('d.m.Y H:i', strtotime($playlist['updated_at'])) ?></div>
                </div>
            </div>
            
            <!-- Upload Section -->
            <button class="section-toggle" onclick="toggleSection('uploadSection')">
                📸 Neue Medien hochladen
                <span id="uploadToggle">▼</span>
            </button>
            
            <div id="uploadSection" class="section-content">
                <p style="color:#666; margin-bottom:1rem;">Lade Bilder und Videos für deine Playlist hoch. Du kannst mehrere Dateien gleichzeitig auswählen.</p>
                
                <form method="POST" enctype="multipart/form-data" id="uploadForm">
                    <div class="upload-box" onclick="document.getElementById('mediaFile').click()">
                        <div style="font-size:1.2rem; color:#667eea; font-weight:600; margin-bottom:0.5rem;">
                            📱 Datei(en) auswählen
                        </div>
                        <div style="color:#666; font-size:0.9rem;">
                            JPEG, PNG, GIF, MP4, WebM<br>
                            Maximum: 50MB pro Datei<br>
                            <strong>Mehrere Dateien gleichzeitig möglich!</strong>
                        </div>
                    </div>
                    
                    <input type="file" id="mediaFile" name="media[]" 
                           accept="image/*,video/*" multiple onchange="showSelectedFiles()"
                           style="display:none;">
                    
                    <div id="selectedFile" style="display:none; margin:1rem 0; padding:10px; background:#e7f3ff; border-radius:6px;"></div>
                    
                    <div id="uploadProgress" style="display:none; margin:1rem 0;">
                        <div style="background:#e9ecef; border-radius:6px; height:20px; overflow:hidden;">
                            <div id="progressBar" style="background:#28a745; height:100%; width:0%; transition:width 0.3s; display:flex; align-items:center; justify-content:center; color:white; font-size:12px; font-weight:600;"></div>
                        </div>
                        <div id="progressText" style="text-align:center; margin-top:5px; font-size:0.9rem; color:#666;"></div>
                    </div>
                </form>
            </div>
            
            <!-- Current Playlist -->
            <button class="section-toggle" onclick="toggleSection('playlistSection')">
                🎵 Aktuelle Playlist (<?= count($playlistMedia) ?>)
                <span id="playlistToggle">▼</span>
            </button>
            
            <div id="playlistSection" class="section-content">
                <?php if (empty($playlistMedia)): ?>
                    <p style="text-align:center; color:#666; padding:2rem; background:#f8f9fa; border-radius:8px;">
                        Noch keine Medien in dieser Playlist.<br>
                        <strong>Fügen Sie Medien aus Ihrer Medienbibliothek hinzu!</strong>
                    </p>
                <?php else: ?>
                    <div class="media-grid">
                        <?php foreach ($playlistMedia as $file): ?>
                            <div class="media-item" id="item_<?= $file['id'] ?>">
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
                                    
                                    <div class="duration-control">
                                        <label style="font-size:0.75rem; color:#666;">Anzeigezeit:</label>
                                        <input type="number" class="duration-input" 
                                               value="<?= $file['display_duration'] ?>"
                                               min="5" max="60" 
                                               data-media-id="<?= $file['id'] ?>"
                                               onchange="updateDuration(<?= $file['id'] ?>, this.value)"> Sek.
                                    </div>
                                </div>
                                
                                <div class="media-status">
                                    <button class="toggle-btn <?= $file['is_active'] ? 'toggle-active' : 'toggle-inactive' ?>"
                                            onclick="toggleMedia(<?= $file['id'] ?>)"
                                            data-media-id="<?= $file['id'] ?>">
                                        <?= $file['is_active'] ? '✅ Aktiv' : '⏸️ Inaktiv' ?>
                                    </button>
                                    <button class="remove-media-btn" onclick="removeFromPlaylist(<?= $file['id'] ?>)">
                                        Entfernen
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            
            <!-- Available Media -->
            <button class="section-toggle" onclick="toggleSection('mediaSection')">
                📁 Verfügbare Medien (<?= count($availableMedia) ?>)
                <span id="mediaToggle">▲</span>
            </button>
            
            <div id="mediaSection" class="section-content collapsed">
                <?php if (empty($availableMedia)): ?>
                    <p style="text-align:center; color:#666; padding:2rem; background:#f8f9fa; border-radius:8px;">
                        Alle verfügbaren Medien sind bereits in der Playlist.<br>
                        <strong>Laden Sie neue Medien hoch um sie hinzuzufügen!</strong>
                    </p>
                <?php else: ?>
                    <!-- Bulk Controls für Available Media -->
                    <div class="bulk-controls">
                        <form method="POST" id="bulkDeleteForm">
                            <button type="button" class="select-all-btn" onclick="selectAllFiles()">Alle auswählen</button>
                            <button type="button" class="bulk-btn" id="deleteButton" onclick="confirmDelete()" disabled>
                                <span id="deleteCount">0</span> Datei(en) löschen
                            </button>
                        </form>
                    </div>
                    
                    <div class="media-grid">
                        <?php foreach ($availableMedia as $file): ?>
                            <div class="media-item" id="available_<?= $file['id'] ?>">
                                <!-- Checkbox für Delete-Funktion -->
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
                                    <?= date('d.m.Y H:i', strtotime($file['upload_date'])) ?>
                                </div>
                                
                                <div class="media-status">
                                    <button class="add-media-btn" onclick="addToPlaylist(<?= $file['id'] ?>)">
                                        + Zur Playlist
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="assets/js/dashboard.js"></script>
    <script>
        // Playlist-specific functions
        function toggleSection(sectionId) {
            const section = document.getElementById(sectionId);
            const toggle = document.getElementById(sectionId.replace('Section', 'Toggle'));
            
            if (section.classList.contains('collapsed')) {
                section.classList.remove('collapsed');
                toggle.textContent = '▼';
            } else {
                section.classList.add('collapsed');
                toggle.textContent = '▲';
            }
        }
        
        function addToPlaylist(mediaId) {
            ajaxPost('add_to_playlist', {media_id: mediaId}, function(response) {
                if (response.success) {
                    window.location.reload();
                } else {
                    alert('Fehler: ' + response.message);
                }
            });
        }
        
        function removeFromPlaylist(mediaId) {
            if (confirm('Medium aus Playlist entfernen?')) {
                ajaxPost('remove_from_playlist', {media_id: mediaId}, function(response) {
                    if (response.success) {
                        window.location.reload();
                    } else {
                        alert('Fehler: ' + response.message);
                    }
                });
            }
        }
        
        function ajaxPost(action, data, callback) {
            const formData = new FormData();
            formData.append('action', action);
            
            for (let key in data) {
                formData.append(key, data[key]);
            }
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(callback)
            .catch(error => {
                console.error('AJAX Error:', error);
                alert('Netzwerkfehler aufgetreten');
            });
        }
    </script>
</body>
</html>