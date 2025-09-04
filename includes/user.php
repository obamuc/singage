<?php
/**
 * Pablogage - User Management Class
 * Verwaltet User-Login, Registration und Session
 */

class User {
    private $db;
    
    public function __construct() {
        $this->db = Database::getInstance()->getConnection();
    }
    
    /**
     * User-Login mit Username/Email und Passwort
     */
    public function login($username, $password) {
        try {
            // User anhand Username oder Email finden
            $stmt = $this->db->prepare("
                SELECT id, username, email, password_hash, business_name, is_active, last_login
                FROM users 
                WHERE (username = :login OR email = :login) AND is_active = 1
                LIMIT 1
            ");
            
            $stmt->bindParam(':login', $username);
            $stmt->execute();
            $user = $stmt->fetch();
            
            if (!$user) {
                return false; // User nicht gefunden
            }
            
            // Klartext-Passwort direkt vergleichen (KEIN HASHING)
            if ($password === $user['password_hash']) {
                // Last login aktualisieren
                $this->updateLastLogin($user['id']);
                
                return [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'email' => $user['email'],
                    'business_name' => $user['business_name']
                ];
            }
            
            return false; // Falsches Passwort
            
        } catch (PDOException $e) {
            error_log("Login error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Neuen User registrieren
     */
    public function register($username, $email, $password, $businessName = '') {
        try {
            // Prüfen ob Username oder Email bereits existiert
            if ($this->userExists($username, $email)) {
                return ['success' => false, 'message' => 'Username oder Email bereits vergeben.'];
            }
            
            // Passwort hashen
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            
            // User anlegen
            $stmt = $this->db->prepare("
                INSERT INTO users (username, email, password_hash, business_name) 
                VALUES (:username, :email, :password_hash, :business_name)
            ");
            
            $stmt->bindParam(':username', $username);
            $stmt->bindParam(':email', $email);
            $stmt->bindParam(':password_hash', $passwordHash);
            $stmt->bindParam(':business_name', $businessName);
            
            if ($stmt->execute()) {
                $userId = $this->db->lastInsertId();
                
                // Standard Player-Token erstellen
                $this->createPlayerToken($userId);
                
                return ['success' => true, 'message' => 'Account erfolgreich erstellt.', 'user_id' => $userId];
            }
            
            return ['success' => false, 'message' => 'Fehler beim Erstellen des Accounts.'];
            
        } catch (PDOException $e) {
            error_log("Registration error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Datenbankfehler beim Registrieren.'];
        }
    }
    
    /**
     * Prüfen ob User bereits existiert
     */
    private function userExists($username, $email) {
        $stmt = $this->db->prepare("
            SELECT COUNT(*) FROM users 
            WHERE username = :username OR email = :email
        ");
        $stmt->bindParam(':username', $username);
        $stmt->bindParam(':email', $email);
        $stmt->execute();
        
        return $stmt->fetchColumn() > 0;
    }
    
    /**
     * Last Login Timestamp aktualisieren
     */
    private function updateLastLogin($userId) {
        try {
            $stmt = $this->db->prepare("
                UPDATE users SET last_login = NOW() WHERE id = :user_id
            ");
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
        } catch (PDOException $e) {
            error_log("Update last login error: " . $e->getMessage());
        }
    }
    
    /**
     * Player-Token für neuen User erstellen
     */
    private function createPlayerToken($userId) {
        try {
            $token = hash('sha256', $userId . time() . random_bytes(16));
            
            $stmt = $this->db->prepare("
                INSERT INTO player_tokens (user_id, token, name) 
                VALUES (:user_id, :token, 'Default Player')
            ");
            $stmt->bindParam(':user_id', $userId);
            $stmt->bindParam(':token', $token);
            $stmt->execute();
            
        } catch (PDOException $e) {
            error_log("Create player token error: " . $e->getMessage());
        }
    }
    
    /**
     * User-Info anhand ID abrufen
     */
    public function getUserById($userId) {
        try {
            $stmt = $this->db->prepare("
                SELECT id, username, email, business_name, storage_used, storage_limit, created_at
                FROM users 
                WHERE id = :user_id AND is_active = 1
            ");
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            
            return $stmt->fetch();
            
        } catch (PDOException $e) {
            error_log("Get user error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Passwort ändern
     */
    public function changePassword($userId, $currentPassword, $newPassword) {
        try {
            // Aktuelles Passwort prüfen
            $stmt = $this->db->prepare("SELECT password_hash FROM users WHERE id = :user_id");
            $stmt->bindParam(':user_id', $userId);
            $stmt->execute();
            $user = $stmt->fetch();
            
            if (!password_verify($currentPassword, $user['password_hash'])) {
                return ['success' => false, 'message' => 'Aktuelles Passwort ist falsch.'];
            }
            
            // Neues Passwort setzen
            $newPasswordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $stmt = $this->db->prepare("
                UPDATE users SET password_hash = :password_hash WHERE id = :user_id
            ");
            $stmt->bindParam(':password_hash', $newPasswordHash);
            $stmt->bindParam(':user_id', $userId);
            
            if ($stmt->execute()) {
                return ['success' => true, 'message' => 'Passwort erfolgreich geändert.'];
            }
            
            return ['success' => false, 'message' => 'Fehler beim Ändern des Passworts.'];
            
        } catch (PDOException $e) {
            error_log("Change password error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Datenbankfehler.'];
        }
    }
}