<?php
/**
 * Employee Manager - Employees API
 * 
 * Handles employee-related operations including listing
 * employees, retrieving employee details, and statistics.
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

// Check authentication
$session = getSession();
if (!$session) {
    jsonError('Unauthorized access', 401);
}

$currentUser = $session;
$isAdmin = ($currentUser['role'] === 'admin');

// Get database connection
$db = getDB();

// Handle GET request only
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    jsonError('Method not allowed', 405);
}

// Parse query parameters
$employeeId = isset($_GET['id']) ? (int) $_GET['id'] : null;
$department = isset($_GET['department']) ? sanitize($_GET['department']) : null;
$status = isset($_GET['status']) ? sanitize($_GET['status']) : null;
$includeStats = isset($_GET['stats']) && $_GET['stats'] === 'true';

// If fetching a single employee
if ($employeeId) {
    getEmployeeById($employeeId, $includeStats);
} else {
    getAllEmployees($department, $status, $includeStats);
}

/**
 * Get single employee by ID
 * 
 * @param int $id Employee ID
 * @param bool $includeStats Include statistics
 */
function getEmployeeById($id, $includeStats) {
    global $db, $currentUser, $isAdmin;
    
    // Non-admin users can only see their own profile
    if (!$isAdmin && $id != $currentUser['id']) {
        jsonError('Access denied', 403);
    }
    
    $stmt = $db->prepare("
        SELECT 
            id, username, email, first_name, last_name, 
            phone, department, role, status, created_at, last_login
        FROM users 
        WHERE id = ? AND role = 'employee'
    ");
    $stmt->execute([$id]);
    $employee = $stmt->fetch();
    
    if (!$employee) {
        jsonError('Employee not found', 404);
    }
    
    $response = formatEmployee($employee);
    
    // Include statistics if requested
    if ($includeStats) {
        $response['stats'] = getEmployeeStats($id);
    }
    
    jsonSuccess($response);
}

/**
 * Get all employees with optional filters
 * 
 * @param string|null $department Filter by department
 * @param string|null $status Filter by status
 * @param bool $includeStats Include statistics
 */
function getAllEmployees($department, $status, $includeStats) {
    global $db, $currentUser, $isAdmin;
    
    // Non-admin users cannot list all employees
    if (!$isAdmin) {
        // Return only their own profile
        getEmployeeById($currentUser['id'], $includeStats);
        return;
    }
    
    // Build query
    $sql = "
        SELECT 
            id, username, email, first_name, last_name, 
            phone, department, role, status, created_at, last_login
        FROM users 
        WHERE role = 'employee'
    ";
    
    $params = [];
    
    // Filter by department
    if ($department) {
        $sql .= " AND department = ?";
        $params[] = $department;
    }
    
    // Filter by status
    if ($status) {
        $sql .= " AND status = ?";
        $params[] = $status;
    }
    
    // Order by name
    $sql .= " ORDER BY first_name ASC, last_name ASC";
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $employees = $stmt->fetchAll();
    
    // Format employees
    $response = array_map('formatEmployee', $employees);
    
    // Include statistics for each employee if requested
    if ($includeStats) {
        foreach ($response as &$employee) {
            $employee['stats'] = getEmployeeStats($employee['id']);
        }
    }
    
    jsonSuccess($response);
}

/**
 * Get employee statistics
 * 
 * @param int $userId User ID
 * @return array Statistics
 */
function getEmployeeStats($userId) {
    global $db;
    
    // Task statistics
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_tasks,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_tasks,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_tasks,
            SUM(CASE WHEN due_date < CURDATE() AND status NOT IN ('completed', 'cancelled') THEN 1 ELSE 0 END) as overdue_tasks
        FROM tasks 
        WHERE assigned_to = ?
    ");
    $stmt->execute([$userId]);
    $taskStats = $stmt->fetch();
    
    // Attendance statistics
    $stmt = $db->prepare("
        SELECT 
            COUNT(*) as total_days,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) as present_days,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) as absent_days,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late_days,
            SUM(work_hours) as total_hours
        FROM attendance_records 
        WHERE user_id = ?
    ");
    $stmt->execute([$userId]);
    $attendanceStats = $stmt->fetch();
    
    return [
        'tasks' => [
            'total' => (int) $taskStats['total_tasks'],
            'completed' => (int) $taskStats['completed_tasks'],
            'pending' => (int) $taskStats['pending_tasks'],
            'inProgress' => (int) $taskStats['in_progress_tasks'],
            'overdue' => (int) $taskStats['overdue_tasks']
        ],
        'attendance' => [
            'totalDays' => (int) $attendanceStats['total_days'],
            'presentDays' => (int) $attendanceStats['present_days'],
            'absentDays' => (int) $attendanceStats['absent_days'],
            'lateDays' => (int) $attendanceStats['late_days'],
            'totalHours' => (float) $attendanceStats['total_hours']
        ]
    ];
}

/**
 * Format employee data for response
 * 
 * @param array $employee Employee record
 * @return array Formatted employee
 */
function formatEmployee($employee) {
    return [
        'id' => (int) $employee['id'],
        'username' => $employee['username'],
        'email' => $employee['email'],
        'firstName' => $employee['first_name'],
        'lastName' => $employee['last_name'],
        'fullName' => $employee['first_name'] . ' ' . $employee['last_name'],
        'phone' => $employee['phone'],
        'department' => $employee['department'],
        'role' => $employee['role'],
        'status' => $employee['status'],
        'joinedAt' => $employee['created_at'],
        'lastLogin' => $employee['last_login']
    ];
}
?>
