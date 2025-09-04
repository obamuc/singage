<?php
/**
 * Pablogage - Database Connection Test
 * Teste die Verbindung zur Datenbank
 */
header('Content-Type: text/html; charset=utf-8');
require_once 'config/database.php';

try {
    $db = Database::getInstance();
    
    if ($db->testConnection()) {
        echo "<h2>✅ Datenbankverbindung erfolgreich!</h2>";
        
        // Test-User anzeigen
        $stmt = getDB()->query("SELECT id, username, business_name, created_at FROM users LIMIT 1");
        $user = $stmt->fetch();
        
        if ($user) {
            echo "<h3>Test-User gefunden:</h3>";
            echo "<ul>";
            echo "<li>ID: " . $user['id'] . "</li>";
            echo "<li>Username: " . $user['username'] . "</li>";
            echo "<li>Business: " . $user['business_name'] . "</li>";
            echo "<li>Erstellt: " . $user['created_at'] . "</li>";
            echo "</ul>";
        }
        
        // Tabellen-Check
        echo "<h3>Tabellen-Status:</h3>";
        $tables = ['users', 'media', 'player_tokens', 'admin_logs'];
        echo "<ul>";
        foreach ($tables as $table) {
            $stmt = getDB()->query("SELECT COUNT(*) FROM $table");
            $count = $stmt->fetchColumn();
            echo "<li>$table: $count Einträge</li>";
        }
        echo "</ul>";
        
    } else {
        echo "<h2>❌ Datenbankverbindung fehlgeschlagen!</h2>";
    }
    
} catch (Exception $e) {
    echo "<h2>❌ Fehler: " . $e->getMessage() . "</h2>";
}

?>