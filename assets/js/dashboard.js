/**
 * Pablogate Dashboard JavaScript
 * Version 53
 */

// Global functions for bulk operations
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

// Multi-file selection display and auto-upload
function showSelectedFiles() {
    const files = document.getElementById('mediaFile').files;
    const selectedDiv = document.getElementById('selectedFile');
    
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
            <div style="margin-top:10px; padding:8px; background:#28a745; color:white; border-radius:4px; text-align:center; font-weight:600;">
                Upload startet automatisch...
            </div>
        `;
        selectedDiv.style.display = 'block';
        
        // Auto-Upload starten nach kurzer Verzögerung
        setTimeout(() => {
            startUpload();
        }, 1000);
    }
}

// Separater Upload-Starter
function startUpload() {
    const files = document.getElementById('mediaFile').files;
    if (files.length === 0) return;
    
    const progressDiv = document.getElementById('uploadProgress');
    const progressBar = document.getElementById('progressBar');
    const progressText = document.getElementById('progressText');
    
    // Progress anzeigen
    progressDiv.style.display = 'block';
    
    // FormData für AJAX-Upload
    const formData = new FormData();
    formData.append('upload', '1');
    
    // Dateien hinzufügen
    for (let i = 0; i < files.length; i++) {
        formData.append('media[]', files[i]);
    }
    
    // AJAX Upload mit echter Progress-Tracking
    const xhr = new XMLHttpRequest();
    
    // Progress Event Listener
    xhr.upload.addEventListener('progress', function(e) {
        if (e.lengthComputable) {
            const percentComplete = Math.round((e.loaded / e.total) * 100);
            progressBar.style.width = percentComplete + '%';
            progressBar.textContent = percentComplete + '%';
            
            if (percentComplete < 100) {
                progressText.textContent = `Uploading ${files.length} Datei(en)... ${percentComplete}%`;
            } else {
                progressText.textContent = `${files.length} Datei(en) werden verarbeitet...`;
            }
        }
    });
    
    // Upload abgeschlossen
    xhr.addEventListener('load', function() {
        if (xhr.status === 200) {
            progressBar.style.width = '100%';
            progressBar.textContent = '100%';
            progressText.textContent = `${files.length} Datei(en) erfolgreich hochgeladen!`;
            
            // Nach kurzer Pause Seite neu laden
            setTimeout(function() {
                window.location.reload();
            }, 1000);
        } else {
            progressText.textContent = 'Upload-Fehler aufgetreten';
            progressDiv.style.display = 'none';
        }
    });
    
    // Fehlerbehandlung
    xhr.addEventListener('error', function() {
        progressText.textContent = 'Netzwerkfehler beim Upload';
        progressDiv.style.display = 'none';
    });
    
    // Upload starten
    xhr.open('POST', window.location.href);
    xhr.send(formData);
}

// Update media display duration
function updateDuration(mediaId, duration) {
    const input = document.querySelector(`input[data-media-id="${mediaId}"]`);
    const originalValue = input.value;
    
    // Validierung
    const durationInt = parseInt(duration);
    if (isNaN(durationInt) || durationInt < 5 || durationInt > 60) {
        alert('Anzeigezeit muss zwischen 5 und 60 Sekunden liegen');
        input.value = originalValue;
        return;
    }
    
    // Loading state
    input.disabled = true;
    input.style.backgroundColor = '#f0f0f0';
    
    const formData = new FormData();
    formData.append('update_duration', '1');
    formData.append('media_id', mediaId);
    formData.append('duration', durationInt);
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Success - keep new value
            input.style.backgroundColor = '#d4edda';
            setTimeout(() => {
                input.style.backgroundColor = '';
            }, 2000);
        } else {
            alert('Fehler: ' + data.message);
            input.value = originalValue;
        }
        input.disabled = false;
    })
    .catch(error => {
        console.error('Duration update error:', error);
        alert('Netzwerkfehler beim Speichern');
        input.value = originalValue;
        input.disabled = false;
        input.style.backgroundColor = '';
    });
}

// Toggle media active status
function toggleMedia(mediaId) {
    const button = document.querySelector(`button[data-media-id="${mediaId}"]`);
    const originalText = button.textContent;
    const wasActive = button.classList.contains('toggle-active');
    
    // Loading state
    button.disabled = true;
    button.textContent = '⏳ Ändere...';
    
    const formData = new FormData();
    formData.append('toggle_media', '1');
    formData.append('media_id', mediaId);
    
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            // Toggle button appearance
            if (wasActive) {
                button.classList.remove('toggle-active');
                button.classList.add('toggle-inactive');
                button.textContent = '⏸️ Inaktiv';
            } else {
                button.classList.remove('toggle-inactive');
                button.classList.add('toggle-active');
                button.textContent = '✅ Aktiv';
            }
        } else {
            alert('Fehler beim Ändern des Status: ' + data.message);
            button.textContent = originalText;
        }
        button.disabled = false;
    })
    .catch(error => {
        console.error('Toggle error:', error);
        alert('Netzwerkfehler beim Ändern des Status');
        button.textContent = originalText;
        button.disabled = false;
    });
}

// Delete confirmation and modal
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

// Initialize when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    // Auto-Upload ist bereits in showSelectedFiles() integriert
    console.log('Dashboard JavaScript loaded');
});