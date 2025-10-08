<?php
/**
 * OTP Verification Handler
 * 
 * This file handles OTP verification and user login
 * After successful verification, user is logged in and redirected to dashboard
 */

require_once '../includes/auth.php';
require_once '../includes/otp_security.php';

// Redirect if already logged in
if (Auth::isLoggedIn()) {
    Auth::redirectToDashboard();
}

// Check if OTP session data exists
if (!isset($_SESSION['otp_user_id']) || !isset($_SESSION['otp_mobile'])) {
    // Clean up any expired OTPs
    Auth::cleanupExpiredOTPs();
    header("Location: index.php");
    exit();
}

// Clean up expired OTPs on page load
Auth::cleanupExpiredOTPs();

$error_message = '';
$success_message = '';
$user_id = $_SESSION['otp_user_id'];
$mobile = $_SESSION['otp_mobile'];

// Handle OTP verification
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_otp'])) {
    $entered_otp = sanitizeInput($_POST['otp']);
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    
    // Check for suspicious activity
    if (OTPSecurity::checkIPAttempts($ip_address)) {
        $error_message = "Too many failed attempts from your IP address. Please try again later.";
    } else if (OTPSecurity::checkMobileAttempts($mobile)) {
        $error_message = "Too many failed attempts for this mobile number. Please try again in 30 minutes.";
    } else if (empty($entered_otp)) {
        $error_message = "Please enter the OTP.";
    } else if (strlen($entered_otp) !== 6) {
        $error_message = "OTP must be 6 digits.";
    } else {
        // Verify OTP from database
        $db = getDB();
        $current_time = date('Y-m-d H:i:s');
        
        $stmt = $db->prepare("SELECT id, otp_code FROM otp_verification WHERE user_id = ? AND otp_code = ? AND expiry_time > ? AND is_verified = 0");
        $stmt->bind_param("iss", $user_id, $entered_otp, $current_time);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            // OTP is valid, mark as verified and invalidate immediately
            $otp_record = $result->fetch_assoc();
            
            // Mark this OTP as verified and delete all other OTPs for this user
            $stmt = $db->prepare("UPDATE otp_verification SET is_verified = 1, attempts = attempts + 1 WHERE id = ?");
            $stmt->bind_param("i", $otp_record['id']);
            $stmt->execute();
            
            // Delete all other OTPs for this user to prevent reuse
            $stmt = $db->prepare("DELETE FROM otp_verification WHERE user_id = ? AND id != ?");
            $stmt->bind_param("ii", $user_id, $otp_record['id']);
            $stmt->execute();
            
            // Get user data and login
            $stmt = $db->prepare("SELECT id, name, email, mobile, role FROM users WHERE id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            $user_result = $stmt->get_result();
            
            if ($user_result->num_rows === 1) {
                $user_data = $user_result->fetch_assoc();
                
                // Clear ALL OTP-related session data completely
                unset($_SESSION['otp_user_id']);
                unset($_SESSION['otp_mobile']);
                unset($_SESSION['debug_otp']);
                unset($_SESSION['show_verification']);
                
                // Log successful attempt
                OTPSecurity::logOTPAttempt($user_id, $mobile, $entered_otp, 1, $ip_address);
                
                // Login user with fresh session
                Auth::login($user_data);
                
                // Regenerate session ID for security
                session_regenerate_id(true);
                
                Auth::redirectToDashboard();
            }
        } else {
            // Invalid OTP - increment attempts for security tracking
            $stmt = $db->prepare("UPDATE otp_verification SET attempts = attempts + 1 WHERE user_id = ? AND expiry_time > ?");
            $stmt->bind_param("is", $user_id, $current_time);
            $stmt->execute();
            
            // Log failed attempt
            OTPSecurity::logOTPAttempt($user_id, $mobile, $entered_otp, 0, $ip_address);
            
            $error_message = "Invalid or expired OTP. Please try again.";
        }
    }
}

// Handle resend OTP
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend_otp'])) {
    // Check if too many recent attempts
    $stmt = $db->prepare("SELECT COUNT(*) as attempt_count FROM otp_verification WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $attempt_result = $stmt->get_result()->fetch_assoc();
    
    if ($attempt_result['attempt_count'] >= 5) {
        $error_message = "Too many OTP requests. Please wait for 1 hour before requesting again.";
    } else {
        // Generate new OTP
        $new_otp = random_int(100000, 999999);
        $expiry_time = date('Y-m-d H:i:s', strtotime('+5 minutes'));
        
        // Delete all existing OTPs for this user
        $stmt = $db->prepare("DELETE FROM otp_verification WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        
        // Insert new OTP
        $stmt = $db->prepare("INSERT INTO otp_verification (user_id, otp_code, expiry_time) VALUES (?, ?, ?)");
        $stmt->bind_param("iss", $user_id, $new_otp, $expiry_time);
        
        if ($stmt->execute()) {
            // Send OTP via Twilio (reuse function from otp_request.php)
            require_once 'otp_request.php';
            $otp_sent = sendOTPViaTwilio($mobile, $new_otp);
            
            if ($otp_sent) {
                $_SESSION['debug_otp'] = $new_otp; // For development only - remove in production
                $success_message = "New OTP sent successfully!";
            } else {
                $error_message = "Failed to send OTP. Please try again.";
            }
        } else {
            $error_message = "Failed to generate new OTP.";
        }
    }
}

// Get remaining time for current OTP
function getRemainingOTPTime($user_id) {
    $db = getDB();
    $current_time = date('Y-m-d H:i:s');
    
    $stmt = $db->prepare("SELECT expiry_time FROM otp_verification WHERE user_id = ? AND is_verified = 0 ORDER BY created_at DESC LIMIT 1");
    $stmt->bind_param("i", $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 1) {
        $otp_data = $result->fetch_assoc();
        $expiry_timestamp = strtotime($otp_data['expiry_time']);
        $current_timestamp = strtotime($current_time);
        
        $remaining_seconds = $expiry_timestamp - $current_timestamp;
        return max(0, $remaining_seconds);
    }
    
    return 0;
}

$remaining_time = getRemainingOTPTime($user_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify OTP - Loan Tracker</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        /* Dark Theme for OTP Verify Page */
        .login-page {
            background: linear-gradient(135deg, #000000 0%, #111827 50%, #1f2937 100%) !important;
            min-height: 100vh;
        }
        
        .login-container h1, .login-container h4, .login-container p {
            color: #ffffff !important;
        }
        
        .card {
            background: #1f2937 !important;
            border: 1px solid #374151 !important;
            color: #ffffff !important;
        }
        
        .form-label {
            color: #ffffff !important;
        }
        
        .form-control {
            background: #111827 !important;
            border-color: #4b5563 !important;
            color: #ffffff !important;
        }
        
        .form-control:focus {
            background: #111827 !important;
            border-color: #6b7280 !important;
            color: #ffffff !important;
            box-shadow: 0 0 0 0.2rem rgba(107, 114, 128, 0.25) !important;
        }
        
        .form-control::placeholder {
            color: #6b7280 !important;
        }
        
        .text-muted {
            color: #9ca3af !important;
        }
        
        .text-danger {
            color: #ef4444 !important;
        }
        
        .alert {
            border: none !important;
            border-left: 4px solid !important;
        }
        
        .alert-success {
            background: rgba(16, 185, 129, 0.2) !important;
            color: #ffffff !important;
            border-left-color: #10b981 !important;
        }
        
        .alert-danger {
            background: rgba(239, 68, 68, 0.2) !important;
            color: #ffffff !important;
            border-left-color: #ef4444 !important;
        }
        
        .alert-info {
            background: rgba(107, 114, 128, 0.2) !important;
            color: #ffffff !important;
            border-left-color: #6b7280 !important;
        }
        
        .fas {
            color: #6b7280 !important;
        }
        
        a {
            color: #9ca3af !important;
        }
        
        a:hover {
            color: #d1d5db !important;
        }
        
        strong {
            color: #ffffff !important;
        }
    </style>
</head>
<body class="login-page">
    <div class="container-fluid h-100">
        <div class="row h-100">
            <div class="col-lg-6 offset-lg-3 d-flex align-items-center justify-content-center">
                <div class="login-container">
                    <div class="text-center mb-4">
                        <i class="fas fa-mobile-alt fa-3x mb-3" style="color: #6b7280;"></i>
                        <h1 class="h4 mb-2" style="color: #ffffff;">Verify OTP</h1>
                        <p style="color: #9ca3af;">We've sent a 6-digit code to <strong style="color: #ffffff;"><?php echo substr($mobile, 0, 3) . 'XXX' . substr($mobile, -3); ?></strong></p>
                    </div>

                    <!-- Alert Messages -->
                    <?php if (!empty($error_message)): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i>
                            <?php echo $error_message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($success_message)): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php echo $success_message; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Development Debug Info -->
                    <?php if (isset($_SESSION['debug_otp']) && env('APP_ENV') === 'development'): ?>
                        <div class="alert alert-info alert-dismissible fade show" role="alert">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Development Mode:</strong> Your OTP is <strong><?php echo $_SESSION['debug_otp']; ?></strong>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <div class="card shadow">
                        <div class="card-body">
                            <form method="POST" id="otpForm">
                                <div class="mb-4">
                                    <label for="otp" class="form-label text-center d-block" style="color: #ffffff;">Enter 6-digit OTP</label>
                                    <div class="otp-input-container">
                                        <input type="text" class="form-control form-control-lg text-center" 
                                               id="otp" name="otp" maxlength="6" placeholder="000000" 
                                               style="background-color: #374151; color: #ffffff; border: 1px solid #4b5563; letter-spacing: 0.3em;"
                                               autocomplete="one-time-code" required>
                                    </div>
                                </div>
                                
                                <!-- Timer Display -->
                                <div class="text-center mb-3">
                                    <div id="timer" style="color: #9ca3af;">
                                        <?php if ($remaining_time > 0): ?>
                                            <i class="fas fa-clock me-2"></i>OTP expires in: <span id="countdown"><?php echo gmdate("i:s", $remaining_time); ?></span>
                                        <?php else: ?>
                                            <span style="color: #ef4444;"><i class="fas fa-exclamation-triangle me-2"></i>OTP has expired</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn btn-primary w-100 mb-3" name="verify_otp" id="verifyBtn">
                                    <i class="fas fa-check me-2"></i>Verify OTP
                                </button>
                            </form>
                            
                            <!-- Resend OTP -->
                            <div class="text-center">
                                <p class="mb-2" style="color: #9ca3af;">Didn't receive the code?</p>
                                <form method="POST" class="d-inline">
                                    <button type="submit" class="btn btn-link p-0" name="resend_otp" id="resendBtn" style="color: #6b7280;">
                                        <i class="fas fa-redo me-2"></i>Resend OTP
                                    </button>
                                </form>
                            </div>
                            
                            <hr style="border-color: #4b5563;">
                            
                            <div class="text-center">
                                <a href="index.php" style="color: #9ca3af;">
                                    <i class="fas fa-arrow-left me-2"></i>Back to Login
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        // OTP input validation
        document.getElementById('otp').addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
            if (this.value.length > 6) {
                this.value = this.value.slice(0, 6);
            }
        });

        // Countdown timer
        let remainingTime = <?php echo $remaining_time; ?>;
        
        function updateCountdown() {
            if (remainingTime <= 0) {
                document.getElementById('timer').innerHTML = '<span class="text-danger"><i class="fas fa-exclamation-triangle me-2"></i>OTP has expired</span>';
                document.getElementById('verifyBtn').disabled = true;
                document.getElementById('resendBtn').disabled = false;
                return;
            }
            
            const minutes = Math.floor(remainingTime / 60);
            const seconds = remainingTime % 60;
            const timeString = `${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
            
            document.getElementById('countdown').textContent = timeString;
            remainingTime--;
        }

        // Update countdown every second
        if (remainingTime > 0) {
            const timer = setInterval(updateCountdown, 1000);
            updateCountdown(); // Initial call
        }

        // Auto-submit form when OTP is complete
        document.getElementById('otp').addEventListener('input', function() {
            if (this.value.length === 6) {
                // Small delay to allow user to see the complete OTP
                setTimeout(() => {
                    document.getElementById('otpForm').submit();
                }, 500);
            }
        });

        // Focus OTP input on page load
        window.addEventListener('load', function() {
            document.getElementById('otp').focus();
        });

        // Handle paste event for OTP
        document.getElementById('otp').addEventListener('paste', function(e) {
            e.preventDefault();
            const paste = (e.clipboardData || window.clipboardData).getData('text');
            const otpValue = paste.replace(/[^0-9]/g, '').slice(0, 6);
            this.value = otpValue;
            
            if (otpValue.length === 6) {
                setTimeout(() => {
                    document.getElementById('otpForm').submit();
                }, 500);
            }
        });
    </script>
</body>
</html>