-- Loan Tracking Application Database Setup
-- 
-- This file contains all the necessary SQL commands to set up the database
-- Run these commands in your MySQL database to create the required tables

-- Create the database (if not exists)
CREATE DATABASE
IF NOT EXISTS loan_tracking_db CHARACTER
SET utf8mb4
COLLATE utf8mb4_unicode_ci;

-- Use the database
USE loan_tracking_db;

-- ===============================================
-- Users Table
-- Stores all user accounts (superadmin, admin, user)
-- ===============================================
CREATE TABLE
IF NOT EXISTS users
(
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR
(255) NOT NULL,
    email VARCHAR
(255) UNIQUE DEFAULT NULL,
    mobile VARCHAR
(15) UNIQUE DEFAULT NULL,
    password VARCHAR
(255) DEFAULT NULL,
    role ENUM
('superadmin', 'admin', 'user') DEFAULT 'user',
    status ENUM
('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON
UPDATE CURRENT_TIMESTAMP,
    
    -- Indexes for better performance
    INDEX idx_email (email),
    INDEX idx_mobile (mobile),
    INDEX idx_role (role),
    INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===============================================
-- OTP Verification Table
-- Stores OTP codes for mobile verification
-- ===============================================
CREATE TABLE
IF NOT EXISTS otp_verification
(
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    otp_code VARCHAR
(6) NOT NULL,
    expiry_time TIMESTAMP NOT NULL,
    is_verified TINYINT
(1) DEFAULT 0,
    attempts INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    -- Foreign key constraint
    FOREIGN KEY
(user_id) REFERENCES users
(id) ON
DELETE CASCADE,
    
    -- Indexes
    INDEX idx_user_id (user_id),
    INDEX idx_otp_code
(otp_code),
    INDEX idx_expiry_time
(expiry_time),
    INDEX idx_is_verified
(is_verified)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===============================================
-- Uploads Table
-- Stores all uploaded documents and their metadata
-- ===============================================
CREATE TABLE
IF NOT EXISTS uploads
(
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    file_path VARCHAR
(500) NOT NULL,
    file_name VARCHAR
(255) NOT NULL,
    file_type VARCHAR
(100) NOT NULL,
    file_size BIGINT DEFAULT NULL,
    geo_location TEXT DEFAULT NULL,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    ai_result TEXT DEFAULT NULL,
    ai_confidence DECIMAL
(5,2) DEFAULT NULL,
    status ENUM
('pending', 'approved', 'rejected') DEFAULT 'pending',
    admin_notes TEXT DEFAULT NULL,
    admin_id INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON
UPDATE CURRENT_TIMESTAMP,
    
    -- Foreign key constraints
    FOREIGN KEY
(user_id) REFERENCES users
(id) ON
DELETE CASCADE,
    FOREIGN KEY (admin_id)
REFERENCES users
(id) ON
DELETE
SET NULL
,
    
    -- Indexes for better performance
    INDEX idx_user_id
(user_id),
    INDEX idx_status
(status),
    INDEX idx_created_at
(created_at),
    INDEX idx_file_type
(file_type),
    INDEX idx_admin_id
(admin_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===============================================
-- Audit Log Table (Optional - for tracking changes)
-- Stores all important system activities
-- ===============================================
CREATE TABLE
IF NOT EXISTS audit_log
(
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    action VARCHAR
(100) NOT NULL,
    table_name VARCHAR
(50) DEFAULT NULL,
    record_id INT DEFAULT NULL,
    old_values JSON DEFAULT NULL,
    new_values JSON DEFAULT NULL,
    ip_address VARCHAR
(45) DEFAULT NULL,
    user_agent TEXT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    
    -- Foreign key
    FOREIGN KEY
(user_id) REFERENCES users
(id) ON
DELETE
SET NULL
,
    
    -- Indexes
    INDEX idx_user_id
(user_id),
    INDEX idx_action
(action),
    INDEX idx_table_name
(table_name),
    INDEX idx_created_at
(created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===============================================
-- Settings Table (Optional - for system configuration)
-- Stores application settings and configurations
-- ===============================================
CREATE TABLE
IF NOT EXISTS settings
(
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR
(100) UNIQUE NOT NULL,
    setting_value TEXT DEFAULT NULL,
    setting_type ENUM
('string', 'integer', 'boolean', 'json') DEFAULT 'string',
    description TEXT DEFAULT NULL,
    is_public TINYINT
(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON
UPDATE CURRENT_TIMESTAMP,
    
    -- Index
    INDEX idx_setting_key (setting_key),
    INDEX idx_is_public (is_public)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ===============================================
-- Default Data Insertion
-- ===============================================

-- Insert default Super Admin
-- Password: 'password' (hashed with password_hash())
-- IMPORTANT: Change this password immediately after first login
INSERT INTO users
    (name, email, password, role, status)
VALUES
    ('Super Admin', 'superadmin@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'superadmin', 'active')
ON DUPLICATE KEY
UPDATE 
    name = VALUES
(name),
    role = VALUES
(role),
    status = VALUES
(status);

-- Insert sample admin (optional)
INSERT INTO users
    (name, email, password, role, status)
VALUES
    ('System Admin', 'admin@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active')
ON DUPLICATE KEY
UPDATE 
    name = VALUES
(name),
    role = VALUES
(role),
    status = VALUES
(status);

-- Insert default system settings
INSERT INTO settings
    (setting_key, setting_value, setting_type, description, is_public)
VALUES
    ('app_name', 'Loan Utilization Tracker', 'string', 'Application name', 1),
    ('app_version', '1.0.0', 'string', 'Application version', 1),
    ('max_file_size', '10485760', 'integer', 'Maximum file upload size in bytes (10MB)', 0),
    ('allowed_file_types', '["image/jpeg","image/png","image/gif","video/mp4","application/pdf"]', 'json', 'Allowed file types for upload', 0),
    ('otp_expiry_minutes', '5', 'integer', 'OTP expiry time in minutes', 0),
    ('max_login_attempts', '5', 'integer', 'Maximum login attempts before lockout', 0),
    ('ai_validation_enabled', 'true', 'boolean', 'Enable AI validation for uploads', 0),
    ('offline_support_enabled', 'true', 'boolean', 'Enable offline functionality', 0),
    ('maintenance_mode', 'false', 'boolean', 'Enable maintenance mode', 0),
    ('email_notifications', 'true', 'boolean', 'Enable email notifications', 0)
ON DUPLICATE KEY
UPDATE setting_value = VALUES
(setting_value);

-- ===============================================
-- Views for Reporting (Optional)
-- ===============================================

-- View for upload statistics
CREATE OR REPLACE VIEW upload_stats AS
SELECT
    u.role,
    COUNT(up.id) as total_uploads,
    COUNT(CASE WHEN up.status = 'pending' THEN 1 END) as pending_uploads,
    COUNT(CASE WHEN up.status = 'approved' THEN 1 END) as approved_uploads,
    COUNT(CASE WHEN up.status = 'rejected' THEN 1 END) as rejected_uploads,
    AVG(up.file_size) as avg_file_size,
    MAX(up.created_at) as latest_upload
FROM users u
    LEFT JOIN uploads up ON u.id = up.user_id
WHERE u.role = 'user'
GROUP BY u.role;

-- View for admin activity
CREATE OR REPLACE VIEW admin_activity AS
SELECT
    a.id as admin_id,
    a.name as admin_name,
    a.email as admin_email,
    COUNT(up.id) as documents_reviewed,
    COUNT(CASE WHEN up.status = 'approved' THEN 1 END) as documents_approved,
    COUNT(CASE WHEN up.status = 'rejected' THEN 1 END) as documents_rejected,
    MAX(up.updated_at) as last_activity
FROM users a
    LEFT JOIN uploads up ON a.id = up.admin_id
WHERE a.role IN ('admin', 'superadmin')
GROUP BY a.id, a.name, a.email;

-- ===============================================
-- Stored Procedures (Optional)
-- ===============================================

-- Procedure to clean up expired OTPs
DELIMITER $$
CREATE PROCEDURE CleanupExpiredOTPs()
BEGIN
    DELETE FROM otp_verification 
    WHERE expiry_time < NOW()
        AND is_verified = 0;

    SELECT ROW_COUNT() as deleted_otps;
    END$$
DELIMITER
;

-- Procedure to get user dashboard statistics
DELIMITER $$
CREATE PROCEDURE GetUserDashboardStats(IN userId INT)
BEGIN
    SELECT
        COUNT(*) as total_uploads,
        COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_uploads,
        COUNT(CASE WHEN status = 'approved' THEN 1 END) as approved_uploads,
        COUNT(CASE WHEN status = 'rejected' THEN 1 END) as rejected_uploads,
        SUM(file_size) as total_storage_used,
        MAX(created_at) as last_upload_date
    FROM uploads
    WHERE user_id = userId;
    END$$
DELIMITER
;

-- Procedure to get admin dashboard statistics
DELIMITER $$
CREATE PROCEDURE GetAdminDashboardStats()
BEGIN
    SELECT
        (SELECT COUNT(*)
        FROM users
        WHERE role = 'user') as total_users,
        (SELECT COUNT(*)
        FROM uploads) as total_uploads,
        (SELECT COUNT(*)
        FROM uploads
        WHERE status = 'pending') as pending_review,
        (SELECT COUNT(*)
        FROM uploads
        WHERE DATE(created_at) = CURDATE()) as today_uploads,
        (SELECT COUNT(*)
        FROM uploads
        WHERE ai_result IS NOT NULL) as ai_processed,
        (SELECT AVG(TIMESTAMPDIFF(HOUR, created_at, updated_at))
        FROM uploads
        WHERE status != 'pending') as avg_processing_time
    FROM DUAL;
    END$$
DELIMITER
;

-- ===============================================
-- Triggers for Audit Logging (Optional)
-- ===============================================

-- Trigger for uploads table changes
DELIMITER $$
CREATE TRIGGER uploads_audit_trigger 
AFTER
UPDATE ON uploads
FOR EACH ROW
BEGIN
    IF NEW.status != OLD.status THEN
    INSERT INTO audit_log
        (user_id, action, table_name, record_id, old_values, new_values, created_at)
    VALUES
        (
            NEW.admin_id,
            'STATUS_UPDATE',
            'uploads',
            NEW.id,
            JSON_OBJECT('status', OLD.status, 'admin_notes', OLD.admin_notes),
            JSON_OBJECT('status', NEW.status, 'admin_notes', NEW.admin_notes),
            NOW()
        );
END
IF;
END$$
DELIMITER ;

-- ===============================================
-- Indexes for Performance Optimization
-- ===============================================

-- Additional composite indexes for common queries
ALTER TABLE uploads ADD INDEX idx_user_status (user_id, status);
ALTER TABLE uploads ADD INDEX idx_status_created (status, created_at);
ALTER TABLE uploads ADD INDEX idx_admin_updated (admin_id, updated_at);

-- Full-text search index for admin notes (if needed)
-- ALTER TABLE uploads ADD FULLTEXT INDEX idx_admin_notes_fulltext (admin_notes);

-- ===============================================
-- Database Maintenance Events (Optional)
-- ===============================================

-- Event to clean up old OTPs automatically
-- SET GLOBAL event_scheduler = ON;

-- CREATE EVENT IF NOT EXISTS cleanup_otps
-- ON SCHEDULE EVERY 1 HOUR
-- DO
--   CALL CleanupExpiredOTPs();

-- Event to clean up old audit logs (keep last 90 days)
-- CREATE EVENT IF NOT EXISTS cleanup_audit_logs
-- ON SCHEDULE EVERY 1 DAY
-- DO
--   DELETE FROM audit_log WHERE created_at < DATE_SUB(NOW(), INTERVAL 90 DAY);

-- ===============================================
-- Database Information Query
-- ===============================================

-- Query to check database setup
SELECT
    'Database Setup Complete' as status,
    (SELECT COUNT(*)
    FROM information_schema.tables
    WHERE table_schema = 'loan_tracking_db') as tables_created,
    (SELECT COUNT(*)
    FROM users
    WHERE role = 'superadmin') as superadmin_count,
    (SELECT COUNT(*)
    FROM settings) as settings_count,
    NOW() as setup_time;

-- Show all tables created
SHOW TABLES;

-- Show table structures (uncomment to view)
-- DESCRIBE users;
-- DESCRIBE otp_verification;  
-- DESCRIBE uploads;
-- DESCRIBE audit_log;
-- DESCRIBE settings;

COMMIT;

-- ===============================================
-- Post-Setup Instructions
-- ===============================================

/*
DATABASE SETUP COMPLETED SUCCESSFULLY!

Next Steps:
1. Update database credentials in includes/db.php
2. Change the default super admin password
3. Configure Twilio credentials in otp_request.php  
4. Set up AI API keys in ai_validate.php
5. Test the database connection
6. Create your first admin user via super admin dashboard

Security Notes:
- The default super admin password is 'password' - CHANGE IT IMMEDIATELY
- All passwords are hashed using PHP's password_hash() function
- Regular users authenticate via mobile OTP
- Enable SSL/HTTPS in production

For any issues, check the README.md file or contact support.
*/

-- Add missing upload_time column to uploads table
ALTER TABLE uploads ADD upload_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP;