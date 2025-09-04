# Pablogate Digital Signage System - Installation

## Systemanforderungen

- **PHP**: 7.4 oder höher
- **MySQL**: 5.7 oder höher (oder MariaDB 10.2+)
- **Webserver**: Apache oder Nginx
- **Speicher**: Mindestens 1GB freier Speicherplatz
- **RAM**: Mindestens 512MB

## Installation

### 1. Dateien hochladen

Laden Sie alle Projektdateien in Ihr Web-Verzeichnis hoch:
```
/var/www/html/pablogate/
├── admin/
├── api/
├── assets/
├── config/
├── includes/
├── logs/
├── temp/
├── uploads/
└── ...
```

### 2. Datenbank einrichten

#### 2.1 Datenbank erstellen
```sql
CREATE DATABASE pablogate CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

#### 2.2 Benutzer erstellen
```sql
CREATE USER 'pablogate_user'@'localhost' IDENTIFIED BY 'sicheres_passwort';
GRANT ALL PRIVILEGES ON pablogate.* TO 'pablogate_user'@'localhost';
FLUSH PRIVILEGES;
```

#### 2.3 Tabellen importieren
Importieren Sie die SQL-Datei aus dem Projekt:
```bash
mysql -u pablogate_user -p pablogate < database_schema.sql
```

#### 2.4 Datenbank-Updates anwenden
```bash
mysql -u pablogate_user -p pablogate < database_updates.sql
```

### 3. Konfiguration

#### 3.1 Datenbankverbindung
Bearbeiten Sie `/config/database.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'pablogate');
define('DB_USER', 'pablogate_user');
define('DB_PASS', 'sicheres_passwort');
```

#### 3.2 Berechtigungen setzen
```bash
chmod 755 /var/www/html/pablogate/
chmod 777 /var/www/html/pablogate/logs/
chmod 777 /var/www/html/pablogate/temp/
chmod 777 /var/www/html/pablogate/uploads/
```

#### 3.3 PHP-Konfiguration
Stellen Sie sicher, dass folgende PHP-Einstellungen aktiviert sind:
```ini
extension=pdo_mysql
extension=fileinfo
extension=json
extension=mbstring
upload_max_filesize = 50M
post_max_size = 50M
max_execution_time = 300
memory_limit = 256M
```

### 4. Webserver-Konfiguration

#### 4.1 Apache (.htaccess)
Erstellen Sie eine `.htaccess`-Datei im Hauptverzeichnis:
```apache
RewriteEngine On
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^api/(.*)$ api/index.php [QSA,L]

# Sicherheit
<Files "*.php">
    Order Allow,Deny
    Allow from all
</Files>

<Files "config/*">
    Order Deny,Allow
    Deny from all
</Files>

# Upload-Schutz
<Directory "uploads/">
    Options -ExecCGI
    AddHandler cgi-script .php .pl .py .jsp .asp .sh .cgi
</Directory>
```

#### 4.2 Nginx
```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /var/www/html/pablogate;
    index index.php;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location /api/ {
        try_files $uri /api/index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php7.4-fpm.sock;
        fastcgi_index index.php;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\. {
        deny all;
    }
}
```

### 5. Erste Einrichtung

#### 5.1 Admin-Benutzer erstellen
```sql
INSERT INTO users (username, email, password_hash, business_name, is_admin, is_active) 
VALUES ('admin', 'admin@your-domain.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administration', 1, 1);
```

#### 5.2 API-Key generieren
```sql
UPDATE users SET api_key = 'your_secure_api_key_here' WHERE username = 'admin';
```

### 6. Test-Installation

1. Öffnen Sie `https://your-domain.com/pablogate/`
2. Melden Sie sich mit dem Admin-Account an
3. Testen Sie das Upload-System
4. Erstellen Sie eine Test-Playlist
5. Testen Sie den Player mit einem Device-Token

## Sicherheitshinweise

### 1. Passwörter ändern
- Ändern Sie alle Standard-Passwörter
- Verwenden Sie starke, eindeutige Passwörter
- Aktivieren Sie 2FA wenn möglich

### 2. SSL/TLS aktivieren
```bash
# Let's Encrypt SSL-Zertifikat
certbot --apache -d your-domain.com
```

### 3. Firewall konfigurieren
```bash
# Nur notwendige Ports öffnen
ufw allow 22    # SSH
ufw allow 80    # HTTP
ufw allow 443   # HTTPS
ufw enable
```

### 4. Regelmäßige Backups
```bash
# Datenbank-Backup
mysqldump -u pablogate_user -p pablogate > backup_$(date +%Y%m%d).sql

# Dateien-Backup
tar -czf files_backup_$(date +%Y%m%d).tar.gz /var/www/html/pablogate/
```

## Wartung

### 1. Log-Dateien überwachen
```bash
tail -f /var/www/html/pablogate/logs/error.log
tail -f /var/www/html/pablogate/logs/system.log
```

### 2. Speicherplatz überwachen
```bash
df -h
du -sh /var/www/html/pablogate/uploads/
```

### 3. Performance-Optimierung
- Regelmäßige Datenbank-Optimierung
- Alte Log-Dateien bereinigen
- Unbenutzte Medien löschen

## Troubleshooting

### Häufige Probleme

#### 1. Upload-Fehler
- Prüfen Sie PHP-Upload-Limits
- Überprüfen Sie Ordner-Berechtigungen
- Kontrollieren Sie verfügbaren Speicherplatz

#### 2. Datenbank-Verbindungsfehler
- Überprüfen Sie Datenbank-Credentials
- Testen Sie MySQL-Verbindung
- Prüfen Sie Firewall-Einstellungen

#### 3. Player lädt nicht
- Überprüfen Sie Device-Token
- Kontrollieren Sie Playlist-Zuordnung
- Prüfen Sie Browser-Konsole auf Fehler

### Support

Bei Problemen:
1. Überprüfen Sie die Log-Dateien
2. Testen Sie mit den Standard-Test-Accounts
3. Kontaktieren Sie den System-Administrator

## Updates

### System-Updates
1. Backup erstellen
2. Dateien aktualisieren
3. Datenbank-Updates anwenden
4. Konfiguration prüfen
5. Funktionstest durchführen

### Version 2.0 Features
- ✅ Erweiterte Sicherheit
- ✅ Playlist-Scheduling
- ✅ REST API
- ✅ Device-Commands
- ✅ Verbesserter Player
- ✅ Activity-Logging