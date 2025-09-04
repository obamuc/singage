/**
 * Pablogate Control Center JavaScript
 * Version 1.0
 */

// Global Modal Functions (in global scope for compatibility)
function showCreatePlaylistModal() {
    document.getElementById('createPlaylistModal').style.display = 'block';
}

function showCreateDeviceModal() {
    document.getElementById('createDeviceModal').style.display = 'block';
}

function hideModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
}

// AJAX helper function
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

// Change device playlist
function changeDevicePlaylist(deviceId, playlistId) {
    if (!playlistId) return;
    
    ajaxPost('change_device_playlist', {
        device_id: deviceId,
        playlist_id: playlistId
    }, function(response) {
        if (response.success) {
            window.location.reload();
        } else {
            alert('Fehler beim Playlist-Wechsel: ' + response.message);
        }
    });
}

// Send device command
function sendDeviceCommand(deviceId, command) {
    ajaxPost('device_command', {
        device_id: deviceId,
        command: command
    }, function(response) {
        if (response.success) {
            alert('Command gesendet: ' + command);
        } else {
            alert('Fehler beim Command: ' + response.message);
        }
    });
}

// Copy player URL to clipboard
function copyPlayerUrl(token) {
    const url = getPlayerUrl(token);
    
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(() => {
            alert('Player-URL kopiert!');
        });
    } else {
        // Fallback for older browsers
        const textarea = document.createElement('textarea');
        textarea.value = url;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        alert('Player-URL kopiert!');
    }
}

// Show device created modal with URL
function showDeviceCreatedModal(token, deviceName) {
    const url = getPlayerUrl(token);
    
    const modalHtml = `
        <div class="modal-overlay" id="deviceCreatedModal">
            <div class="modal">
                <h3 style="color: #28a745; margin-bottom: 1rem;">✅ Device erstellt!</h3>
                <p><strong>${deviceName}</strong> wurde erfolgreich registriert.</p>
                
                <div style="background: #f8f9fa; padding: 1rem; border-radius: 6px; margin: 1rem 0; border-left: 4px solid #667eea;">
                    <h4 style="margin-bottom: 0.5rem; color: #333;">Player-URL für Raspberry Pi:</h4>
                    <div style="font-family: monospace; font-size: 0.9rem; background: white; padding: 0.5rem; border-radius: 4px; word-break: break-all; border: 1px solid #ddd;">
                        ${url}
                    </div>
                </div>
                
                <div style="margin: 1.5rem 0;">
                    <button onclick="copyDeviceUrl('${url}')" class="btn btn-primary" style="margin-right: 0.5rem;">
                        📋 URL kopieren
                    </button>
                    <button onclick="closeDeviceModal()" class="btn btn-secondary">
                        Schließen
                    </button>
                </div>
                
                <div style="font-size: 0.9rem; color: #666; line-height: 1.4;">
                    <strong>So verwenden Sie die URL:</strong><br>
                    1. Kopieren Sie die URL<br>
                    2. Öffnen Sie sie in Chromium auf dem Raspberry Pi<br>
                    3. Drücken Sie F11 für Vollbild-Modus
                </div>
            </div>
        </div>
    `;
    
    document.body.insertAdjacentHTML('beforeend', modalHtml);
    
    setTimeout(() => {
        document.getElementById('deviceCreatedModal').classList.add('show');
    }, 10);
}

function copyDeviceUrl(url) {
    if (navigator.clipboard) {
        navigator.clipboard.writeText(url).then(() => {
            alert('Player-URL erfolgreich kopiert!');
        });
    } else {
        const textarea = document.createElement('textarea');
        textarea.value = url;
        document.body.appendChild(textarea);
        textarea.select();
        document.execCommand('copy');
        document.body.removeChild(textarea);
        alert('Player-URL erfolgreich kopiert!');
    }
}

function closeDeviceModal() {
    const modal = document.getElementById('deviceCreatedModal');
    modal.classList.remove('show');
    setTimeout(() => {
        modal.remove();
        window.location.reload();
    }, 300);
}

// Generate player URL
function getPlayerUrl(token) {
    return window.location.protocol + '//' + window.location.host + 
           window.location.pathname.replace('dashboard.php', 'player.php') + 
           '?token=' + token + '&autostart=1';
}

// Initialize Control Center when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    console.log('Control Center loaded');
    
    // Add Playlist Button Event
    const addPlaylistBtn = document.getElementById('addPlaylistBtn');
    if (addPlaylistBtn) {
        addPlaylistBtn.addEventListener('click', showCreatePlaylistModal);
    }
    
    // Add Device Button Event
    const addDeviceBtn = document.getElementById('addDeviceBtn');
    if (addDeviceBtn) {
        addDeviceBtn.addEventListener('click', showCreateDeviceModal);
    }
    
    // Create Playlist Form Handler
    const createPlaylistForm = document.getElementById('createPlaylistForm');
    if (createPlaylistForm) {
        createPlaylistForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const name = this.name.value.trim();
            
            if (!name) {
                alert('Playlist-Name erforderlich');
                return;
            }
            
            ajaxPost('create_playlist', {name: name}, function(response) {
                if (response.success) {
                    window.location.reload();
                } else {
                    alert('Fehler: ' + response.message);
                }
            });
        });
    }
    
    // Create Device Form Handler
    const createDeviceForm = document.getElementById('createDeviceForm');
    if (createDeviceForm) {
        createDeviceForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const deviceName = this.device_name.value.trim();
            
            if (!deviceName) {
                alert('Device-Name erforderlich');
                return;
            }
            
            ajaxPost('create_device', {device_name: deviceName}, function(response) {
                if (response.success) {
                    alert('Device erstellt!\n\nPlayer-URL:\n' + getPlayerUrl(response.token) + 
                          '\n\nBitte speichern Sie diese URL für Ihren Raspberry Pi.');
                    window.location.reload();
                } else {
                    alert('Fehler: ' + response.message);
                }
            });
        });
    }
});

// Close modals when clicking outside the modal content
window.addEventListener('click', function(event) {
    if (event.target.classList.contains('modal')) {
        event.target.style.display = 'none';
    }
});