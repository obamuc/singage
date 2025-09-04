<?php
/**
 * Pablogate Authentication Functions
 * Session management and login checks
 */

/**
 * Check if user is logged in, redirect if not
 */
function requireLogin() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: index.php');
        exit;
    }
}

/**
 * Get current user ID from session
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current username from session
 */
function getCurrentUsername() {
    return $_SESSION['username'] ?? 'Unbekannt';
}

/**
 * Check if user owns a file (based on filename prefix)
 */
function userOwnsFile($filename, $userId) {
    return strpos($filename, $userId . '_') === 0;
}

/**
 * Logout user and redirect
 */
function logoutUser() {
    session_destroy();
    header('Location: index.php');
    exit;
}
?>