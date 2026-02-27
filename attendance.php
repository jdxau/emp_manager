<?php
/**
 * Employee Manager - Attendance API
 * 
 * Handles attendance operations including marking attendance,
 * retrieving attendance records, and updating records.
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
 * Handle GET request - Retrieve attendance records
 */
function handleGetRequest() {
    global $db, $currentUser, $isAdmin;
    
    // Parse query parameters
    $userId = isset($_GET['userId']) ? (int) $_GET['userId'] : null;
    $startDate = isset($_GET['startDate']) ? sanitize($_GET['startDate']) : null;
    $endDate = isset($_GET['endDate']) ? sanitize($_GET['endDate']) : null;
    $month = isset($_GET['month']) ? (int) $_GET['month'] : null;
    
    // Non-admin users can only see their own attendance
    if (!$isAdmin) {
        $userId = $currentUser['id'];
    }
    
    // Build query
    $sql = "
        SELECT 
            a.id,
            a.user_id,
            u.first_name,
            u.last_name,
            CONCAT(u.first_name, ' ', u.last_name) AS employee_name,
            a.attendance_date,
            a.check_in_time,
            a.check_out_time,
            a.status,
            a.work_hours,
            a.notes,
            a.marked_at
        FROM attendance_records a
        JOIN users u ON a.user_id = u.id
        WHERE 1=1
    ";
    
    $params = [];
    
    // Filter by user
    if ($userId) {
        $sql .= " AND a.user_id = ?";
        $params[] = $userId;
    }
    
    // Filter by date range
    if ($startDate && $endDate) {
        $sql .= " AND a.attendance_date BETWEEN ? AND ?";
        $params[] = $startDate;
        $params[] = $endDate;
    } elseif ($startDate) {
        $sql .= " AND a.attendance_date >= ?";
        $params[] = $startDate;
    } elseif ($endDate) {
        $sql .= " AND a.attendance_date <= ?";
        $params[] = $endDate;
    }
    
    // Filter by month (relative to current month)
    if ($month !== null) {
        $sql .= " AND MONTH(a.attendance_date) = MONTH(DATE_SUB(CURRENT_DATE, INTERVAL ? MONTH))";
        $params[] = $month;
    }
    
    // Order by date descending
    $sql .= " ORDER BY a.attendance_date DESC, u.first_name ASC";
    
    // Execute query
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $records = $stmt->fetchAll();
    
    // Format records
    foreach ($records as &$record) {
        $record['id'] = (int) $record['id'];
        $record['user_id'] = (int) $record['user_id'];
        $record['work_hours'] = (float) $record['work_hours'];
        
        // Format times
        if ($record['check_in_time']) {
            $record['check_in_time'] = date('H:i', strtotime($record['check_in_time']));
        }
        if ($record['check_out_time']) {
            $record['check_out_time'] = date('H:i', strtotime($record['check_out_time']));
        }
    }
    
    // Calculate summary
    if ($userId && !empty($records)) {
        $summary = [
            'present_days' => count(array_filter($records, fn($r) => $r['status'] === 'present')),
            'absent_days' => count(array_filter($records, fn($r) => $r['status'] === 'absent')),
            'late_days' => count(array_filter($records, fn($r) => $r['status'] === 'late')),
            'total_hours' => array_sum(array_column($records, 'work_hours'))
        ];
        
        jsonSuccess(['records' => $records, 'summary' => $summary]);
    } else {
        jsonSuccess($records);
    }
}

/**
 * Handle POST request - Mark new attendance
 */
function handlePostRequest() {
    global $db, $currentUser, $isAdmin;
    
    // Only admins can mark attendance
    if (!$isAdmin) {
        jsonError('Only administrators can mark attendance', 403);
    }
    
    // Get input
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Validate input
    $userId = (int) ($input['userId'] ?? 0);
    $date = sanitize($input['date'] ?? '');
    $status = sanitize($input['status'] ?? '');
    $checkIn = $input['checkIn'] ?? null;
    $checkOut = $input['checkOut'] ?? null;
    $notes = sanitize($input['notes'] ?? '');
    
    if (!$userId || !$date || !$status) {
        jsonError('User ID, date, and status are required', 400);
    }
    
    // Validate status
    $validStatuses = ['present', 'absent', 'late', 'half_day', 'leave', 'holiday'];
    if (!in_array($status, $validStatuses)) {
        jsonError('Invalid status value', 400);
    }
    
    // Calculate work hours
    $workHours = 0;
    if ($checkIn && $checkOut && in_array($status, ['present', 'late', 'half_day'])) {
        $workHours = calculateWorkHours($checkIn, $checkOut);
    }
    
    // Format times for database
    $checkInTime = $checkIn ? $checkIn . ':00' : null;
    $checkOutTime = $checkOut ? $checkOut . ':00' : null;
    
    try {
        // Insert or update attendance record
        $stmt = $db->prepare("
            INSERT INTO attendance_records 
            (user_id, attendance_date, status, check_in_time, check_out_time, work_hours, notes, marked_by, marked_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
            status = VALUES(status),
            check_in_time = VALUES(check_in_time),
            check_out_time = VALUES(check_out_time),
            work_hours = VALUES(work_hours),
            notes = VALUES(notes),
            marked_by = VALUES(marked_by),
            marked_at = NOW()
        ");
        
        $stmt->execute([
            $userId,
            $date,
            $status,
            $checkInTime,
            $checkOutTime,
            $workHours,
            $notes,
            $currentUser['id']
        ]);
        
        // Log activity
        logActivity('mark_attendance', "Marked attendance for user ID {$userId} on {$date}: {$status}");
        
        jsonSuccess([
            'id' => (int) $db->lastInsertId(),
            'userId' => $userId,
            'date' => $date,
            'status' => $status,
            'checkIn' => $checkIn,
            'checkOut' => $checkOut,
            'workHours' => $workHours
        ], 'Attendance marked successfully');
        
    } catch (PDOException $e) {
        error_log("Mark attendance error: " . $e->getMessage());
        jsonError('Failed to mark attendance. Please try again.', 500);
    }
}

/**
 * Handle PUT request - Update attendance record
 */
function handlePutRequest() {
    global $db, $currentUser, $isAdmin;
    
    // Only admins can update attendance
    if (!$isAdmin) {
        jsonError('Only administrators can update attendance', 403);
    }
    
    // Get input
    $input = json_decode(file_get_contents('php://input'), true);
    
    $recordId = (int) ($input['id'] ?? 0);
    if (!$recordId) {
        jsonError('Record ID is required', 400);
    }
    
    // Build update query dynamically
    $updates = [];
    $params = [];
    
    if (isset($input['status'])) {
        $updates[] = 'status = ?';
        $params[] = sanitize($input['status']);
    }
    if (isset($input['checkIn'])) {
        $updates[] = 'check_in_time = ?';
        $params[] = $input['checkIn'] ? $input['checkIn'] . ':00' : null;
    }
    if (isset($input['checkOut'])) {
        $updates[] = 'check_out_time = ?';
        $params[] = $input['checkOut'] ? $input['checkOut'] . ':00' : null;
    }
    if (isset($input['notes'])) {
        $updates[] = 'notes = ?';
        $params[] = sanitize($input['notes']);
    }
    
    if (empty($updates)) {
        jsonError('No fields to update', 400);
    }
    
    $updates[] = 'marked_by = ?';
    $params[] = $currentUser['id'];
    $updates[] = 'updated_at = NOW()';
    
    $params[] = $recordId;
    
    try {
        $sql = "UPDATE attendance_records SET " . implode(', ', $updates) . " WHERE id = ?";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        
        if ($stmt->rowCount() === 0) {
            jsonError('Attendance record not found', 404);
        }
        
        logActivity('update_attendance', "Updated attendance record ID {$recordId}");
        jsonSuccess(null, 'Attendance updated successfully');
        
    } catch (PDOException $e) {
        error_log("Update attendance error: " . $e->getMessage());
        jsonError('Failed to update attendance. Please try again.', 500);
    }
}

/**
 * Handle DELETE request - Delete attendance record
 */
function handleDeleteRequest() {
    global $db, $currentUser, $isAdmin;
    
    // Only admins can delete attendance
    if (!$isAdmin) {
        jsonError('Only administrators can delete attendance', 403);
    }
    
    $recordId = (int) ($_GET['id'] ?? 0);
    if (!$recordId) {
        jsonError('Record ID is required', 400);
    }
    
    try {
        $stmt = $db->prepare("DELETE FROM attendance_records WHERE id = ?");
        $stmt->execute([$recordId]);
        
        if ($stmt->rowCount() === 0) {
            jsonError('Attendance record not found', 404);
        }
        
        logActivity('delete_attendance', "Deleted attendance record ID {$recordId}");
        jsonSuccess(null, 'Attendance record deleted successfully');
        
    } catch (PDOException $e) {
        error_log("Delete attendance error: " . $e->getMessage());
        jsonError('Failed to delete attendance. Please try again.', 500);
    }
}

/**
 * Calculate work hours from check-in and check-out times
 * 
 * @param string $checkIn Check-in time (HH:MM)
 * @param string $checkOut Check-out time (HH:MM)
 * @return float Work hours
 */
function calculateWorkHours($checkIn, $checkOut) {
    if (!$checkIn || !$checkOut) return 0;
    
    $inParts = explode(':', $checkIn);
    $outParts = explode(':', $checkOut);
    
    $inMinutes = (int) $inParts[0] * 60 + (int) $inParts[1];
    $outMinutes = (int) $outParts[0] * 60 + (int) $outParts[1];
    
    return max(0, ($outMinutes - $inMinutes) / 60);
}
?>
