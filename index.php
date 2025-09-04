<?php
/**
 * Pablogage - Login Page
 * Nur für Login - Dashboard ist separate Datei
 */

session_start();
header('Content-Type: text/html; charset=utf-8');
// Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}
// Falls bereits eingeloggt -> Dashboard
if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit;
}

require_once 'config/config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';

$error = '';



// Login verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Bitte alle Felder ausfüllen.';
    } else {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        
        // Rate Limiting prüfen
        if (!checkLoginAttempts($username, $ip)) {
            $error = 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte versuchen Sie es in 15 Minuten erneut.';
        } else {
            try {
                $db = getDB();
                $stmt = $db->prepare("
                    SELECT id, username, email, password_hash, business_name 
                    FROM users 
                    WHERE username = :username AND is_active = 1
                    LIMIT 1
                ");
                $stmt->bindParam(':username', $username);
                $stmt->execute();
                $user = $stmt->fetch();
                
                if ($user && verifyPassword($password, $user['password_hash'])) {
                    $_SESSION['user_id'] = $user['id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['business_name'] = $user['business_name'];
                    $_SESSION['last_activity'] = time();
                    $_SESSION['csrf_token'] = generateCSRFToken();
                    
                    $updateStmt = $db->prepare("UPDATE users SET last_login = NOW() WHERE id = :user_id");
                    $updateStmt->bindParam(':user_id', $user['id']);
                    $updateStmt->execute();
                    
                    // Activity loggen
                    logActivity($user['id'], 'user_login', [
                        'ip_address' => $ip,
                        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                    ]);
                    
                    header('Location: dashboard.php');
                    exit;
                } else {
                    $error = 'Ungültige Anmeldedaten.';
                    
                    // Fehlgeschlagene Anmeldung loggen
                    logFailedLogin($username, $ip);
                }
            } catch (Exception $e) {
                $error = 'Datenbankfehler: ' . $e->getMessage();
                error_log("Login database error: " . $e->getMessage());
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pablogate - Login</title>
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
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .container {
            background: white;
            padding: 2rem;
            border-radius: 12px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.15);
            width: 100%;
            max-width: 400px;
        }
        
        h1 {
            text-align: center;
            color: #333;
            margin-bottom: 1rem;
        }
        
        .subtitle {
            text-align: center;
            color: #666;
            margin-bottom: 2rem;
            font-size: 0.9rem;
        }
        
        .form-group {
            margin-bottom: 1.5rem;
        }
        
        label {
            display: block;
            margin-bottom: 0.5rem;
            color: #333;
            font-weight: 500;
        }
        
        input[type="text"], 
        input[type="password"] {
            width: 100%;
            padding: 16px;
            border: 2px solid #e1e5e9;
            border-radius: 8px;
            font-size: 16px;
            transition: border-color 0.3s;
        }
        
        input:focus {
            outline: none;
            border-color: #667eea;
        }
        
        .btn {
            width: 100%;
            padding: 16px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s;
        }
        
        .btn:hover {
            background: #5a67d8;
        }
        
        .error {
            background: #fee;
            color: #c33;
            padding: 1rem;
            border-radius: 6px;
            margin-bottom: 1rem;
            text-align: center;
            border: 1px solid #fcc;
        }
        
        .demo-box {
            background: #e7f3ff;
            color: #0066cc;
            padding: 1rem;
            border-radius: 6px;
            margin-bottom: 1rem;
            text-align: center;
            font-size: 0.9rem;
        }
        
        @media (max-width: 480px) {
            .container {
                padding: 1.5rem;
            }
            
            body {
                padding: 0.5rem;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>Pablogate</h1>
        <p class="subtitle">Digital Signage für dein Business</p>
        
        <div class="demo-box">
            <strong>Test-Zugänge:</strong><br>
            testuser/password | pablo/pablo123 | demo/demo
        </div>
        
        <?php if ($error): ?>
            <div class="error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="form-group">
                <label for="username">Benutzername</label>
                <input type="text" id="username" name="username" 
                       value="<?= htmlspecialchars($_POST['username'] ?? '') ?>" required>
            </div>
            
            <div class="form-group">
                <label for="password">Passwort</label>
                <input type="password" id="password" name="password" required>
            </div>
            
            <button type="submit" class="btn">Anmelden</button>
        </form>
    </div>
</body>
</html>