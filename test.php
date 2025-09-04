<?php
ini_set('display_errors', 1);
error_reporting(E_ALL);

echo "1. Start<br>";

session_start();
echo "2. Session OK<br>";

echo "3. Teste database.php...<br>";
require_once 'config/database.php';
echo "4. Database OK<br>";

echo "5. Teste auth.php...<br>";
require_once 'includes/auth.php';
echo "6. Auth OK<br>";

echo "7. Teste media_functions.php...<br>";
require_once 'includes/media_functions.php';
echo "8. Media functions OK<br>";

echo "9. Teste upload_handler.php...<br>";
require_once 'includes/upload_handler.php';
echo "10. Upload handler OK<br>";

echo "11. Alle Includes erfolgreich geladen!<br>";
?>