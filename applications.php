<?php
/**
 * Employee Manager - Applications API
 * 
 * Handles job application operations including submission,
 * retrieval, approval, and rejection of applications.
 * 
 * @version 1.0
 */

// Include configuration
require_once __DIR__ . '/../config.php';

// Set headers for JSON API
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT');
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
    default:
        jsonError('Method not allowed', 405);
}

/**
 * Handle GET request - Retrieve applications
 */
function handleGetRequest() {
    global $db, $currentUser, $isAdmin, $userId;
    
    // Parse query parameters
    $applicationId = isset($_GET['id']) ? (int) $_GET['id'] : null;
    $status = isset($_GET['status']) ? sanitize($_GET['status']) : null;
    $applicantId = isset($_GET['applicantId']) ? (int) $_GET['applicantId'] : null;
    
    // If fetching a single application
    if ($applicationId) {
        $stmt = $db->prepare("
            SELECT 
                ja.*,
                u.username,
                u.email,
                u.first_name,
                u.last_name
            FROM job_applications ja
            JOIN users u ON ja.user_id = u.id
            WHERE ja.id = ?
        ");
        $stmt->execute([$applicationId]);
        $application = $stmt->fetch();
        
        if (!$application) {
            jsonError('Application not found', 404);
        }
        
        // Non-admin check
        if (!$isAdmin && $application['user_id'] != $userId) {
            jsonError('Access denied', 403);
        }
        
        jsonSuccess(formatApplication($application));
    }
    
    // Non-admin users can only see their own application
    if (!$isAdmin) {
        $applicantId = $userId;
    }
    
    // Build query
    $sql = "
        SELECT 
            ja.*,
            u.username,
            u.email,
            u.first_name,
            u.last_name
        FROM job_applications ja
        JOIN users u ON ja.user_id = u.id
        WHERE 1=1
    ";
    
    $params = [];
    
    // Filter by applicant
    if ($applicantId) {
        $sql .= " AND ja.user_id = ?";
        $params[] = $applicantId;
    }
    
    // Filter by status
    if ($status) {
        $sql .= " AND ja.status = ?";
        $params[] = $status;
    }
    
    // Order by date
    $sql .= " ORDER BY ja.created_at DESC";
    
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $applications = $stmt->fetchAll();
    
    // Format applications
    $applications = array_map('formatApplication', $applications);
    
    jsonSuccess($applications);
}

/**
 * Handle POST request - Submit new application
 */
function handlePostRequest() {
    global $db, $currentUser, $isAdmin, $userId;
    
    // Get input
    $input = json_decode(file_get_contents('php://input'), true);
    
    // Validate input
    $position = sanitize($input['position'] ?? '');
    $department = sanitize($input['department'] ?? '');
    $experience = sanitize($input['experience'] ?? '');
    $expectedSalary = isset($input['expectedSalary']) ? (float) $input['expectedSalary'] : null;
    $education = sanitize($input['education'] ?? '');
    $skills = sanitize($input['skills'] ?? '');
    $coverLetter = sanitize($input['coverLetter'] ?? '');
    $availabilityDate = sanitize($input['availabilityDate'] ?? '');
    $referralSource = sanitize($input['referralSource'] ?? '');
    
    // Validate required fields
    if (empty($position) || empty($department)) {
        jsonError('Position and department are required', 400);
    }
    
    // Check if user already has an application
    $stmt = $db->prepare("SELECT id, status FROM job_applications WHERE user_id = ?");
    $stmt->execute([$userId]);
    $existingApplication = $stmt->fetch();
    
    if ($existingApplication) {
        // Return existing application status
        jsonError('You have already submitted an application', 409);
    }
    
    try {
        $stmt = $db->prepare("
            INSERT INTO job_applications 
            (user_id, position, department, experience_years, expected_salary, education_level, 
             skills, cover_letter, availability_date, referral_source, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())
        ");
        
        $stmt->execute([
            $userId,
            $position,
            $department,
            $experience,
            $expectedSalary,
            $education,
            $skills,
            $coverLetter,
            $availabilityDate ?: null,
            $referralSource
        ]);
        
        $applicationId = $db->lastInsertId();
        
        // Update user status to pending if not already
        $updateStmt = $db->prepare("UPDATE users SET status = 'pending' WHERE id = ? AND status != 'approved'");
        $updateStmt->execute([$userId]);
        
        // Log activity
        logActivity('submit_application', "Submitted job application for {$position}");
        
        jsonSuccess([
            'id' => (int) $applicationId,
            'userId' => $userId,
            'position' => $position,
            'department' => $department,
            'status' => 'pending',
            'submittedAt' => date('Y-m-d H:i:s')
        ], 'Application submitted successfully');
        
    } catch (PDOException $e) {
        error_log("Submit application error: " . $e->getMessage());
        jsonError('Failed to submit application. Please try again.', 500);
    }
}

/**
 * Handle PUT request - Update application status (approve/reject)
 */
function handlePutRequest() {
    global $db, $currentUser, $isAdmin, $userId;
    
    // Only admins can approve/reject applications
    if (!$isAdmin) {
        jsonError('Only administrators can approve or reject applications', 403);
    }
    
    // Get input
    $input = json_decode(file_get_contents('php://input'), true);
    
    $applicationId = (int) ($input['id'] ?? 0);
    $status = sanitize($input['status'] ?? '');
    $adminNotes = sanitize($input['adminNotes'] ?? '');
    
    if (!$applicationId) {
        jsonError('Application ID is required', 400);
    }
    
    // Validate status
    $validStatuses = ['approved', 'rejected'];
    if (!in_array($status, $validStatuses)) {
        jsonError('Invalid status. Use "approved" or "rejected".', 400);
    }
    
    try {
        // Get application details
        $stmt = $db->prepare("
            SELECT ja.*, u.first_name, u.last_name, u.email
            FROM job_applications ja
            JOIN users u ON ja.user_id = u.id
            WHERE ja.id = ?
        ");
        $stmt->execute([$applicationId]);
        $application = $stmt->fetch();
        
        if (!$application) {
            jsonError('Application not found', 404);
        }
        
        // Update application status
        $stmt = $db->prepare("
            UPDATE job_applications 
            SET status = ?, admin_notes = ?, reviewed_by = ?, reviewed_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$status, $adminNotes, $userId, $applicationId]);
        
        // Update user status based on application status
        $userStatus = ($status === 'approved') ? 'approved' : 'rejected';
        $stmt = $db->prepare("UPDATE users SET status = ? WHERE id = ?");
        $stmt->execute([$userStatus, $application['user_id']]);
        
        // If approved, optionally add to employee list with department
        if ($status === 'approved') {
            $stmt = $db->prepare("UPDATE users SET department = ? WHERE id = ?");
            $stmt->execute([$application['department'], $application['user_id']]);
        }
        
        // Log activity
        $action = ($status === 'approved') ? 'approved' : 'rejected';
        logActivity('review_application', "{$action} application from {$application['first_name']} {$application['last_name']}");
        
        // Prepare notification data
        $responseData = [
            'applicationId' => $applicationId,
            'status' => $status,
            'userId' => (int) $application['user_id'],
            'userName' => $application['first_name'] . ' ' . $application['last_name'],
            'userEmail' => $application['email']
        ];
        
        $message = ($status === 'approved') 
            ? 'Application approved successfully. The applicant will be notified.'
            : 'Application rejected. The applicant will be notified.';
        
        jsonSuccess($responseData, $message);
        
    } catch (PDOException $e) {
        error_log("Update application error: " . $e->getMessage());
        jsonError('Failed to update application. Please try again.', 500);
    }
}

/**
 * Format application data for response
 * 
 * @param array $application Application record
 * @return array Formatted application
 */
function formatApplication($application) {
    return [
        'id' => (int) $application['id'],
        'userId' => (int) $application['user_id'],
        'username' => $application['username'],
        'email' => $application['email'],
        'firstName' => $application['first_name'],
        'lastName' => $application['last_name'],
        'applicantName' => $application['first_name'] . ' ' . $application['last_name'],
        'position' => $application['position'],
        'department' => $application['department'],
        'experience' => $application['experience_years'],
        'expectedSalary' => $application['expected_salary'],
        'education' => $application['education_level'],
        'skills' => $application['skills'],
        'coverLetter' => $application['cover_letter'],
        'availabilityDate' => $application['availability_date'],
        'referralSource' => $application['referral_source'],
        'status' => $application['status'],
        'adminNotes' => $application['admin_notes'],
        'appliedDate' => $application['created_at'],
        'reviewedAt' => $application['reviewed_at']
    ];
}
?>
