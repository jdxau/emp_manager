<?php
/**
 * Employee Manager - Session Check API
 * 
 * Validates the current user session and returns
 * user data if the session is valid.
 * 
 * @version 1.0
 */

// Include configuration
require_once __DIR__ . '/../config.php';

// Set headers for JSON API
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

// Only accept GET requests
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonError('Method not allowed', 405);
}

// Check if user is logged in
if (!isLoggedIn()) {
    jsonError('No active session', 401);
}

// Get current user data
$user = getCurrentUser();

if (!$user) {
    // Session exists but user not found in database
    session_unset();
    session_destroy();
    jsonError('Invalid session', 401);
}

// Prepare response
$responseData = [
    'id' => (int) $user['id'],
    'username' => $user['username'],
    'email' => $user['email'],
    'role' => $user['role'],
    'status' => $user['status'],
    'firstName' => $user['first_name'],
    'lastName' => $user['last_name'],
    'department' => $user['department'],
    'csrfToken' => generateCSRFToken()
];

// Return success response with user data
jsonSuccess($responseData, 'Session is valid');
?>
