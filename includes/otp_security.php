<?php
/**
 * OTP Security Logger
 * 
 * This file contains functions to log and monitor OTP attempts for security
 */

require_once __DIR__ . '/db.php';

class OTPSecurity {
    
    /**
     * Log OTP attempt (success or failure)
     */
    public static function logOTPAttempt($user_id, $mobile, $entered_otp, $is_success, $ip_address = null) {
        $db = getDB();
        
        if (!$ip_address) {
            $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        }
        
        $stmt = $db->prepare("INSERT INTO otp_logs (user_id, mobile, entered_otp, is_success, ip_address, attempt_time) VALUES (?, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("issis", $user_id, $mobile, $entered_otp, $is_success, $ip_address);
        $stmt->execute();
    }
    
    /**
     * Check if IP has too many failed attempts recently
     */
    public static function checkIPAttempts($ip_address, $limit = 10, $timeframe = 3600) {
        $db = getDB();
        
        $stmt = $db->prepare("SELECT COUNT(*) as failed_count FROM otp_logs WHERE ip_address = ? AND is_success = 0 AND attempt_time > DATE_SUB(NOW(), INTERVAL ? SECOND)");
        $stmt->bind_param("si", $ip_address, $timeframe);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        
        return $result['failed_count'] >= $limit;
    }
    
    /**
     * Check if mobile number has too many failed attempts
     */
    public static function checkMobileAttempts($mobile, $limit = 5, $timeframe = 1800) {
        $db = getDB();
        
        $stmt = $db->prepare("SELECT COUNT(*) as failed_count FROM otp_logs WHERE mobile = ? AND is_success = 0 AND attempt_time > DATE_SUB(NOW(), INTERVAL ? SECOND)");
        $stmt->bind_param("si", $mobile, $timeframe);
        $stmt->execute();
        $result = $stmt->get_result()->fetch_assoc();
        
        return $result['failed_count'] >= $limit;
    }
    
    /**
     * Clean up old logs (older than 30 days)
     */
    public static function cleanupOldLogs() {
        $db = getDB();
        
        $stmt = $db->prepare("DELETE FROM otp_logs WHERE attempt_time < DATE_SUB(NOW(), INTERVAL 30 DAY)");
        $stmt->execute();
        
        return $stmt->affected_rows;
    }
    
    /**
     * Get recent suspicious activity
     */
    public static function getSuspiciousActivity($hours = 24) {
        $db = getDB();
        
        $stmt = $db->prepare("
            SELECT 
                ip_address,
                mobile,
                COUNT(*) as failed_attempts,
                MAX(attempt_time) as last_attempt
            FROM otp_logs 
            WHERE is_success = 0 
            AND attempt_time > DATE_SUB(NOW(), INTERVAL ? HOUR)
            GROUP BY ip_address, mobile
            HAVING failed_attempts >= 3
            ORDER BY failed_attempts DESC, last_attempt DESC
        ");
        $stmt->bind_param("i", $hours);
        $stmt->execute();
        
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}

/**
 * Helper function to create OTP logs table if it doesn't exist
 */
function createOTPLogsTable() {
    $db = getDB();
    
    $sql = "CREATE TABLE IF NOT EXISTS otp_logs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT,
        mobile VARCHAR(15) NOT NULL,
        entered_otp VARCHAR(6) NOT NULL,
        is_success TINYINT(1) DEFAULT 0,
        ip_address VARCHAR(45) NOT NULL,
        attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        
        INDEX idx_mobile (mobile),
        INDEX idx_ip_address (ip_address),
        INDEX idx_attempt_time (attempt_time),
        INDEX idx_is_success (is_success)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    return $db->query($sql);
}

// Create the table when this file is included
createOTPLogsTable();
?>