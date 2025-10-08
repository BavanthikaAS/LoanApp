<?php
/**
 * Authentication and Session Management
 * 
 * This file handles user authentication, session management, and role-based access control
 */

session_start();
require_once __DIR__ . '/db.php';

class Auth {
    
    /**
     * Start a user session after successful login
     */
    public static function login($user_data) {
        $_SESSION['user_id'] = $user_data['id'];
        $_SESSION['user_name'] = $user_data['name'];
        $_SESSION['user_email'] = $user_data['email'];
        $_SESSION['user_mobile'] = $user_data['mobile'];
        $_SESSION['user_role'] = $user_data['role'];
        $_SESSION['login_time'] = time();
        
        // Regenerate session ID for security
        session_regenerate_id(true);
    }
    
    /**
     * Check if user is logged in
     */
    public static function isLoggedIn() {
        return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
    }
    
    /**
     * Get current logged in user data
     */
    public static function getUser() {
        if (self::isLoggedIn()) {
            return [
                'id' => $_SESSION['user_id'],
                'name' => $_SESSION['user_name'],
                'email' => $_SESSION['user_email'],
                'mobile' => $_SESSION['user_mobile'],
                'role' => $_SESSION['user_role']
            ];
        }
        return null;
    }
    
    /**
     * Check if user has specific role
     */
    public static function hasRole($role) {
        return self::isLoggedIn() && $_SESSION['user_role'] === $role;
    }
    
    /**
     * Check if user is super admin
     */
    public static function isSuperAdmin() {
        return self::hasRole('superadmin');
    }
    
    /**
     * Check if user is admin (includes super admin)
     */
    public static function isAdmin() {
        return self::hasRole('admin') || self::hasRole('superadmin');
    }
    
    /**
     * Check if user is regular user
     */
    public static function isUser() {
        return self::hasRole('user');
    }
    
    /**
     * Logout user and destroy session
     */
    public static function logout() {
        // Clear all session variables
        $_SESSION = [];
        
        // Delete the session cookie
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params["path"], $params["domain"],
                $params["secure"], $params["httponly"]
            );
        }
        
        // Destroy the session
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        
        // Start a new session to ensure clean state
        session_start();
    }
    
    /**
     * Redirect to appropriate dashboard based on user role
     */
    public static function redirectToDashboard() {
        if (!self::isLoggedIn()) {
            self::redirect('index.php');
            return;
        }
        
        switch ($_SESSION['user_role']) {
            case 'superadmin':
                self::redirect('superadmin_dashboard.php');
                break;
            case 'admin':
                self::redirect('admin_dashboard.php');
                break;
            case 'user':
                self::redirect('user_dashboard.php');
                break;
            default:
                self::logout();
                self::redirect('index.php');
        }
    }
    
    /**
     * Redirect to login if not authenticated
     */
    public static function requireLogin() {
        if (!self::isLoggedIn()) {
            self::redirect('index.php');
            exit();
        }
    }
    
    /**
     * Require specific role or redirect
     */
    public static function requireRole($role) {
        self::requireLogin();
        if (!self::hasRole($role)) {
            self::redirectToDashboard();
            exit();
        }
    }
    
    /**
     * Require admin role (admin or superadmin)
     */
    public static function requireAdmin() {
        self::requireLogin();
        if (!self::isAdmin()) {
            self::redirectToDashboard();
            exit();
        }
    }
    
    /**
     * Redirect helper function
     */
    public static function redirect($url) {
        header("Location: $url");
        exit();
    }
    
    /**
     * Validate admin login credentials
     */
    public static function validateAdminLogin($email, $password) {
        $db = getDB();
        
        // Prepare statement to prevent SQL injection
        $stmt = $db->prepare("SELECT id, name, email, mobile, password, role, status FROM users WHERE email = ? AND role IN ('admin', 'superadmin') AND status = 'active'");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $user = $result->fetch_assoc();
            
            // Verify password using password_verify
            if (password_verify($password, $user['password'])) {
                return $user;
            }
        }
        
        return false;
    }
    
    /**
     * Find user by mobile number
     */
    public static function findUserByMobile($mobile) {
        $db = getDB();
        
        $stmt = $db->prepare("SELECT id, name, email, mobile, role, status FROM users WHERE mobile = ? AND status = 'active'");
        $stmt->bind_param("s", $mobile);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            return $result->fetch_assoc();
        }
        
        return false;
    }
    
    /**
     * Create new user (for OTP registration)
     */
    public static function createUser($name, $mobile) {
        $db = getDB();
        
        // Check if user already exists
        if (self::findUserByMobile($mobile)) {
            return false; // User already exists
        }
        
        $stmt = $db->prepare("INSERT INTO users (name, mobile, role, status) VALUES (?, ?, 'user', 'active')");
        $stmt->bind_param("ss", $name, $mobile);
        
        if ($stmt->execute()) {
            return $db->insert_id;
        }
        
        return false;
    }
    
    /**
     * Clean up expired OTPs from database
     */
    public static function cleanupExpiredOTPs() {
        $db = getDB();
        $current_time = date('Y-m-d H:i:s');
        
        // Delete all expired OTPs
        $stmt = $db->prepare("DELETE FROM otp_verification WHERE expiry_time < ?");
        $stmt->bind_param("s", $current_time);
        $stmt->execute();
        
        return $stmt->affected_rows;
    }
    
    /**
     * Clear all OTP-related session data
     */
    public static function clearOTPSession() {
        unset($_SESSION['otp_user_id']);
        unset($_SESSION['otp_mobile']);
        unset($_SESSION['debug_otp']);
        unset($_SESSION['show_verification']);
    }
    
    /**
     * Validate user and mobile combination
     */
    public static function validateUserMobileCombination($name, $mobile) {
        $user = self::findUserByMobile($mobile);
        if ($user) {
            // Case-insensitive name comparison
            return strtolower(trim($user['name'])) === strtolower(trim($name));
        }
        return true; // New user, validation passes
    }
    
    /**
     * Generate CSRF token
     */
    public static function generateCSRFToken() {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
    
    /**
     * Verify CSRF token
     */
    public static function verifyCSRFToken($token) {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }
}

/**
 * Security helper functions
 */

/**
 * Sanitize input data
 */
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Validate email format
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

/**
 * Validate mobile number (basic validation)
 */
function validateMobile($mobile) {
    // Remove all non-digit characters
    $mobile = preg_replace('/[^0-9]/', '', $mobile);
    
    // Check if it's 10 digits (adjust based on your country requirements)
    return strlen($mobile) >= 10 && strlen($mobile) <= 15;
}
?>