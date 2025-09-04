<?php
/**
 * Pablogage - Ultra Simple Login
 * Kein Include, keine Klassen, nur Basis-PHP
 */

session_start();
header('Content-Type: text/html; charset=utf-8');

$error = '';

// Hardkodierte Login-Daten (für Test)
$validUsers = [
    'testuser' => ['password' => 'password', 'business' => 'Test Café'],
    'pablo' => ['password' => 'pablo123', 'business' => 'PB Getränkemarkt'],
    'demo' => ['password' => 'demo', 'business' => 'Demo Restaurant']
];

// Logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: simple.php');
    exit;
}

// Login verarbeiten
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    
    if (empty($username) || empty($password)) {
        $error = 'Bitte alle Felder ausfüllen.';
    } elseif (isset($validUsers[$username]) && $validUsers[$username]['password'] === $password) {
        // Login erfolgreich
        $_SESSION['username'] = $username;
        $_SESSION['business_name'] = $validUsers[$username]['business'];
        header('Location: simple.php');
        exit;
    } else {
        $error = 'Ungültige Anmeldedaten.';
    }
}

// Eingeloggt?
$isLoggedIn = isset($_SESSION['username']);
?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pablogage Simple</title>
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
        
        .dashboard {
            text-align: center;
        }
        
        .welcome {
            color: #333;
            margin-bottom: 2rem;
        }
        
        .logout-btn {
            background: #dc3545;
            color: white;
            padding: 0.5rem 1rem;
            text-decoration: none;
            border-radius: 6px;
            font-size: 0.9rem;
            display: inline-block;
        }
        
        .feature-list {
            background: #f8f9fa;
            padding: 1.5rem;
            border-radius: 8px;
            margin-top: 1rem;
            text-align: left;
        }
        
        .feature-list h3 {
            margin-bottom: 1rem;
            color: #333;
        }
        
        .feature-list li {
            margin-bottom: 0.5rem;
            color: #666;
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
        <?php if (!$isLoggedIn): ?>
            <!-- LOGIN -->
            <h1>Pablogage</h1>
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
            
        <?php else: ?>
            <!-- DASHBOARD -->
            <div class="dashboard">
                <div class="welcome">
                    <h1>Willkommen!</h1>
                    <p><strong><?= htmlspecialchars($_SESSION['business_name']) ?></strong></p>
                    <p>Eingeloggt als: <strong><?= htmlspecialchars($_SESSION['username']) ?></strong></p>
                </div>
                
                <div class="feature-list">
                    <h3>🚀 Nächste Schritte:</h3>
                    <ul>
                        <li>✅ Login funktioniert</li>
                        <li>⏳ Media-Upload (Sprint 2.1)</li>
                        <li>⏳ Media-Management (Sprint 2.2)</li>
                        <li>⏳ Player-System (Sprint 2.3)</li>
                    </ul>
                </div>
                
                <a href="?logout=1" class="logout-btn">Abmelden</a>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>