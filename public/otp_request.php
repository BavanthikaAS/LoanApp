<?php
/**
 * OTP Request Handler
 * 
 * This file handles OTP generation and sending via Twilio API
 * It creates new users or finds existing ones and sends OTP for verification
 */

require_once '../includes/auth.php';
require_once '../includes/sms_curl.php';

// Import Twilio namespace at the top
use Twilio\Rest\Client;

// Redirect if already logged in
if (Auth::isLoggedIn()) {
    Auth::redirectToDashboard();
}

$error_message = '';
$success_message = '';

// Handle OTP request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['request_otp'])) {
    $name = sanitizeInput($_POST['name']);
    $mobile = sanitizeInput($_POST['mobile']);
    
    // Validation
    if (empty($name) || empty($mobile)) {
        $error_message = "Please fill in all fields.";
    } else if (strlen($name) < 2) {
        $error_message = "Please enter a valid name.";
    } else if (!validateMobile($mobile)) {
        $error_message = "Please enter a valid 10-digit mobile number.";
    } else if (!Auth::validateUserMobileCombination($name, $mobile)) {
        $error_message = "The name provided does not match the registered name for this mobile number. Please enter the correct name or use a different mobile number.";
    } else {
        // Check if user exists or create new user
        $user = Auth::findUserByMobile($mobile);
        if ($user) {
            $user_id = $user['id'];
        } else {
            // Create new user
            $user_id = Auth::createUser($name, $mobile);
            if (!$user_id) {
                $error_message = "Failed to create user account.";
            }
        }
        
        // Generate OTP only if validation passed
        if (empty($error_message)) {
            $otp = random_int(100000, 999999);
        }
        
        if (empty($error_message) && isset($user_id)) {
            // Store OTP in database
            $db = getDB();
            $expiry_time = date('Y-m-d H:i:s', strtotime('+5 minutes'));
            
            // Delete any existing OTPs for this user to prevent multiple active OTPs
            $stmt = $db->prepare("DELETE FROM otp_verification WHERE user_id = ?");
            $stmt->bind_param("i", $user_id);
            $stmt->execute();
            
            // Clear any existing OTP session data for security
            unset($_SESSION['otp_user_id']);
            unset($_SESSION['otp_mobile']);
            unset($_SESSION['debug_otp']);
            unset($_SESSION['show_verification']);
            
            // Insert new OTP
            $stmt = $db->prepare("INSERT INTO otp_verification (user_id, otp_code, expiry_time) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $user_id, $otp, $expiry_time);
            
            if ($stmt->execute()) {
                // Try to send OTP via SMS using cURL method (PHP 8.0 compatible)
                $otp_sent = sendOTPViaCURL($mobile, $otp);
                
                // Set session data regardless of SMS success for testing
                $_SESSION['otp_user_id'] = $user_id;
                $_SESSION['otp_mobile'] = $mobile;
                $_SESSION['debug_otp'] = $otp; // Always set for testing
                
                if (env('APP_ENV') === 'development') {
                    // In development, always show OTP for testing
                    if ($otp_sent) {
                        $success_message = "✅ OTP sent successfully to $mobile! For testing: <strong>$otp</strong>";
                        header("Location: otp_verify.php");
                        exit();
                    } else {
                        $success_message = "📱 OTP generated for testing. Your OTP is: <strong>$otp</strong>";
                        $_SESSION['show_verification'] = true;
                    }
                } else {
                    // Production mode - but still show OTP for testing until SMS is fully configured
                    if ($otp_sent) {
                        $success_message = "✅ OTP sent successfully to your mobile number.";
                        header("Location: otp_verify.php");
                        exit();
                    } else {
                        // SMS failed, but show OTP for testing
                        $success_message = "⚠️ SMS service temporarily unavailable. For testing, your OTP is: <strong>$otp</strong>";
                        $_SESSION['show_verification'] = true;
                    }
                }
            } else {
                $error_message = "Failed to generate OTP. Please try again.";
            }
        }
    }
}

/**
 * Send OTP via Twilio API
 * 
 * @param string $mobile - Mobile number to send OTP to
 * @param string $otp - OTP code to send
 * @return boolean - Success status
 */
function sendOTPViaTwilio($mobile, $otp) {
    // Load environment variables
    require_once '../includes/env.php';
    
    // Get Twilio credentials from environment variables
    $twilio_sid = env('TWILIO_ACCOUNT_SID');
    $twilio_token = env('TWILIO_AUTH_TOKEN');
    $twilio_phone = env('TWILIO_PHONE_NUMBER'); // Format: +1234567890
    
    // Clean and format mobile number properly
    $clean_mobile = preg_replace('/[^0-9]/', '', $mobile);
    
    // Remove country code if already present
    if (substr($clean_mobile, 0, 2) === '91' && strlen($clean_mobile) > 10) {
        $clean_mobile = substr($clean_mobile, 2);
    }
    
    // Format to Indian number
    $to_number = '+91' . $clean_mobile;
    
    // Log OTP for debugging
    error_log("Generated OTP for $mobile (formatted: $to_number): $otp");
    
    // Check if credentials are configured
    if (empty($twilio_sid) || empty($twilio_token) || empty($twilio_phone)) {
        error_log("Twilio credentials not configured in .env file");
        error_log("SID: " . ($twilio_sid ? "Set" : "Missing"));
        error_log("Token: " . ($twilio_token ? "Set" : "Missing"));
        error_log("Phone: " . ($twilio_phone ? "Set" : "Missing"));
        
        // In development, show OTP but indicate SMS failed
        if (env('APP_ENV') === 'development') {
            error_log("Development mode: OTP for $to_number is $otp (Twilio not configured)");
            return false; // Return false to show error but display OTP for testing
        }
        
        return false;
    }
    
    // Check if we should actually send SMS (not just in development mode)
    $should_send_sms = (env('APP_ENV') !== 'development') || (env('FORCE_SMS_SEND') === 'true');
    
    if (!$should_send_sms) {
        error_log("Development mode: SMS bypassed. OTP for $to_number is $otp");
        return false; // Return false to trigger development mode display
    }
    
    try {
        // Include Twilio SDK
        require_once '../vendor/autoload.php';
        
        if (!class_exists('Twilio\\Rest\\Client')) {
            error_log("Twilio SDK not found. Please run: composer require twilio/sdk");
            return false;
        }
        
        $client = new Client($twilio_sid, $twilio_token);
        
        $message = "Your OTP for Loan Tracker login is: $otp. Valid for 5 minutes. Do not share with anyone.";
        
        error_log("Attempting to send SMS to: $to_number from: $twilio_phone");
        
        $result = $client->messages->create(
            $to_number,
            [
                'from' => $twilio_phone,
                'body' => $message
            ]
        );
        
        error_log("SMS sent successfully. Message SID: " . $result->sid);
        return true;
        
    } catch (Exception $e) {
        error_log("Twilio SMS Error: " . $e->getMessage());
        error_log("Error Code: " . $e->getCode());
        error_log("Error File: " . $e->getFile() . " Line: " . $e->getLine());
        
        // Log the OTP for debugging
        error_log("OTP for $to_number: $otp (SMS failed, check logs)");
        
        return false;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sending OTP - Loan Tracker</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        /* Dark Theme for OTP Request Page */
        .login-page {
            background: linear-gradient(135deg, #000000 0%, #111827 50%, #1f2937 100%) !important;
            min-height: 100vh;
        }
        
        .login-container h1, .login-container h4, .login-container h5 {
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
        
        .input-group-text {
            background: #374151 !important;
            border-color: #4b5563 !important;
            color: #9ca3af !important;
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
        
        small {
            color: #9ca3af !important;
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
    </style>
</head>
<body class="login-page">
    <div class="container-fluid h-100">
        <div class="row h-100">
            <div class="col-lg-6 offset-lg-3 d-flex align-items-center justify-content-center">
                <div class="login-container">
                    <div class="text-center mb-4">
                        <i class="fas fa-university fa-3x mb-3" style="color: #6b7280;"></i>
                        <h1 class="h4 mb-3" style="color: #ffffff;">OTP Request</h1>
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

                    <div class="card shadow">
                        <div class="card-body">
                            <form method="POST">
                                <div class="mb-3">
                                    <label for="name" class="form-label" style="color: #ffffff;">Full Name</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-user" style="color: #9ca3af;"></i></span>
                                        <input type="text" class="form-control" id="name" name="name" required 
                                               placeholder="Enter your full name" 
                                               value="<?php echo isset($_POST['name']) ? htmlspecialchars($_POST['name']) : ''; ?>">
                                    </div>
                                </div>
                                
                                <div class="mb-4">
                                    <label for="mobile" class="form-label" style="color: #ffffff;">Mobile Number</label>
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-phone" style="color: #9ca3af;"></i></span>
                                        <input type="tel" class="form-control" id="mobile" name="mobile" required 
                                               placeholder="Enter 10-digit mobile number" maxlength="10"
                                               value="<?php echo isset($_POST['mobile']) ? htmlspecialchars($_POST['mobile']) : ''; ?>">
                                    </div>
                                </div>
                                
                                <button type="submit" class="btn btn-primary w-100 mb-3" name="request_otp">
                                    <i class="fas fa-paper-plane me-2"></i>Send OTP
                                </button>
                            </form>
                            
                            <!-- Development Mode OTP Verification -->
                            <?php if (isset($_SESSION['show_verification']) && $_SESSION['show_verification']): ?>
                                <hr>
                                <h5 class="text-center mb-3" style="color: #ffffff;">
                                    <i class="fas fa-shield-alt me-2" style="color: #6b7280;"></i>Verify OTP
                                </h5>
                                
                                <form method="POST" action="otp_verify.php">
                                    <div class="mb-3">
                                        <label for="otp" class="form-label" style="color: #ffffff;">Enter OTP</label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-key" style="color: #9ca3af;"></i></span>
                                            <input type="text" class="form-control form-control-lg text-center" 
                                                   id="otp" name="otp" maxlength="6" placeholder="000000" 
                                                   autocomplete="one-time-code" required>
                                        </div>
                                        <small style="color: #9ca3af;">Your OTP: <?php echo $_SESSION['debug_otp'] ?? 'Not available'; ?></small>
                                    </div>
                                    
                                    <button type="submit" class="btn btn-success w-100 mb-3" name="verify_otp">
                                        <i class="fas fa-check me-2"></i>Verify OTP
                                    </button>
                                </form>
                            <?php endif; ?>
                            
                            <div class="text-center">
                                <a href="index.php" style="color: #9ca3af; text-decoration: none;">
                                    <i class="fas fa-arrow-left me-2" style="color: #6b7280;"></i>Back to Login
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
        // Mobile number validation
        document.getElementById('mobile').addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
            if (this.value.length > 10) {
                this.value = this.value.slice(0, 10);
            }
        });

        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const mobile = document.getElementById('mobile').value;
            const name = document.getElementById('name').value;
            
            if (mobile.length !== 10) {
                e.preventDefault();
                alert('Please enter a valid 10-digit mobile number.');
                return false;
            }
            
            if (name.trim().length < 2) {
                e.preventDefault();
                alert('Please enter a valid name.');
                return false;
            }
        });
    </script>
</body>
</html>