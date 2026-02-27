<?php
/**
 * Employee Manager - Register API
 * 
 * Handles new user registration for employees and admins.
 * Creates user account and optionally initializes job application.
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

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);

// Validate input
if (!$input) {
    jsonError('Invalid request body', 400);
}

// Sanitize and validate input
$username = sanitize($input['username'] ?? '');
$email = sanitize($input['email'] ?? '');
$password = $input['password'] ?? '';
$role = sanitize($input['role'] ?? '');
$firstName = sanitize($input['firstName'] ?? '');
$lastName = sanitize($input['lastName'] ?? '');

// Validation errors
$errors = [];

// Validate username
if (empty($username)) {
    $errors[] = 'Username is required';
} elseif (strlen($username) < 3 || strlen($username) > 50) {
    $errors[] = 'Username must be between 3 and 50 characters';
} elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
    $errors[] = 'Username can only contain letters, numbers, and underscores';
}

// Validate email
if (empty($email)) {
    $errors[] = 'Email is required';
} elseif (!isValidEmail($email)) {
    $errors[] = 'Please enter a valid email address';
}

// Validate password
$passwordErrors = validatePasswordStrength($password);
if (!empty($passwordErrors)) {
    $errors = array_merge($errors, $passwordErrors);
}

// Validate role
$validRoles = ['employee', 'admin'];
if (empty($role) || !in_array($role, $validRoles)) {
    $errors[] = 'Please select a valid account type';
}

// Validate names
if (empty($firstName)) {
    $errors[] = 'First name is required';
}
if (empty($lastName)) {
    $errors[] = 'Last name is required';
}

// Return errors if any
if (!empty($errors)) {
    jsonError(implode('. ', $errors), 400);
}

try {
    $db = getDB();
    
    // Check if username already exists
    $stmt = $db->prepare("SELECT id FROM users WHERE username = ?");
    $stmt->execute([$username]);
    if ($stmt->fetch()) {
        jsonError('Username already exists. Please choose a different username.', 409);
    }
    
    // Check if email already exists
    $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        jsonError('Email already registered. Please use a different email or login.', 409);
    }
    
    // Hash password
    $hashedPassword = hashPassword($password);
    
    // Determine initial status
    // Admin accounts are active immediately, employees need to apply for a job
    $initialStatus = ($role === 'admin') ? 'active' : 'pending';
    
    // Insert new user
    $stmt = $db->prepare("
        INSERT INTO users (username, email, password, role, status, first_name, last_name, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    
    $stmt->execute([
        $username,
        $email,
        $hashedPassword,
        $role,
        $initialStatus,
        $firstName,
        $lastName
    ]);
    
    $userId = $db->lastInsertId();
    
    // Log activity
    logActivity('registration', "New user registered: {$username} ({$role})");
    
    // Prepare response
    $responseData = [
        'id' => (int) $userId,
        'username' => $username,
        'email' => $email,
        'role' => $role,
        'status' => $initialStatus,
        'firstName' => $firstName,
        'lastName' => $lastName
    ];
    
    // For employees, indicate they need to apply for a job
    $message = ($role === 'admin') 
        ? 'Account created successfully. You can now log in.'
        : 'Account created successfully. Please sign in and complete your job application.';
    
    jsonSuccess($responseData, $message);
    
} catch (PDOException $e) {
    error_log("Registration error: " . $e->getMessage());
    jsonError('Registration failed. Please try again.', 500);
} catch (Exception $e) {
    error_log("Registration error: " . $e->getMessage());
    jsonError('An unexpected error occurred. Please try again.', 500);
}
?>
