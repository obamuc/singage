-- Pablogate Database Updates
-- Scheduling und erweiterte Funktionalitäten

-- Tabelle für Playlist-Scheduling
CREATE TABLE IF NOT EXISTS playlist_schedules (
    id INT(11) NOT NULL AUTO_INCREMENT,
    playlist_id INT(11) NOT NULL,
    device_id INT(11) NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    days_of_week SET('monday','tuesday','wednesday','thursday','friday','saturday','sunday') NOT NULL,
    start_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_playlist_id (playlist_id),
    KEY idx_device_id (device_id),
    KEY idx_active (is_active),
    KEY idx_time_range (start_time, end_time),
    CONSTRAINT fk_schedule_playlist FOREIGN KEY (playlist_id) REFERENCES playlists (id) ON DELETE CASCADE,
    CONSTRAINT fk_schedule_device FOREIGN KEY (device_id) REFERENCES user_devices (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabelle für System-Einstellungen
CREATE TABLE IF NOT EXISTS system_settings (
    id INT(11) NOT NULL AUTO_INCREMENT,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT,
    setting_type ENUM('string','integer','boolean','json') DEFAULT 'string',
    description TEXT,
    is_public TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_key (setting_key),
    KEY idx_public (is_public)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabelle für Benachrichtigungen
CREATE TABLE IF NOT EXISTS notifications (
    id INT(11) NOT NULL AUTO_INCREMENT,
    user_id INT(11) NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('info','warning','error','success') DEFAULT 'info',
    is_read TINYINT(1) DEFAULT 0,
    action_url VARCHAR(500) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    read_at TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_user_id (user_id),
    KEY idx_read (is_read),
    KEY idx_created (created_at),
    CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Spalte für Admin-Status in users-Tabelle hinzufügen
ALTER TABLE users ADD COLUMN IF NOT EXISTS is_admin TINYINT(1) DEFAULT 0 AFTER is_active;

-- Spalte für Email-Verifikation
ALTER TABLE users ADD COLUMN IF NOT EXISTS email_verified TINYINT(1) DEFAULT 0 AFTER email;

-- Spalte für 2FA
ALTER TABLE users ADD COLUMN IF NOT EXISTS two_factor_secret VARCHAR(32) DEFAULT NULL AFTER password_hash;

-- Spalte für letzte IP
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_ip VARCHAR(45) DEFAULT NULL AFTER last_login;

-- Indizes für bessere Performance
CREATE INDEX IF NOT EXISTS idx_media_user_active ON media (user_id, is_active);
CREATE INDEX IF NOT EXISTS idx_playlist_user_active ON playlists (user_id, is_active);
CREATE INDEX IF NOT EXISTS idx_device_user_active ON user_devices (user_id, is_active);
CREATE INDEX IF NOT EXISTS idx_logs_user_action ON system_logs (user_id, action);
CREATE INDEX IF NOT EXISTS idx_logs_created ON system_logs (created_at);

-- Standard-System-Einstellungen einfügen
INSERT IGNORE INTO system_settings (setting_key, setting_value, setting_type, description, is_public) VALUES
('system_name', 'Pablogate', 'string', 'Name des Digital Signage Systems', 1),
('system_version', '2.0.0', 'string', 'Aktuelle Systemversion', 1),
('max_file_size', '52428800', 'integer', 'Maximale Dateigröße in Bytes (50MB)', 0),
('allowed_file_types', '["jpg","jpeg","png","gif","webp","mp4","webm","mov","avi"]', 'json', 'Erlaubte Dateitypen', 0),
('default_display_duration', '10', 'integer', 'Standard-Anzeigedauer für Bilder in Sekunden', 0),
('player_refresh_interval', '30', 'integer', 'Player-Refresh-Intervall in Sekunden', 0),
('session_timeout', '3600', 'integer', 'Session-Timeout in Sekunden', 0),
('max_login_attempts', '5', 'integer', 'Maximale Login-Versuche vor Sperrung', 0),
('login_lockout_time', '900', 'integer', 'Sperrzeit nach fehlgeschlagenen Logins in Sekunden', 0),
('enable_registration', '0', 'boolean', 'Registrierung neuer Benutzer erlauben', 0),
('maintenance_mode', '0', 'boolean', 'Wartungsmodus aktivieren', 0);

-- Admin-Benutzer erstellen (falls noch nicht vorhanden)
INSERT IGNORE INTO users (username, email, password_hash, business_name, is_admin, is_active) VALUES
('admin', 'admin@pablogate.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'System Administration', 1, 1);

-- Beispiel-Scheduling-Daten
INSERT IGNORE INTO playlist_schedules (playlist_id, device_id, start_time, end_time, days_of_week, is_active) VALUES
(1, 1, '08:00:00', '18:00:00', 'monday,tuesday,wednesday,thursday,friday', 1),
(2, 1, '18:00:00', '22:00:00', 'monday,tuesday,wednesday,thursday,friday', 1),
(1, 1, '10:00:00', '20:00:00', 'saturday,sunday', 1);