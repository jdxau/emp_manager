-- ============================================
-- Employee Manager Database Schema
-- Version: 1.0
-- Description: Complete database structure for
-- employee management system
-- ============================================

-- Drop existing tables if they exist
DROP TABLE IF EXISTS task_comments;
DROP TABLE IF EXISTS attendance_records;
DROP TABLE IF EXISTS tasks;
DROP TABLE IF EXISTS job_applications;
DROP TABLE IF EXISTS users;

-- ============================================
-- USERS TABLE
-- Stores all user accounts including admins
-- and employees with their authentication data
-- ============================================
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('admin', 'employee') NOT NULL DEFAULT 'employee',
    status ENUM('pending', 'approved', 'rejected', 'active') NOT NULL DEFAULT 'pending',
    first_name VARCHAR(50),
    last_name VARCHAR(50),
    phone VARCHAR(20),
    department VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login TIMESTAMP NULL,
    login_attempts INT DEFAULT 0,
    account_locked BOOLEAN DEFAULT FALSE,
    locked_until TIMESTAMP NULL,
    INDEX idx_username (username),
    INDEX idx_email (email),
    INDEX idx_role (role),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- JOB APPLICATIONS TABLE
-- Stores job applications submitted by
-- new users before they become employees
-- ============================================
CREATE TABLE job_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    position VARCHAR(100) NOT NULL,
    department VARCHAR(50) NOT NULL,
    experience_years INT DEFAULT 0,
    expected_salary DECIMAL(10, 2),
    education_level VARCHAR(50),
    skills TEXT,
    cover_letter TEXT,
    resume_path VARCHAR(255),
    availability_date DATE,
    referral_source VARCHAR(100),
    status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    admin_notes TEXT,
    reviewed_by INT,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_user_id (user_id),
    INDEX idx_status (status),
    INDEX idx_position (position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TASKS TABLE
-- Stores tasks assigned by admin to employees
-- with priority, due dates, and status tracking
-- ============================================
CREATE TABLE tasks (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    assigned_to INT NOT NULL,
    assigned_by INT NOT NULL,
    priority ENUM('low', 'medium', 'high', 'urgent') NOT NULL DEFAULT 'medium',
    status ENUM('pending', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
    due_date DATE NOT NULL,
    start_date DATE,
    completed_date TIMESTAMP NULL,
    estimated_hours DECIMAL(5, 2),
    actual_hours DECIMAL(5, 2),
    category VARCHAR(50),
    tags VARCHAR(255),
    progress_percentage INT DEFAULT 0 CHECK (progress_percentage >= 0 AND progress_percentage <= 100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_assigned_to (assigned_to),
    INDEX idx_assigned_by (assigned_by),
    INDEX idx_status (status),
    INDEX idx_priority (priority),
    INDEX idx_due_date (due_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- ATTENDANCE RECORDS TABLE
-- Tracks daily attendance for employees
-- with check-in/check-out times and status
-- ============================================
CREATE TABLE attendance_records (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    attendance_date DATE NOT NULL,
    check_in_time TIME,
    check_out_time TIME,
    status ENUM('present', 'absent', 'late', 'half_day', 'leave', 'holiday') NOT NULL DEFAULT 'present',
    work_hours DECIMAL(4, 2) DEFAULT 0.00,
    notes TEXT,
    marked_by INT NOT NULL,
    marked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_attendance (user_id, attendance_date),
    INDEX idx_user_id (user_id),
    INDEX idx_attendance_date (attendance_date),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- TASK COMMENTS TABLE
-- Stores comments on tasks for
-- communication between admin and employees
-- ============================================
CREATE TABLE task_comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    task_id INT NOT NULL,
    user_id INT NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_task_id (task_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================
-- INSERT DEFAULT ADMIN ACCOUNT
-- Default admin credentials for initial access
-- Password: admin123 (hashed with bcrypt)
-- ============================================
INSERT INTO users (username, email, password, role, status, first_name, last_name, department) VALUES
('admin', 'admin@company.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active', 'System', 'Administrator', 'Management');

-- ============================================
-- SAMPLE DATA FOR TESTING
-- These records demonstrate the system
-- functionality with realistic test data
-- ============================================

-- Sample employee users (password: password123)
INSERT INTO users (username, email, password, role, status, first_name, last_name, department, phone) VALUES
('jsmith', 'jsmith@company.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employee', 'approved', 'John', 'Smith', 'Engineering', '555-0101'),
('mjohnson', 'mjohnson@company.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employee', 'approved', 'Mary', 'Johnson', 'Marketing', '555-0102'),
('dwilliams', 'dwilliams@company.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employee', 'approved', 'David', 'Williams', 'Sales', '555-0103');

-- Sample job applications
INSERT INTO job_applications (user_id, position, department, experience_years, expected_salary, education_level, skills, status) VALUES
(2, 'Software Engineer', 'Engineering', 5, 85000.00, 'Bachelor', 'JavaScript, PHP, SQL, Python', 'approved'),
(3, 'Marketing Manager', 'Marketing', 3, 65000.00, 'Bachelor', 'Digital Marketing, SEO, Analytics', 'approved'),
(4, 'Sales Representative', 'Sales', 2, 55000.00, 'Associate', 'Customer Relations, Negotiation', 'approved');

-- Sample tasks
INSERT INTO tasks (title, description, assigned_to, assigned_by, priority, status, due_date, category, progress_percentage) VALUES
('Complete Project Documentation', 'Write comprehensive documentation for the new feature implementation including API references and user guides', 2, 1, 'high', 'in_progress', DATE_ADD(CURRENT_DATE, INTERVAL 7 DAY), 'Documentation', 45),
('Quarterly Sales Report', 'Prepare the quarterly sales analysis report with charts and recommendations for the management team', 4, 1, 'medium', 'pending', DATE_ADD(CURRENT_DATE, INTERVAL 14 DAY), 'Reporting', 0),
('Marketing Campaign Launch', 'Execute the social media marketing campaign for the new product launch scheduled next week', 3, 1, 'urgent', 'in_progress', DATE_ADD(CURRENT_DATE, INTERVAL 3 DAY), 'Marketing', 75),
('Code Review Session', 'Conduct code review for the development team pull requests and provide feedback', 2, 1, 'medium', 'pending', DATE_ADD(CURRENT_DATE, INTERVAL 5 DAY), 'Development', 0);

-- Sample attendance records
INSERT INTO attendance_records (user_id, attendance_date, check_in_time, check_out_time, status, work_hours, marked_by) VALUES
(2, CURRENT_DATE, '09:00:00', '17:30:00', 'present', 8.50, 1),
(3, CURRENT_DATE, '09:15:00', '17:00:00', 'late', 7.75, 1),
(4, CURRENT_DATE, '08:45:00', '17:00:00', 'present', 8.25, 1),
(2, DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY), '09:00:00', '17:00:00', 'present', 8.00, 1),
(3, DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY), NULL, NULL, 'absent', 0.00, 1),
(4, DATE_SUB(CURRENT_DATE, INTERVAL 1 DAY), '09:00:00', '13:00:00', 'half_day', 4.00, 1);

-- ============================================
-- CREATE VIEWS FOR COMMON QUERIES
-- These views simplify data access for
-- frequently used queries
-- ============================================

-- View for employee task summary
CREATE VIEW employee_task_summary AS
SELECT 
    t.id,
    t.title,
    t.priority,
    t.status,
    t.due_date,
    t.progress_percentage,
    u.first_name,
    u.last_name,
    u.department,
    DATEDIFF(t.due_date, CURRENT_DATE) AS days_until_due
FROM tasks t
JOIN users u ON t.assigned_to = u.id
WHERE u.status = 'approved';

-- View for employee attendance summary
CREATE VIEW employee_attendance_summary AS
SELECT 
    a.id,
    a.attendance_date,
    a.check_in_time,
    a.check_out_time,
    a.status,
    a.work_hours,
    u.first_name,
    u.last_name,
    u.department
FROM attendance_records a
JOIN users u ON a.user_id = u.id
WHERE u.status = 'approved';

-- ============================================
-- CREATE STORED PROCEDURES
-- Reusable database procedures for
-- common operations
-- ============================================

DELIMITER //

-- Procedure to mark attendance
CREATE PROCEDURE mark_attendance(
    IN p_user_id INT,
    IN p_date DATE,
    IN p_status VARCHAR(20),
    IN p_check_in TIME,
    IN p_check_out TIME,
    IN p_notes TEXT,
    IN p_marked_by INT
)
BEGIN
    DECLARE work_hrs DECIMAL(4, 2) DEFAULT 0.00;
    
    IF p_check_in IS NOT NULL AND p_check_out IS NOT NULL THEN
        SET work_hrs = TIMESTAMPDIFF(MINUTE, p_check_in, p_check_out) / 60.0;
    END IF;
    
    INSERT INTO attendance_records (user_id, attendance_date, status, check_in_time, check_out_time, work_hours, notes, marked_by)
    VALUES (p_user_id, p_date, p_status, p_check_in, p_check_out, work_hrs, p_notes, p_marked_by)
    ON DUPLICATE KEY UPDATE
        status = p_status,
        check_in_time = p_check_in,
        check_out_time = p_check_out,
        work_hours = work_hrs,
        notes = p_notes,
        marked_by = p_marked_by,
        updated_at = CURRENT_TIMESTAMP;
END //

-- Procedure to get employee statistics
CREATE PROCEDURE get_employee_stats(IN p_user_id INT)
BEGIN
    SELECT 
        COUNT(CASE WHEN t.status = 'completed' THEN 1 END) AS completed_tasks,
        COUNT(CASE WHEN t.status = 'pending' THEN 1 END) AS pending_tasks,
        COUNT(CASE WHEN t.status = 'in_progress' THEN 1 END) AS ongoing_tasks,
        COUNT(CASE WHEN a.status = 'present' THEN 1 END) AS present_days,
        COUNT(CASE WHEN a.status = 'absent' THEN 1 END) AS absent_days,
        SUM(a.work_hours) AS total_work_hours
    FROM users u
    LEFT JOIN tasks t ON u.id = t.assigned_to
    LEFT JOIN attendance_records a ON u.id = a.user_id
    WHERE u.id = p_user_id;
END //

DELIMITER ;

-- ============================================
-- CREATE TRIGGERS
-- Automatic actions for data integrity
-- ============================================

DELIMITER //

-- Trigger to update user status when job application is approved
CREATE TRIGGER after_application_approval
AFTER UPDATE ON job_applications
FOR EACH ROW
BEGIN
    IF NEW.status = 'approved' AND OLD.status != 'approved' THEN
        UPDATE users SET status = 'approved' WHERE id = NEW.user_id;
    ELSEIF NEW.status = 'rejected' AND OLD.status != 'rejected' THEN
        UPDATE users SET status = 'rejected' WHERE id = NEW.user_id;
    END IF;
END //

DELIMITER ;

-- ============================================
-- END OF DATABASE SCHEMA
-- ============================================
