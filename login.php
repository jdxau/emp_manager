<?php
/**
 * Employee Manager - Login API
 * 
 * Handles user authentication for both employees and admins.
 * Validates credentials and returns user data with session token.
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

$username = sanitize($input['username'] ?? '');
$password = $input['password'] ?? '';
$remember = $input['remember'] ?? false;

// Validate required fields
if (empty($username) || empty($password)) {
    jsonError('Username and password are required', 400);
}

// Check rate limiting
if (!checkRateLimit($username)) {
    jsonError('Too many login attempts. Please try again later.', 429);
}

try {
    $db = getDB();
    
    // Find user by username or email
    $stmt = $db->prepare("
        SELECT id, username, email, password, role, status, first_name, last_name
        FROM users 
        WHERE (username = ? OR email = ?) AND (role = 'admin' OR role = 'employee')
    ");
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();
    
    // Check if user exists
    if (!$user) {
        recordFailedAttempt($username);
        jsonError('Invalid username or password', 401);
    }
    
    // Check if account is locked
    if ($user['account_locked'] && $user['locked_until'] > date('Y-m-d H:i:s')) {
        jsonError('Account is temporarily locked. Please try again later.', 423);
    }
    
    // Verify password
    if (!verifyPassword($password, $user['password'])) {
        recordFailedAttempt($username);
        
        // Increment login attempts
        $updateStmt = $db->prepare("
            UPDATE users 
            SET login_attempts = login_attempts + 1,
                account_locked = CASE WHEN login_attempts + 1 >= ? THEN 1 ELSE 0 END,
                locked_until = CASE WHEN login_attempts + 1 >= ? THEN DATE_ADD(NOW(), INTERVAL ? MINUTE) ELSE NULL END
            WHERE id = ?
        ");
        $updateStmt->execute([MAX_LOGIN_ATTEMPTS, MAX_LOGIN_ATTEMPTS, LOCKOUT_DURATION, $user['id']]);
        
        jsonError('Invalid username or password', 401);
    }
    
    // Reset login attempts on successful login
    $updateStmt = $db->prepare("
        UPDATE users 
        SET login_attempts = 0, 
            account_locked = 0,
            locked_until = NULL,
            last_login = NOW()
        WHERE id = ?
    ");
    $updateStmt->execute([$user['id']]);
    
    // Clear rate limit
    clearRateLimit($username);
    
    // Create session
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_status'] = $user['status'];
    
    // Generate CSRF token
    $csrfToken = generateCSRFToken();
    
    // Log activity
    logActivity('login', "User {$user['username']} logged in successfully");
    
    // Prepare response data
    $responseData = [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'email' => $user['email'],
        'role' => $user['role'],
        'status' => $user['status'],
        'firstName' => $user['first_name'],
        'lastName' => $user['last_name'],
        'csrfToken' => $csrfToken
    ];
    
    // Set remember me cookie if requested
    if ($remember) {
        $token = bin2hex(random_bytes(32));
        setcookie('remember_token', $token, time() + (86400 * 30), '/', '', false, true);
    }
    
    // Return success response
    jsonSuccess($responseData, 'Login successful');
    
} catch (PDOException $e) {
    error_log("Login error: " . $e->getMessage());
    jsonError('An error occurred during login. Please try again.', 500);
} catch (Exception $e) {
    error_log("Login error: " . $e->getMessage());
    jsonError('An unexpected error occurred. Please try again.', 500);
}
?>
