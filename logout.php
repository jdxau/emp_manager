<?php
/**
 * Employee Manager - Logout API
 * 
 * Handles user logout by destroying session
 * and clearing authentication data.
 * 
 * @version 1.0
 */

// Include configuration
require_once __DIR__ . '/../config.php';

// Set headers for JSON API
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonError('Method not allowed', 405);
}

// Check if user is logged in
if (isLoggedIn()) {
    // Log activity before logout
    logActivity('logout', 'User logged out');
    
    // Destroy session
    session_unset();
    session_destroy();
    
    // Clear remember me cookie if exists
    if (isset($_COOKIE['remember_token'])) {
        setcookie('remember_token', '', time() - 3600, '/');
    }
}

// Return success response
jsonSuccess(null, 'Logged out successfully');
?>
