<?php
/**
 * Employee Manager - Configuration File
 * 
 * This file contains all the configuration settings and core functions
 * for the Employee Manager application. It handles database connections,
 * session management, authentication helpers, and utility functions.
 * 
 * @version 1.0
 * @author Employee Manager Team
 */

// ============================================
// ERROR REPORTING CONFIGURATION
// Set error reporting level for development
// ============================================
error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/error.log');

// ============================================
// SESSION CONFIGURATION
// Configure secure session settings
// ============================================
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0); // Set to 1 in production with HTTPS
ini_set('session.use_strict_mode', 1);
ini_set('session.gc_maxlifetime', 3600); // 1 hour session timeout

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================
// DATABASE CONFIGURATION
// Database connection settings
// ============================================
define('DB_HOST', 'localhost');
define('DB_NAME', 'employee_manager');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// ============================================
// APPLICATION CONFIGURATION
// General application settings
// ============================================
define('APP_NAME', 'Employee Manager');
define('APP_VERSION', '1.0.0');
define('APP_URL', 'http://localhost/employee-manager');
define('TIMEZONE', 'UTC');

// Set application timezone
date_default_timezone_set(TIMEZONE);

// ============================================
// SECURITY CONFIGURATION
// Security-related settings
// ============================================
define('PASSWORD_ALGO', PASSWORD_BCRYPT);
define('PASSWORD_COST', 12);
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_DURATION', 30); // minutes
define('SESSION_TIMEOUT', 3600); // seconds

// ============================================
// DATABASE CONNECTION CLASS
// Handles database connections using PDO
// ============================================
class Database {
    private static $instance = null;
    private $connection;
    private $error;

    /**
     * Private constructor to prevent direct instantiation
     * Implements Singleton pattern for database connection
     */
    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES " . DB_CHARSET
            ];
            $this->connection = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            $this->error = $e->getMessage();
            error_log("Database Connection Error: " . $this->error);
            throw new Exception("Database connection failed. Please try again later.");
        }
    }

    /**
     * Get singleton instance of database connection
     * @return Database
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Get PDO connection object
     * @return PDO
     */
    public function getConnection() {
        return $this->connection;
    }

    /**
     * Get last error message
     * @return string|null
     */
    public function getError() {
        return $this->error;
    }

    /**
     * Prevent cloning of the instance
     */
    private function __clone() {}

    /**
     * Prevent unserialization of the instance
     */
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
}

// ============================================
// HELPER FUNCTIONS
// Utility functions used throughout the app
// ============================================

/**
 * Get database connection
 * @return PDO
 */
function getDB() {
    return Database::getInstance()->getConnection();
}

/**
 * Sanitize user input
 * @param string $data
 * @return string
 */
function sanitize($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Hash password using bcrypt
 * @param string $password
 * @return string
 */
function hashPassword($password) {
    return password_hash($password, PASSWORD_ALGO, ['cost' => PASSWORD_COST]);
}

/**
 * Verify password against hash
 * @param string $password
 * @param string $hash
 * @return bool
 */
function verifyPassword($password, $hash) {
    return password_verify($password, $hash);
}

/**
 * Generate random token for CSRF protection
 * @return string
 */
function generateCSRFToken() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Verify CSRF token
 * @param string $token
 * @return bool
 */
function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Check if user is logged in
 * @return bool
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

/**
 * Check if user is admin
 * @return bool
 */
function isAdmin() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin';
}

/**
 * Check if user is employee
 * @return bool
 */
function isEmployee() {
    return isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'employee';
}

/**
 * Check if user account is approved
 * @return bool
 */
function isApproved() {
    return isset($_SESSION['user_status']) && $_SESSION['user_status'] === 'approved';
}

/**
 * Require user to be logged in
 * Redirects to auth page if not
 */
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: auth.html');
        exit;
    }
}

/**
 * Require user to be admin
 * Redirects to appropriate page if not
 */
function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        header('Location: employee.html');
        exit;
    }
}

/**
 * Require user to be approved employee
 * Redirects to job application if pending
 */
function requireApproved() {
    requireLogin();
    if ($_SESSION['user_status'] === 'pending') {
        header('Location: jobapplication.html');
        exit;
    }
    if ($_SESSION['user_status'] === 'rejected') {
        header('Location: rejected.html');
        exit;
    }
}

/**
 * Get current user ID
 * @return int|null
 */
function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

/**
 * Get current user data
 * @return array|null
 */
function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }
    
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        return $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Get current user error: " . $e->getMessage());
        return null;
    }
}

/**
 * Send JSON response
 * @param mixed $data
 * @param int $statusCode
 */
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

/**
 * Send JSON error response
 * @param string $message
 * @param int $statusCode
 */
function jsonError($message, $statusCode = 400) {
    jsonResponse(['success' => false, 'error' => $message], $statusCode);
}

/**
 * Send JSON success response
 * @param mixed $data
 * @param string $message
 */
function jsonSuccess($data = null, $message = 'Success') {
    $response = ['success' => true, 'message' => $message];
    if ($data !== null) {
        $response['data'] = $data;
    }
    jsonResponse($response);
}

/**
 * Log user activity
 * @param string $action
 * @param string $details
 */
function logActivity($action, $details = '') {
    $userId = getCurrentUserId();
    $timestamp = date('Y-m-d H:i:s');
    $logEntry = "[$timestamp] User ID: $userId | Action: $action | Details: $details\n";
    file_put_contents(__DIR__ . '/logs/activity.log', $logEntry, FILE_APPEND);
}

/**
 * Format date for display
 * @param string $date
 * @return string
 */
function formatDate($date) {
    return date('M j, Y', strtotime($date));
}

/**
 * Format time for display
 * @param string $time
 * @return string
 */
function formatTime($time) {
    return date('g:i A', strtotime($time));
}

/**
 * Calculate days until due date
 * @param string $dueDate
 * @return int
 */
function daysUntilDue($dueDate) {
    $due = new DateTime($dueDate);
    $today = new DateTime();
    $diff = $today->diff($due);
    return $diff->invert ? -$diff->days : $diff->days;
}

/**
 * Get priority badge class
 * @param string $priority
 * @return string
 */
function getPriorityBadgeClass($priority) {
    $classes = [
        'low' => 'badge-low',
        'medium' => 'badge-medium',
        'high' => 'badge-high',
        'urgent' => 'badge-urgent'
    ];
    return $classes[$priority] ?? 'badge-medium';
}

/**
 * Get status badge class
 * @param string $status
 * @return string
 */
function getStatusBadgeClass($status) {
    $classes = [
        'pending' => 'badge-warning',
        'in_progress' => 'badge-info',
        'completed' => 'badge-success',
        'cancelled' => 'badge-danger'
    ];
    return $classes[$status] ?? 'badge-secondary';
}

/**
 * Validate email format
 * @param string $email
 * @return bool
 */
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate password strength
 * @param string $password
 * @return array
 */
function validatePasswordStrength($password) {
    $errors = [];
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        $errors[] = 'Password must contain at least one uppercase letter';
    }
    if (!preg_match('/[a-z]/', $password)) {
        $errors[] = 'Password must contain at least one lowercase letter';
    }
    if (!preg_match('/[0-9]/', $password)) {
        $errors[] = 'Password must contain at least one number';
    }
    return $errors;
}

/**
 * Check rate limiting for login attempts
 * @param string $identifier
 * @return bool
 */
function checkRateLimit($identifier) {
    $file = __DIR__ . '/logs/rate_limit_' . md5($identifier) . '.json';
    $attempts = 0;
    $firstAttempt = time();
    
    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true);
        $attempts = $data['attempts'] ?? 0;
        $firstAttempt = $data['first_attempt'] ?? time();
        
        // Reset if lockout period has passed
        if (time() - $firstAttempt > LOCKOUT_DURATION * 60) {
            $attempts = 0;
            $firstAttempt = time();
        }
    }
    
    return $attempts < MAX_LOGIN_ATTEMPTS;
}

/**
 * Record failed login attempt
 * @param string $identifier
 */
function recordFailedAttempt($identifier) {
    $file = __DIR__ . '/logs/rate_limit_' . md5($identifier) . '.json';
    $data = ['attempts' => 1, 'first_attempt' => time()];
    
    if (file_exists($file)) {
        $existing = json_decode(file_get_contents($file), true);
        $data['attempts'] = ($existing['attempts'] ?? 0) + 1;
        $data['first_attempt'] = $existing['first_attempt'] ?? time();
    }
    
    file_put_contents($file, json_encode($data));
}

/**
 * Clear rate limit for identifier
 * @param string $identifier
 */
function clearRateLimit($identifier) {
    $file = __DIR__ . '/logs/rate_limit_' . md5($identifier) . '.json';
    if (file_exists($file)) {
        unlink($file);
    }
}

// ============================================
// AUTOLOAD CLASSES
// Register autoloader for classes
// ============================================
spl_autoload_register(function ($class) {
    $file = __DIR__ . '/classes/' . $class . '.php';
    if (file_exists($file)) {
        require_once $file;
    }
});

// ============================================
// CREATE LOGS DIRECTORY IF NOT EXISTS
// ============================================
$logsDir = __DIR__ . '/logs';
if (!is_dir($logsDir)) {
    mkdir($logsDir, 0755, true);
    // Create .htaccess to protect log files
    file_put_contents($logsDir . '/.htaccess', "Deny from all");
}

// ============================================
// INITIALIZE DATABASE CONNECTION
// Test connection on load
// ============================================
try {
    getDB();
} catch (Exception $e) {
    error_log("Initial database connection failed: " . $e->getMessage());
}
?>
