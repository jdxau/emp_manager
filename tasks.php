<?php
/**
 * Employee Manager - Tasks API
 * 
 * Handles task operations including creating, assigning,
 * updating, and retrieving tasks for employees.
 * 
 * @version 1.0
 */

// Include configuration
require_once __DIR__ . '/../config.php';

// Set headers for JSON API
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE');
header('Access-Control-Allow-Headers: Content-Type');

// Check authentication
$session = getSession();
if (!$session) {
    jsonError('Unauthorized access', 401);
}

$currentUser = $session;
$isAdmin = ($currentUser['role'] === 'admin');
$userId = $currentUser['id'];

// Get database connection
$db = getDB();

// Handle different HTTP methods
$method = $_SERVER['REQUEST_METHOD'];

switch ($method) {
    case 'GET':
        handleGetRequest();
        break;
    case 'POST':
        handlePostRequest();
        break;
    case 'PUT':
        handlePutRequest();
        break;
    case 'DELETE':
        handleDeleteRequest();
        break;
    default:
        jsonError('Method not allowed', 405);
}

/**
 * Handle GET request - Retrieve tasks
 */
function handleGetRequest() {
    global $db, $currentUser, $isAdmin, $userId;
    
    // Parse query parameters
    $taskId = isset($_GET['id']) ? (int) $_GET['id'] : null;
    $assignedTo = isset($_GET['assignedTo']) ? (int) $_GET['assignedTo'] : null;
    $status = isset($_GET['status']) ? sanitize($_GET['status']) : null;
    $priority = isset($_GET['priority']) ? sanitize($_GET['priority']) : null;
    
    // Non-admin users can only see their own tasks
    if (!$isAdmin) {
        $assignedTo = $userId;
    }
    
    // If fetching a single task
    if ($taskId) {
        $stmt = $db->prepare("
            SELECT 
                t.*,
                u.first_name AS assigned_first_name,
                u.last_name AS assigned_last_name,
                a.first_name AS creator_first_name,
                a.last_name AS creator_last_name
            FROM tasks t
            JOIN users u ON t.assigned_to = u.id
            JOIN users a ON t.assigned_by = a.id
            WHERE t.id = ?
        ");
        $stmt->execute([$taskId]);
        $task = $stmt->fetch();
        
        if (!$task) {
            jsonError('Task not found', 404);
        }
        
        // Non-admin check
        if (!$isAdmin && $task['assigned_to'] != $userId) {
            jsonError('Access denied', 403);
        }
        
        jsonSuccess(formatTask($task));
    }
    
    // Build query for multiple tasks
    $sql = "
        SELECT 
            t.*,
            u.first_name AS assigned_first_name,
            u.last_name AS assigned_last_name,
            a.first_name AS creator_first_name,
            a.last_name AS creator_last_name
        FROM tasks t
        JOIN users u ON t.assigned_to = u.id
        JOIN users a ON t.assigned_by = a.id
        WHERE 1=1
    ";
    
    $params = [];
    
    // Filter by assigned user
    if ($assignedTo) {
        $sql .= " AND t.assigned_to = ?";
        $params[] = $assignedTo;
    }
    
    // Filter by status
    if ($status) {
        $sql .= " AND t.status = ?";
        $params[] = $status;
    }
    
    // Filter by priority
    if ($priority) {
        $sql .= " AND t.priority = ?";
        $params[] = $priority;
    }
    
    // Order by due date and priority
    $sql .= " ORDER BY 
        CASE t.priority 
            WHEN 'urgent' THEN 1 
            WHEN 'high' THEN 2 
            WHEN 'medium' THEN 3 
            WHEN 'low' THEN 4 
        END,
        t.due_date ASC
    ";
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $tasks = $stmt->fetchAll();
    
    // Format tasks
    $tasks = array_map('formatTask', $tasks);
    
    jsonSuccess($tasks);
}

/**
 * Handle POST request - Create new task
 */
function handlePostRequest() {
    global $db, $currentUser, $isAdmin, $userId;
    
    // Only admins can create tasks
    if (!$isAdmin) {
        jsonError('Only administrators can create tasks', 403);
    }
    
    // Get input
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Validate input
    $title = sanitize($input['title'] ?? '');
    $description = sanitize($input['description'] ?? '');
    $assignedTo = (int) ($input['assignedTo'] ?? 0);
    $priority = sanitize($input['priority'] ?? 'medium');
    $dueDate = sanitize($input['dueDate'] ?? '');
    $category = sanitize($input['category'] ?? '');
    $status = sanitize($input['status'] ?? 'pending');
    
    // Validate required fields
    if (empty($title) || !$assignedTo || empty($dueDate)) {
        jsonError('Title, assigned user, and due date are required', 400);
    }
    
    // Validate priority
    $validPriorities = ['low', 'medium', 'high', 'urgent'];
    if (!in_array($priority, $validPriorities)) {
        $priority = 'medium';
    }
    
    // Validate status
    $validStatuses = ['pending', 'in_progress', 'completed', 'cancelled'];
    if (!in_array($status, $validStatuses)) {
        $status = 'pending';
    }
    
    // Validate due date
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dueDate)) {
        jsonError('Invalid due date format. Use YYYY-MM-DD.', 400);
    }
    
    // Check if assigned user exists and is approved
    $stmt = $db->prepare("SELECT id, first_name, last_name FROM users WHERE id = ? AND status = 'approved'");
    $stmt->execute([$assignedTo]);
    $assignedUser = $stmt->fetch();
    
    if (!$assignedUser) {
        jsonError('Assigned user not found or not approved', 404);
    }
    
    try {
        $stmt = $db->prepare("
            INSERT INTO tasks 
            (title, description, assigned_to, assigned_by, priority, status, due_date, category, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        
        $stmt->execute([
            $title,
            $description,
            $assignedTo,
            $userId,
            $priority,
            $status,
            $dueDate,
            $category
        ]);
        
        $taskId = $db->lastInsertId();
        
        // Log activity
        logActivity('create_task', "Created task '{$title}' assigned to {$assignedUser['first_name']} {$assignedUser['last_name']}");
        
        jsonSuccess([
            'id' => (int) $taskId,
            'title' => $title,
            'description' => $description,
            'assignedTo' => $assignedTo,
            'assignedName' => $assignedUser['first_name'] . ' ' . $assignedUser['last_name'],
            'priority' => $priority,
            'status' => $status,
            'dueDate' => $dueDate,
            'category' => $category
        ], 'Task created successfully');
        
    } catch (PDOException $e) {
        error_log("Create task error: " . $e->getMessage());
        jsonError('Failed to create task. Please try again.', 500);
    }
}

/**
 * Handle PUT request - Update task
 */
function handlePutRequest() {
    global $db, $currentUser, $isAdmin, $userId;
    
    // Get input
    $input = json_decode(file_get_contents('php://input'), true);
    
    $taskId = (int) ($input['id'] ?? 0);
    if (!$taskId) {
        jsonError('Task ID is required', 400);
    }
    
    // Get existing task
    $stmt = $db->prepare("SELECT * FROM tasks WHERE id = ?");
    $stmt->execute([$taskId]);
    $task = $stmt->fetch();
    
    if (!$task) {
        jsonError('Task not found', 404);
    }
    
    // Check permissions
    if (!$isAdmin && $task['assigned_to'] != $userId) {
        jsonError('Access denied', 403);
    }
    
    // Build update query
    $updates = [];
    $params = [];
    
    // Fields both admin and employee can update
    if (isset($input['status'])) {
        $validStatuses = ['pending', 'in_progress', 'completed', 'cancelled'];
        if (in_array($input['status'], $validStatuses)) {
            $updates[] = 'status = ?';
            $params[] = $input['status'];
            
            if ($input['status'] === 'completed') {
                $updates[] = 'completed_date = NOW()';
            }
        }
    }
    
    if (isset($input['progress_percentage'])) {
        $progress = max(0, min(100, (int) $input['progress_percentage']));
        $updates[] = 'progress_percentage = ?';
        $params[] = $progress;
    }
    
    // Admin-only fields
    if ($isAdmin) {
        if (isset($input['title'])) {
            $updates[] = 'title = ?';
            $params[] = sanitize($input['title']);
        }
        if (isset($input['description'])) {
            $updates[] = 'description = ?';
            $params[] = sanitize($input['description']);
        }
        if (isset($input['assignedTo'])) {
            $updates[] = 'assigned_to = ?';
            $params[] = (int) $input['assignedTo'];
        }
        if (isset($input['priority'])) {
            $updates[] = 'priority = ?';
            $params[] = sanitize($input['priority']);
        }
        if (isset($input['dueDate'])) {
            $updates[] = 'due_date = ?';
            $params[] = sanitize($input['dueDate']);
        }
        if (isset($input['category'])) {
            $updates[] = 'category = ?';
            $params[] = sanitize($input['category']);
        }
    }
    
    if (empty($updates)) {
        jsonError('No fields to update', 400);
    }
    
    $updates[] = 'updated_at = NOW()';
    $params[] = $taskId;
    
    try {
        $sql = "UPDATE tasks SET " . implode(', ', $updates) . " WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        
        logActivity('update_task', "Updated task ID {$taskId}");
        jsonSuccess(null, 'Task updated successfully');
        
    } catch (PDOException $e) {
        error_log("Update task error: " . $e->getMessage());
        jsonError('Failed to update task. Please try again.', 500);
    }
}

/**
 * Handle DELETE request - Delete task
 */
function handleDeleteRequest() {
    global $db, $currentUser, $isAdmin;
    
    // Only admins can delete tasks
    if (!$isAdmin) {
        jsonError('Only administrators can delete tasks', 403);
    }
    
    $taskId = (int) ($_GET['id'] ?? 0);
    if (!$taskId) {
        jsonError('Task ID is required', 400);
    }
    
    try {
        // Get task info before deletion for logging
        $stmt = $db->prepare("SELECT title FROM tasks WHERE id = ?");
        $stmt->execute([$taskId]);
        $task = $stmt->fetch();
        
        if (!$task) {
            jsonError('Task not found', 404);
        }
        
        // Delete task
        $stmt = $db->prepare("DELETE FROM tasks WHERE id = ?");
        $stmt->execute([$taskId]);
        
        logActivity('delete_task', "Deleted task '{$task['title']}'");
        jsonSuccess(null, 'Task deleted successfully');
        
    } catch (PDOException $e) {
        error_log("Delete task error: " . $e->getMessage());
        jsonError('Failed to delete task. Please try again.', 500);
    }
}

/**
 * Format task data for response
 * 
 * @param array $task Task record
 * @return array Formatted task
 */
function formatTask($task) {
    return [
        'id' => (int) $task['id'],
        'title' => $task['title'],
        'description' => $task['description'],
        'assignedTo' => (int) $task['assigned_to'],
        'assignedName' => $task['assigned_first_name'] . ' ' . $task['assigned_last_name'],
        'assignedBy' => (int) $task['assigned_by'],
        'creatorName' => $task['creator_first_name'] . ' ' . $task['creator_last_name'],
        'priority' => $task['priority'],
        'status' => $task['status'],
        'dueDate' => $task['due_date'],
        'category' => $task['category'],
        'progress' => (int) $task['progress_percentage'],
        'createdAt' => $task['created_at'],
        'completedAt' => $task['completed_date']
    ];
}
?>
