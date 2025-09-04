<?php
/**
 * Check Upload Directories
 * Prüft ob Dateien richtig hochgeladen wurden
 */

header('Content-Type: text/html; charset=utf-8');

echo "<h2>📂 Upload-Verzeichnisse Check</h2>";

$uploadDirs = ['uploads/', 'uploads/images/', 'uploads/videos/'];

foreach ($uploadDirs as $dir) {
    echo "<h3>📁 $dir</h3>";
    
    if (is_dir($dir)) {
        echo "✅ Ordner existiert<br>";
        echo "🔧 Berechtigung: " . substr(sprintf('%o', fileperms($dir)), -4) . "<br>";
        
        $files = scandir($dir);
        $realFiles = array_filter($files, function($file) {
            return $file !== '.' && $file !== '..' && $file !== '.htaccess';
        });
        
        echo "📊 Anzahl Dateien: " . count($realFiles) . "<br>";
        
        if (count($realFiles) > 0) {
            echo "<ul style='margin:10px 0; padding-left:20px;'>";
            foreach ($realFiles as $file) {
                $filePath = $dir . $file;
                $size = round(filesize($filePath) / 1024, 1);
                $time = date('Y-m-d H:i:s', filemtime($filePath));
                echo "<li><strong>$file</strong> - {$size} KB - $time</li>";
            }
            echo "</ul>";
        } else {
            echo "<p style='color:#666; margin:10px 0;'>Keine Dateien gefunden.</p>";
        }
    } else {
        echo "❌ <strong>Ordner existiert NICHT!</strong><br>";
        echo "🔧 Versuche Ordner zu erstellen...<br>";
        
        if (mkdir($dir, 0755, true)) {
            echo "✅ Ordner erfolgreich erstellt!<br>";
        } else {
            echo "❌ Ordner-Erstellung fehlgeschlagen!<br>";
        }
    }
    
    echo "<hr style='margin:20px 0;'>";
}

// Media-Tabelle prüfen
echo "<h3>🗃️ Media-Tabelle Check</h3>";

require_once 'config/database.php';

try {
    $db = getDB();
    $stmt = $db->query("SELECT id, user_id, filename, original_name, file_type, file_size, created_at FROM media ORDER BY created_at DESC LIMIT 10");
    $mediaFiles = $stmt->fetchAll();
    
    if ($mediaFiles) {
        echo "✅ " . count($mediaFiles) . " Medien in Datenbank gefunden:<br>";
        echo "<table border='1' cellpadding='5' style='border-collapse:collapse; margin:10px 0; width:100%;'>";
        echo "<tr style='background:#f0f0f0;'><th>ID</th><th>User</th><th>Filename</th><th>Original</th><th>Type</th><th>Size</th><th>Erstellt</th></tr>";
        
        foreach ($mediaFiles as $media) {
            $size = round($media['file_size'] / 1024 / 1024, 1);
            echo "<tr>";
            echo "<td>{$media['id']}</td>";
            echo "<td>{$media['user_id']}</td>";
            echo "<td><code>{$media['filename']}</code></td>";
            echo "<td>{$media['original_name']}</td>";
            echo "<td>{$media['file_type']}</td>";
            echo "<td>{$size} MB</td>";
            echo "<td>{$media['created_at']}</td>";
            echo "</tr>";
        }
        echo "</table>";
    } else {
        echo "❌ Keine Medien in Datenbank gefunden.<br>";
    }
    
} catch (Exception $e) {
    echo "❌ <strong>DB-Fehler:</strong> " . $e->getMessage() . "<br>";
}

?>

<style>
body {
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
    max-width: 1000px;
    margin: 2rem auto;
    padding: 2rem;
    background: #f5f5f5;
}

h2, h3 {
    color: #333;
}

table {
    font-size: 0.9rem;
}

code {
    background: #f0f0f0;
    padding: 2px 4px;
    border-radius: 3px;
    font-family: monospace;
}
</style>