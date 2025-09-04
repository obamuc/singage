<?php
/**
 * Pablogate Digital Signage Player
 * Version 2.0 - Playlist-basiert
 */

header('Content-Type: text/html; charset=utf-8');

require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/media_functions.php';
require_once 'includes/playlist_functions.php';
require_once 'includes/functions.php';

$error = '';
$media = [];
$userId = null;
$deviceInfo = null;
$playlistInfo = null;

// Token-Validierung
if (!isset($_GET['token']) || empty($_GET['token'])) {
    $error = 'Kein Player-Token angegeben';
} else {
    $token = $_GET['token'];
    
    try {
        $db = getDB();
        
        // Device-Info mit Playlist laden
        $stmt = $db->prepare("
            SELECT 
                ud.user_id, 
                ud.device_name, 
                ud.current_playlist_id,
                ud.last_seen,
                p.name as playlist_name,
                p.description as playlist_description
            FROM user_devices ud
            LEFT JOIN playlists p ON ud.current_playlist_id = p.id
            WHERE ud.device_token = :token AND ud.is_active = 1
        ");
        $stmt->bindParam(':token', $token);
        $stmt->execute();
        $device = $stmt->fetch();
        
        if ($device) {
            $userId = $device['user_id'];
            $deviceInfo = $device;
            
            // Device als online markieren
            updateDeviceOnlineStatus($token);
            
            // Playlist-Media laden falls Playlist zugewiesen
            if ($device['current_playlist_id']) {
                $media = getPlaylistMedia($device['current_playlist_id'], $userId);
                $playlistInfo = [
                    'id' => $device['current_playlist_id'],
                    'name' => $device['playlist_name'],
                    'description' => $device['playlist_description']
                ];
            } else {
                // Fallback: Alle aktiven Medien des Users
                $stmt = $db->prepare("
                    SELECT 
                        display_name, 
                        stored_filename, 
                        file_type, 
                        mime_type,
                        display_duration, 
                        upload_date
                    FROM media 
                    WHERE user_id = :user_id AND is_active = 1 
                    ORDER BY sort_order ASC, upload_date ASC
                    LIMIT 20
                ");
                $stmt->bindParam(':user_id', $userId);
                $stmt->execute();
                $media = $stmt->fetchAll();
            }
            
            // Logging
            logActivity($userId, 'player_access', [
                'device_name' => $device['device_name'],
                'playlist_id' => $device['current_playlist_id'],
                'media_count' => count($media)
            ]);
            
        } else {
            $error = 'Ungültiger oder inaktiver Player-Token';
        }
        
    } catch (Exception $e) {
        $error = 'Fehler beim Laden der Player-Daten: ' . $e->getMessage();
        error_log("Player error: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pablogate Player</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        html, body {
            height: 100%;
            overflow: hidden;
            background: #000;
            font-family: Arial, sans-serif;
        }
        
        .player-container {
            position: relative;
            width: 100vw;
            height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #000;
        }
        
        .media-item {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.5s ease-in-out;
        }
        
        .media-item.active {
            opacity: 1;
        }
        
        .media-item img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .media-item video {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        
        .error-screen {
            color: white;
            text-align: center;
            padding: 2rem;
        }
        
        .error-screen h1 {
            font-size: 3rem;
            margin-bottom: 1rem;
            color: #dc3545;
        }
        
        .error-screen p {
            font-size: 1.5rem;
            line-height: 1.5;
        }
        
        .fallback-screen {
            color: white;
            text-align: center;
            padding: 2rem;
        }
        
        .fallback-screen h1 {
            font-size: 4rem;
            margin-bottom: 1rem;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .fallback-screen p {
            font-size: 1.8rem;
            color: #ccc;
        }
        
        .player-info {
            position: fixed;
            bottom: 10px;
            right: 10px;
            background: rgba(0,0,0,0.7);
            color: white;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.8rem;
            z-index: 1000;
        }
        
        .loading-screen {
            color: white;
            text-align: center;
            padding: 2rem;
        }
        
        .loading-dots::after {
            content: '';
            animation: dots 2s infinite;
        }
        
        @keyframes dots {
            0% { content: ''; }
            33% { content: '.'; }
            66% { content: '..'; }
            100% { content: '...'; }
        }
        
        /* Vollbild-Optimierung */
        video::-webkit-media-controls {
            display: none;
        }
        
        video::-moz-media-controls {
            display: none;
        }
    </style>
</head>
<body>
    <div class="player-container" id="playerContainer">
        <?php if ($error): ?>
            <!-- Error Screen -->
            <div class="error-screen">
                <h1>⚠️</h1>
                <p><?= htmlspecialchars($error) ?></p>
                <p style="margin-top:1rem; font-size:1rem; color:#666;">
                    Kontaktieren Sie den Administrator
                </p>
            </div>
            
        <?php elseif (empty($media)): ?>
            <!-- Fallback Screen - Keine aktiven Medien -->
            <div class="fallback-screen">
                <h1>Pablogate</h1>
                <p>Keine aktiven Medien verfügbar</p>
                <p style="font-size:1.2rem; margin-top:1rem;">
                    Laden Sie Inhalte in Ihr Dashboard hoch
                </p>
            </div>
            
        <?php else: ?>
            <!-- Loading Screen -->
            <div class="loading-screen" id="loadingScreen">
                <h2>Player wird geladen<span class="loading-dots"></span></h2>
                <p><?= count($media) ?> Medien gefunden</p>
            </div>
            
            <!-- Media Items -->
            <?php foreach ($media as $index => $item): ?>
                <div class="media-item" id="media-<?= $index ?>" data-duration="<?= $item['display_duration'] ?>">
                    <?php if ($item['file_type'] === 'image'): ?>
                        <img src="uploads/<?= htmlspecialchars($item['stored_filename']) ?>" 
                             alt="<?= htmlspecialchars($item['display_name']) ?>"
                             onload="handleMediaLoad(<?= $index ?>)">
                    <?php else: ?>
                        <video muted autoplay 
                               oncanplaythrough="handleMediaLoad(<?= $index ?>)"
                               onended="nextMedia()">
                            <source src="uploads/<?= htmlspecialchars($item['stored_filename']) ?>" 
                                    type="<?= htmlspecialchars($item['mime_type']) ?>">
                        </video>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <?php if (!$error && !empty($media)): ?>
        <!-- Player Info (kann später entfernt werden) -->
        <div class="player-info" id="playerInfo">
            <span id="currentMedia">1</span> / <?= count($media) ?> | 
            <span id="timeRemaining">0</span>s
        </div>
        
        <script>
            // Player-Konfiguration
            const mediaItems = <?= json_encode(array_values($media)) ?>;
            const deviceInfo = <?= json_encode($deviceInfo) ?>;
            const playlistInfo = <?= json_encode($playlistInfo) ?>;
            
            let currentIndex = 0;
            let mediaLoadedCount = 0;
            let slideTimer = null;
            let isPlaying = false;
            let heartbeatInterval = null;
            let countdownInterval = null;
            
            console.log('Player loaded with', mediaItems.length, 'media items');
            console.log('Device:', deviceInfo?.device_name);
            console.log('Playlist:', playlistInfo?.name || 'Keine Playlist');
            
            // Media-Load-Handler
            function handleMediaLoad(index) {
                mediaLoadedCount++;
                console.log('Media loaded:', index, '/', mediaItems.length);
                
                // Alle Medien geladen? → Player starten
                if (mediaLoadedCount >= mediaItems.length) {
                    startPlayer();
                }
            }
            
            // Player starten
            function startPlayer() {
                console.log('Starting player...');
                
                // Loading-Screen ausblenden
                const loadingScreen = document.getElementById('loadingScreen');
                if (loadingScreen) {
                    loadingScreen.style.display = 'none';
                }
                
                // Erstes Medium anzeigen
                showMedia(0);
                isPlaying = true;
                
                // Heartbeat starten
                startHeartbeat();
                
                // Auto-Vollbild nach kurzer Verzögerung
                setTimeout(() => {
                    enterFullscreen();
                }, 2000);
            }
            
            // Medium anzeigen
            function showMedia(index) {
                // Alle Medien ausblenden
                document.querySelectorAll('.media-item').forEach(item => {
                    item.classList.remove('active');
                });
                
                // Aktuelles Medium anzeigen
                const mediaElement = document.getElementById('media-' + index);
                if (mediaElement) {
                    mediaElement.classList.add('active');
                    currentIndex = index;
                    
                    // Info aktualisieren
                    updatePlayerInfo();
                    
                    // Video abspielen falls nötig
                    const video = mediaElement.querySelector('video');
                    if (video) {
                        video.currentTime = 0;
                        video.play().catch(e => console.log('Video play failed:', e));
                        
                        // Video-Ende-Event
                        video.onended = () => {
                            nextMedia();
                        };
                    } else {
                        // Bild-Timer starten
                        const duration = parseInt(mediaElement.dataset.duration) || 10;
                        startCountdown(duration);
                        
                        slideTimer = setTimeout(() => {
                            nextMedia();
                        }, duration * 1000);
                    }
                }
            }
            
            // Player-Info aktualisieren
            function updatePlayerInfo() {
                const currentMediaSpan = document.getElementById('currentMedia');
                if (currentMediaSpan) {
                    currentMediaSpan.textContent = currentIndex + 1;
                }
            }
            
            // Nächstes Medium
            function nextMedia() {
                if (slideTimer) {
                    clearTimeout(slideTimer);
                    slideTimer = null;
                }
                
                if (countdownInterval) {
                    clearInterval(countdownInterval);
                    countdownInterval = null;
                }
                
                const nextIndex = (currentIndex + 1) % mediaItems.length;
                console.log('Next media:', nextIndex);
                showMedia(nextIndex);
            }
            
            // Countdown-Anzeige
            function startCountdown(seconds) {
                const timeSpan = document.getElementById('timeRemaining');
                if (!timeSpan) return;
                
                let remaining = seconds;
                timeSpan.textContent = remaining;
                
                countdownInterval = setInterval(() => {
                    remaining--;
                    if (timeSpan) timeSpan.textContent = remaining;
                    
                    if (remaining <= 0) {
                        clearInterval(countdownInterval);
                        countdownInterval = null;
                    }
                }, 1000);
            }
            
            // Heartbeat für Server-Kommunikation
            function startHeartbeat() {
                heartbeatInterval = setInterval(() => {
                    fetch('api/heartbeat.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                        },
                        body: JSON.stringify({
                            token: '<?= $token ?>',
                            current_media: currentIndex,
                            status: 'playing'
                        })
                    }).catch(e => console.log('Heartbeat failed:', e));
                }, 30000); // Alle 30 Sekunden
            }
            
            // Auto-Vollbild versuchen (für Pi)
            function enterFullscreen() {
                const elem = document.documentElement;
                if (elem.requestFullscreen) {
                    elem.requestFullscreen().catch(e => console.log('Fullscreen failed:', e));
                } else if (elem.webkitRequestFullscreen) {
                    elem.webkitRequestFullscreen();
                } else if (elem.msRequestFullscreen) {
                    elem.msRequestFullscreen();
                }
            }
            
            // Keyboard-Kontrollen für Testing
            document.addEventListener('keydown', function(e) {
                switch(e.key) {
                    case 'ArrowRight':
                    case ' ':
                        nextMedia();
                        break;
                    case 'ArrowLeft':
                        previousMedia();
                        break;
                    case 'f':
                    case 'F11':
                        enterFullscreen();
                        break;
                    case 'p':
                        togglePlayPause();
                        break;
                    case 'Escape':
                        if (confirm('Player beenden?')) {
                            window.close();
                        }
                        break;
                }
            });
            
            // Vorheriges Medium
            function previousMedia() {
                if (slideTimer) {
                    clearTimeout(slideTimer);
                    slideTimer = null;
                }
                
                if (countdownInterval) {
                    clearInterval(countdownInterval);
                    countdownInterval = null;
                }
                
                const prevIndex = currentIndex === 0 ? mediaItems.length - 1 : currentIndex - 1;
                console.log('Previous media:', prevIndex);
                showMedia(prevIndex);
            }
            
            // Play/Pause umschalten
            function togglePlayPause() {
                isPlaying = !isPlaying;
                if (isPlaying) {
                    startHeartbeat();
                } else {
                    if (heartbeatInterval) {
                        clearInterval(heartbeatInterval);
                        heartbeatInterval = null;
                    }
                }
                console.log('Player', isPlaying ? 'playing' : 'paused');
            }
            
            // Error-Handler für Medien
            document.querySelectorAll('img, video').forEach(media => {
                media.addEventListener('error', function() {
                    console.error('Media load error:', this.src);
                    // Bei Fehler: Nächstes Medium laden
                    setTimeout(() => nextMedia(), 1000);
                });
            });
            
            // Auto-Start nach DOM-Load
            document.addEventListener('DOMContentLoaded', function() {
                console.log('Player DOM loaded');
                
                // Fallback: Falls keine onload-Events kommen
                setTimeout(() => {
                    if (mediaLoadedCount === 0 && mediaItems.length > 0) {
                        console.log('Fallback start - no load events received');
                        startPlayer();
                    }
                }, 3000);
                
                // Auto-Vollbild für Pi (optional)
                if (window.location.search.includes('autostart=1')) {
                    setTimeout(() => {
                        enterFullscreen();
                    }, 2000);
                }
            });
        </script>
    <?php endif; ?>
</body>
</html>