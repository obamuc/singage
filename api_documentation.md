# Pablogate REST API Dokumentation

## Übersicht

Die Pablogate REST API ermöglicht es, das Digital Signage System programmatisch zu steuern. Alle API-Aufrufe erfordern einen API-Key für die Authentifizierung.

## Authentifizierung

### API-Key
Alle API-Aufrufe müssen einen gültigen API-Key enthalten:

**Header:**
```
X-API-Key: your_api_key_here
```

**Query Parameter (Alternative):**
```
?api_key=your_api_key_here
```

## Basis-URL
```
https://your-domain.com/api/
```

## Endpunkte

### 1. Media Management

#### GET /api/media
Lädt alle Medien des authentifizierten Benutzers.

**Response:**
```json
{
  "success": true,
  "message": "Media-Liste geladen",
  "data": [
    {
      "id": 1,
      "original_filename": "image.jpg",
      "display_name": "image.jpg",
      "stored_filename": "user_14/images/1756940350_68b8c83eb15ac.jpeg",
      "file_type": "image",
      "file_size": 1024000,
      "is_active": 1,
      "display_duration": 10,
      "upload_date": "2025-01-04 16:32:58"
    }
  ]
}
```

#### GET /api/media/{id}
Lädt ein spezifisches Medium.

#### POST /api/media
Erstellt ein neues Medium (Upload).

#### PUT /api/media/{id}
Aktualisiert ein Medium.

#### DELETE /api/media/{id}
Löscht ein Medium.

### 2. Playlist Management

#### GET /api/playlists
Lädt alle Playlists des Benutzers.

**Response:**
```json
{
  "success": true,
  "message": "Playlist-Liste geladen",
  "data": [
    {
      "id": 1,
      "name": "Hauptmenü",
      "description": "Standard-Playlist für alle Displays",
      "is_active": 1,
      "media_count": 5,
      "device_count": 2,
      "created_at": "2025-01-04 16:32:58"
    }
  ]
}
```

#### GET /api/playlists/{id}
Lädt eine spezifische Playlist mit allen zugehörigen Medien.

#### POST /api/playlists
Erstellt eine neue Playlist.

**Request Body:**
```json
{
  "name": "Neue Playlist",
  "description": "Beschreibung der Playlist"
}
```

#### PUT /api/playlists/{id}
Aktualisiert eine Playlist.

#### DELETE /api/playlists/{id}
Löscht eine Playlist.

### 3. Device Management

#### GET /api/devices
Lädt alle Devices des Benutzers.

**Response:**
```json
{
  "success": true,
  "message": "Device-Liste geladen",
  "data": [
    {
      "id": 1,
      "device_name": "Display 1",
      "device_token": "pb_14_d188770967592ad2f7e708c3c41e8a69",
      "status": "online",
      "current_playlist_id": 1,
      "playlist_name": "Hauptmenü",
      "last_seen": "2025-01-04 19:30:00",
      "minutes_offline": 0
    }
  ]
}
```

#### GET /api/devices/{id}
Lädt ein spezifisches Device.

#### POST /api/devices
Erstellt ein neues Device.

**Request Body:**
```json
{
  "device_name": "Neues Display"
}
```

#### PUT /api/devices/{id}
Aktualisiert ein Device.

#### DELETE /api/devices/{id}
Löscht ein Device.

### 4. Scheduling

#### GET /api/schedules
Lädt alle Zeitpläne des Benutzers.

**Response:**
```json
{
  "success": true,
  "message": "Schedule-Liste geladen",
  "data": [
    {
      "id": 1,
      "playlist_id": 1,
      "device_id": 1,
      "start_time": "08:00:00",
      "end_time": "18:00:00",
      "days_of_week": "monday,tuesday,wednesday,thursday,friday",
      "playlist_name": "Hauptmenü",
      "device_name": "Display 1",
      "is_active": 1
    }
  ]
}
```

#### GET /api/schedules/{id}
Lädt einen spezifischen Zeitplan.

#### POST /api/schedules
Erstellt einen neuen Zeitplan.

**Request Body:**
```json
{
  "playlist_id": 1,
  "device_id": 1,
  "start_time": "08:00:00",
  "end_time": "18:00:00",
  "days_of_week": "monday,tuesday,wednesday,thursday,friday",
  "start_date": "2025-01-01",
  "end_date": "2025-12-31"
}
```

#### PUT /api/schedules/{id}
Aktualisiert einen Zeitplan.

#### DELETE /api/schedules/{id}
Löscht einen Zeitplan.

### 5. Statistiken

#### GET /api/stats
Lädt System-Statistiken des Benutzers.

**Response:**
```json
{
  "success": true,
  "message": "Statistiken geladen",
  "data": {
    "media": {
      "total_media": 25,
      "images": 20,
      "videos": 5,
      "total_size": 104857600
    },
    "playlists": {
      "total_playlists": 3
    },
    "devices": {
      "total_devices": 2,
      "online_devices": 1
    }
  }
}
```

### 6. System-Info

#### GET /api/system/info
Lädt System-Informationen.

**Response:**
```json
{
  "success": true,
  "message": "System-Info geladen",
  "data": {
    "system_name": "Pablogate",
    "version": "2.0.0",
    "user": {
      "id": 14,
      "username": "pablo",
      "business_name": "PB Getränkemarkt"
    },
    "timestamp": "2025-01-04 19:30:00"
  }
}
```

#### GET /api/system/health
Lädt System-Health-Status.

**Response:**
```json
{
  "success": true,
  "message": "System-Health geladen",
  "data": {
    "status": "ok",
    "database": {
      "status": "ok",
      "connection": true
    },
    "storage": {
      "status": "ok",
      "used": 104857600,
      "limit": 1073741824,
      "percentage": 9.77
    },
    "timestamp": "2025-01-04 19:30:00"
  }
}
```

## Fehlerbehandlung

### HTTP-Status-Codes

- **200 OK**: Erfolgreiche Anfrage
- **400 Bad Request**: Ungültige Anfrage
- **401 Unauthorized**: Authentifizierung fehlgeschlagen
- **403 Forbidden**: Keine Berechtigung
- **404 Not Found**: Ressource nicht gefunden
- **405 Method Not Allowed**: HTTP-Methode nicht erlaubt
- **500 Internal Server Error**: Server-Fehler

### Fehler-Response-Format

```json
{
  "success": false,
  "message": "Fehlerbeschreibung"
}
```

## Rate Limiting

Die API implementiert Rate Limiting:
- **100 Anfragen pro Minute** pro API-Key
- Bei Überschreitung: HTTP 429 Too Many Requests

## Beispiele

### cURL-Beispiele

#### Playlist erstellen
```bash
curl -X POST https://your-domain.com/api/playlists \
  -H "X-API-Key: your_api_key" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "Werbung",
    "description": "Werbung für Abendstunden"
  }'
```

#### Device-Status abrufen
```bash
curl -X GET https://your-domain.com/api/devices \
  -H "X-API-Key: your_api_key"
```

#### Zeitplan erstellen
```bash
curl -X POST https://your-domain.com/api/schedules \
  -H "X-API-Key: your_api_key" \
  -H "Content-Type: application/json" \
  -d '{
    "playlist_id": 1,
    "device_id": 1,
    "start_time": "18:00:00",
    "end_time": "22:00:00",
    "days_of_week": "monday,tuesday,wednesday,thursday,friday"
  }'
```

### JavaScript-Beispiele

#### Media-Liste laden
```javascript
fetch('https://your-domain.com/api/media', {
  headers: {
    'X-API-Key': 'your_api_key'
  }
})
.then(response => response.json())
.then(data => {
  if (data.success) {
    console.log('Media:', data.data);
  } else {
    console.error('Fehler:', data.message);
  }
});
```

#### Playlist erstellen
```javascript
fetch('https://your-domain.com/api/playlists', {
  method: 'POST',
  headers: {
    'X-API-Key': 'your_api_key',
    'Content-Type': 'application/json'
  },
  body: JSON.stringify({
    name: 'Neue Playlist',
    description: 'Beschreibung'
  })
})
.then(response => response.json())
.then(data => {
  if (data.success) {
    console.log('Playlist erstellt:', data.data);
  } else {
    console.error('Fehler:', data.message);
  }
});
```

## Webhooks (Geplant)

Zukünftige Versionen werden Webhook-Unterstützung bieten für:
- Device-Status-Änderungen
- Playlist-Updates
- System-Events

## Support

Bei Fragen oder Problemen mit der API wenden Sie sich an den System-Administrator.