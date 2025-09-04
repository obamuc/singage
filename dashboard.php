<?php
/**
 * Pablogate Multi-Playlist Dashboard - Korrigierte Version
 * Integration mit neuer Playlist-Architektur
 */

session_start();
header('Content-Type: text/html; charset=utf-8');

// Include modules
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/media_functions.php';
require_once 'includes/playlist_functions.php';

// Check authentication
requireLogin();

$error = '';
$success = '';

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    switch ($_POST['action']) {
        case 'create_playlist':
            $name = trim($_POST['name'] ?? '');
            $description = trim($_POST['description'] ?? '');
            if ($name) {
                $playlistId = createPlaylist(getCurrentUserId(), $name, $description);
                if ($playlistId) {
                    echo json_encode(['success' => true, 'playlist_id' => $playlistId]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Fehler beim Erstellen der Playlist']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Name erforderlich']);
            }
            exit;
            
        case 'create_device':
            $deviceName = trim($_POST['device_name'] ?? '');
            if ($deviceName) {
                $device = createDevice(getCurrentUserId(), $deviceName);
                if ($device) {
                    echo json_encode(['success' => true, 'token' => $device['token'], 'device_id' => $device['device_id']]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Fehler beim Erstellen des Devices']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Device-Name erforderlich']);
            }
            exit;
            
        case 'change_device_playlist':
            $deviceId = (int)($_POST['device_id'] ?? 0);
            $playlistId = (int)($_POST['playlist_id'] ?? 0);
            if (changeDevicePlaylist($deviceId, $playlistId, getCurrentUserId())) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Fehler beim Zuweisen der Playlist']);
            }
            exit;
            
        case 'device_command':
            $deviceId = (int)($_POST['device_id'] ?? 0);
            $command = $_POST['command'] ?? '';
            if (sendDeviceCommand($deviceId, $command, getCurrentUserId())) {
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Fehler beim Senden des Befehls']);
            }
            exit;
    }
    
    echo json_encode(['success' => false, 'message' => 'Unbekannte Aktion']);
    exit;
}

// Load data
$userInfo = getUserInfo(getCurrentUserId());
$playlists = getUserPlaylists(getCurrentUserId());
$devices = getUserDevices(getCurrentUserId());
$deviceStatus = getDeviceStatusSummary(getCurrentUserId());

if (!$userInfo) {
    $error = 'Fehler beim Laden der User-Daten';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Control Center - Pablogate</title>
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
            max-width: 1200px;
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
        
        .error, .success {
            padding: 1rem;
            border-radius: 6px;
            margin-bottom: 1rem;
            text-align: center;
        }
        
        .error {
            background: #fee;
            color: #c33;
            border: 1px solid #fcc;
        }
        
        .success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        
        .stats-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 8px;
            text-align: center;
            border: 1px solid #e9ecef;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 600;
            color: #667eea;
        }
        
        .stat-label {
            color: #666;
            font-size: 0.9rem;
            margin-top: 0.5rem;
        }
        
        .control-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(400px, 1fr));
            gap: 2rem;
        }
        
        .section {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 1.5rem;
            border: 1px solid #e9ecef;
        }
        
        .section h3 {
            margin-bottom: 1rem;
            color: #333;
            font-size: 1.2rem;
        }
        
        .item-card {
            background: white;
            border: 1px solid #e9ecef;
            border-radius: 6px;
            padding: 1rem;
            margin-bottom: 1rem;
        }
        
        .item-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 0.5rem;
        }
        
        .item-title {
            font-weight: 600;
            color: #333;
        }
        
        .status-badge {
            padding: 0.25rem 0.5rem;
            border-radius: 4px;
            font-size: 0.8rem;
            font-weight: 600;
        }
        
        .status-live {
            background: #d4edda;
            color: #155724;
        }
        
        .status-stopped {
            background: #f8d7da;
            color: #721c24;
        }
        
        .status-online {
            background: #d1ecf1;
            color: #0c5460;
        }
        
        .status-offline {
            background: #f8d7da;
            color: #721c24;
        }
        
        .item-info {
            font-size: 0.9rem;
            color: #666;
            line-height: 1.4;
            margin-bottom: 1rem;
        }
        
        .item-actions {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 0.4rem 0.8rem;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 0.85rem;
            text-decoration: none;
            display: inline-block;
        }
        
        .btn-primary {
            background: #667eea;
            color: white;
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-warning {
            background: #ffc107;
            color: #212529;
        }
        
        .add-button {
            background: #28a745;
            color: white;
            padding: 1rem;
            text-align: center;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 600;
            border: 2px dashed transparent;
            transition: all 0.2s;
        }
        
        .add-button:hover {
            background: #218838;
            border-color: #1e7e34;
        }
        
        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .modal-content {
            background-color: white;
            margin: 15% auto;
            padding: 2rem;
            border-radius: 8px;
            width: 90%;
            max-width: 400px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
        }
        
        .modal-content h3 {
            margin-bottom: 1rem;
            color: #333;
        }
        
        .modal-content input {
            width: 100%;
            padding: 0.75rem;
            border: 1px solid #ddd;
            border-radius: 4px;
            margin-bottom: 1rem;
            font-size: 1rem;
        }
        
        .modal-content button {
            margin-right: 0.5rem;
        }
        
        .empty-state {
            text-align: center;
            color: #666;
            padding: 2rem;
            background: white;
            border-radius: 6px;
            border: 1px solid #e9ecef;
        }
        
        .empty-state strong {
            color: #333;
        }
        
        @media (max-width: 768px) {
            .control-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-summary {
                grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            }
            
            .header {
                padding: 1.5rem 1rem;
            }
            
            .logout-btn {
                position: static;
                margin-top: 1rem;
                display: inline-block;
            }
            
            .content {
                padding: 1rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Header -->
        <div class="header">
            <a href="index.php?logout=1" class="logout-btn">Abmelden</a>
            <h1><?= htmlspecialchars($userInfo['business_name'] ?? 'Control Center') ?></h1>
            <p>Willkommen, <?= htmlspecialchars(getCurrentUsername()) ?>!</p>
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
            
            <!-- Summary Stats -->
            <div class="stats-summary">
                <div class="stat-card">
                    <div class="stat-number"><?= count($playlists) ?></div>
                    <div class="stat-label">Playlists</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= $deviceStatus['online_devices'] ?> / <?= $deviceStatus['total_devices'] ?></div>
                    <div class="stat-label">Devices Online</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= $deviceStatus['active_devices'] ?></div>
                    <div class="stat-label">Aktive Player</div>
                </div>
            </div>
            
            <!-- Control Grid -->
            <div class="control-grid">
                <!-- Playlists Section -->
                <div class="section">
                    <h3>📋 Playlists</h3>
                    
                    <?php if (empty($playlists)): ?>
                        <div class="empty-state">
                            Noch keine Playlists erstellt.<br>
                            <strong>Erstellen Sie Ihre erste Playlist!</strong>
                        </div>
                    <?php else: ?>
                        <?php foreach ($playlists as $playlist): ?>
                            <div class="item-card">
                                <div class="item-header">
                                    <div class="item-title"><?= htmlspecialchars($playlist['name']) ?></div>
                                    <div class="status-badge <?= $playlist['device_count'] > 0 ? 'status-live' : 'status-stopped' ?>">
                                        <?= $playlist['device_count'] > 0 ? 'Live' : 'Gestoppt' ?>
                                    </div>
                                </div>
                                <div class="item-info">
                                    <?php if ($playlist['device_count'] > 0): ?>
                                        Live auf <?= $playlist['device_count'] ?> Device(s): <?= htmlspecialchars($playlist['device_names']) ?><br>
                                    <?php endif; ?>
                                    <?= $playlist['media_count'] ?> Medien<br>
                                    Erstellt: <?= date('d.m.Y H:i', strtotime($playlist['created_at'])) ?>
                                </div>
                                <div class="item-actions">
                                    <a href="playlist_dashboard.php?id=<?= $playlist['id'] ?>" class="btn btn-primary">Bearbeiten</a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    
                    <!-- Add Playlist -->
                    <div class="add-button" onclick="showModal('createPlaylistModal')">
                        + Neue Playlist
                    </div>
                </div>
                
                <!-- Devices Section -->
                <div class="section">
                    <h3>📺 Devices</h3>
                    
                    <?php if (empty($devices)): ?>
                        <div class="empty-state">
                            Noch keine Devices registriert.<br>
                            <strong>Registrieren Sie Ihr erstes Display!</strong>
                        </div>
                    <?php else: ?>
                        <?php foreach ($devices as $device): ?>
                            <div class="item-card">
                                <div class="item-header">
                                    <div class="item-title"><?= htmlspecialchars($device['device_name']) ?></div>
                                    <div class="status-badge <?= $device['status'] === 'online' ? 'status-online' : 'status-offline' ?>">
                                        <?= ucfirst($device['status']) ?>
                                    </div>
                                </div>
                                <div class="item-info">
                                    <?php if ($device['playlist_name']): ?>
                                        Aktuelle Playlist: <strong><?= htmlspecialchars($device['playlist_name']) ?></strong><br>
                                    <?php else: ?>
                                        Keine Playlist zugewiesen<br>
                                    <?php endif; ?>
                                    
                                    <?php if ($device['status'] === 'online' && $device['minutes_offline'] < 5): ?>
                                        Online
                                    <?php else: ?>
                                        Offline seit <?= $device['minutes_offline'] ?> Min
                                    <?php endif; ?>
                                </div>
                                <div class="item-actions">
                                    <select onchange="changeDevicePlaylist(<?= $device['id'] ?>, this.value)" class="btn btn-secondary">
                                        <option value="0">Keine Playlist</option>
                                        <?php foreach ($playlists as $playlist): ?>
                                            <option value="<?= $playlist['id'] ?>" <?= $device['current_playlist_id'] == $playlist['id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($playlist['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    
                                    <button class="btn btn-warning" onclick="sendDeviceCommand(<?= $device['id'] ?>, 'restart_player')">
                                        Neustart
                                    </button>
                                    
                                    <button class="btn btn-secondary" onclick="copyPlayerUrl('<?= $device['device_token'] ?>')">
                                        URL kopieren
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    
                    <!-- Add Device -->
                    <div class="add-button" onclick="showModal('createDeviceModal')">
                        + Neues Device
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Modals -->
    <div id="createPlaylistModal" class="modal">
        <div class="modal-content">
            <h3>Neue Playlist erstellen</h3>
            <form id="createPlaylistForm">
                <input type="text" name="name" placeholder="Playlist Name" required>
                <input type="text" name="description" placeholder="Beschreibung (optional)">
                <button type="submit" class="btn btn-primary">Erstellen</button>
                <button type="button" class="btn btn-secondary" onclick="hideModal('createPlaylistModal')">Abbrechen</button>
            </form>
        </div>
    </div>
    
    <div id="createDeviceModal" class="modal">
        <div class="modal-content">
            <h3>Neues Device registrieren</h3>
            <form id="createDeviceForm">
                <input type="text" name="device_name" placeholder="Device Name (z.B. Hauptraum-TV)" required>
                <button type="submit" class="btn btn-primary">Registrieren</button>
                <button type="button" class="btn btn-secondary" onclick="hideModal('createDeviceModal')">Abbrechen</button>
            </form>
        </div>
    </div>
    
    <script>
        // Modal functions
        function showModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }
        
        function hideModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }
        
        // Create playlist
        document.getElementById('createPlaylistForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData();
            formData.append('action', 'create_playlist');
            formData.append('name', e.target.name.value);
            formData.append('description', e.target.description.value);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Fehler: ' + data.message);
                }
            });
        });
        
        // Create device
        document.getElementById('createDeviceForm').addEventListener('submit', function(e) {
            e.preventDefault();
            
            const formData = new FormData();
            formData.append('action', 'create_device');
            formData.append('device_name', e.target.device_name.value);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Device erfolgreich erstellt!\nToken: ' + data.token);
                    window.location.reload();
                } else {
                    alert('Fehler: ' + data.message);
                }
            });
        });
        
        // Change device playlist
        function changeDevicePlaylist(deviceId, playlistId) {
            const formData = new FormData();
            formData.append('action', 'change_device_playlist');
            formData.append('device_id', deviceId);
            formData.append('playlist_id', playlistId);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Fehler: ' + data.message);
                }
            });
        }
        
        // Send device command
        function sendDeviceCommand(deviceId, command) {
            const formData = new FormData();
            formData.append('action', 'device_command');
            formData.append('device_id', deviceId);
            formData.append('command', command);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Befehl gesendet!');
                } else {
                    alert('Fehler: ' + data.message);
                }
            });
        }
        
        // Copy player URL
        function copyPlayerUrl(token) {
            const url = window.location.origin + window.