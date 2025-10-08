<?php
/**
 * Main Login Page
 * 
 * This is the entry point for the application
 * Users can choose between User Login (OTP) or Admin Login (Email/Password)
 */

require_once '../includes/auth.php';

// Handle logout BEFORE checking if logged in
if (isset($_GET['logout'])) {
    Auth::logout();
    $success_message = "You have been logged out successfully.";
}

// Clear any lingering OTP session data when user comes to login page
if (isset($_SESSION['otp_user_id']) || isset($_SESSION['otp_mobile']) || isset($_SESSION['debug_otp']) || isset($_SESSION['show_verification'])) {
    unset($_SESSION['otp_user_id']);
    unset($_SESSION['otp_mobile']);
    unset($_SESSION['debug_otp']);
    unset($_SESSION['show_verification']);
}

// Redirect if already logged in
if (Auth::isLoggedIn()) {
    Auth::redirectToDashboard();
}

$error_message = '';
$success_message = isset($success_message) ? $success_message : '';

// Handle admin login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    $email = sanitizeInput($_POST['email']);
    $password = $_POST['password'];
    
    if (empty($email) || empty($password)) {
        $error_message = "Please fill in all fields.";
    } else if (!validateEmail($email)) {
        $error_message = "Please enter a valid email address.";
    } else {
        $user = Auth::validateAdminLogin($email, $password);
        if ($user) {
            Auth::login($user);
            Auth::redirectToDashboard();
        } else {
            $error_message = "Invalid credentials or account not active.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Loan Tracking - Login</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <!-- PWA Manifest -->
    <link rel="manifest" href="../assets/manifest.json">
    <meta name="theme-color" content="#007bff">
    
    <!-- PWA Meta Tags -->
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">
    <meta name="apple-mobile-web-app-title" content="Loan Tracker">
    
    <style>
        /* Enhanced Dark Theme Styles for Index Page */
        .login-page {
            background: linear-gradient(135deg, #000000 0%, #111827 50%, #1f2937 100%) !important;
            min-height: 100vh;
        }
        
        .login-container .text-center h1,
        .login-container .text-center h5 {
            color: #f3f4f6 !important;
        }
        
        .login-container .text-center p,
        .login-container .text-muted {
            color: #9ca3af !important;
        }
        
        .login-container .fas.fa-university {
            color: #6b7280 !important;
        }
        
        .card {
            background: #1f2937 !important;
            border: 1px solid #374151 !important;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.5) !important;
        }
        
        .nav-tabs .nav-link {
            color: #d1d5db !important;
            background: transparent !important;
            border-color: #374151 !important;
        }
        
        .nav-tabs .nav-link.active {
            color: #f3f4f6 !important;
            background: #374151 !important;
            border-color: #6b7280 !important;
        }
        
        .form-label {
            color: #e5e7eb !important;
        }
        
        .input-group-text {
            background: #374151 !important;
            border-color: #4b5563 !important;
            color: #9ca3af !important;
        }
        
        .form-control {
            background: #111827 !important;
            border-color: #4b5563 !important;
            color: #f3f4f6 !important;
        }
        
        .form-control:focus {
            background: #111827 !important;
            border-color: #6b7280 !important;
            color: #f3f4f6 !important;
            box-shadow: 0 0 0 0.2rem rgba(107, 114, 128, 0.25) !important;
        }
        
        .form-control::placeholder {
            color: #6b7280 !important;
        }
        
        .btn-outline-secondary {
            border-color: #4b5563 !important;
            color: #9ca3af !important;
        }
        
        .btn-outline-secondary:hover {
            background: #4b5563 !important;
            border-color: #6b7280 !important;
            color: #f3f4f6 !important;
        }
        
        .app-features h6 {
            color: #e5e7eb !important;
        }
        
        .app-features small {
            color: #9ca3af !important;
        }
        
        .app-features .fas {
            color: #6b7280 !important;
        }
        
        /* Alert styling for dark theme */
        .alert {
            border: none !important;
            border-left: 4px solid !important;
        }
        
        .alert-danger {
            background: rgba(75, 85, 99, 0.2) !important;
            color: #f3f4f6 !important;
            border-left-color: #ef4444 !important;
        }
        
        .alert-success {
            background: rgba(75, 85, 99, 0.2) !important;
            color: #f3f4f6 !important;
            border-left-color: #10b981 !important;
        }
    </style>
</head>
<body class="login-page">`
    <div class="container-fluid h-100">
        <div class="row h-100">
            <div class="col-12 d-flex align-items-center justify-content-center">
                <div class="login-container">
                    <div class="text-center mb-5">
                        <i class="fas fa-university fa-4x mb-3" style="color: #6b7280;"></i>
                        <h1 class="h3 mb-3" style="color: #f3f4f6;">Loan Utilization Tracker</h1>
                        <p style="color: #9ca3af;">Secure document management and verification system</p>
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

                    <!-- Login Options -->
                    <div class="card shadow-lg">
                        <div class="card-body">
                            <!-- Navigation Tabs -->
                            <ul class="nav nav-tabs nav-justified mb-4" id="loginTabs" role="tablist">
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link active" id="user-tab" data-bs-toggle="tab" data-bs-target="#user-login" type="button" role="tab" style="color: #ffffff;">
                                        <i class="fas fa-mobile-alt me-2" style="color: #6b7280;"></i>User Login
                                    </button>
                                </li>
                                <li class="nav-item" role="presentation">
                                    <button class="nav-link" id="admin-tab" data-bs-toggle="tab" data-bs-target="#admin-login" type="button" role="tab" style="color: #ffffff;">
                                        <i class="fas fa-user-shield me-2" style="color: #6b7280;"></i>Admin Login
                                    </button>
                                </li>
                            </ul>

                            <div class="tab-content" id="loginTabsContent">
                                <!-- User Login Tab -->
                                <div class="tab-pane fade show active" id="user-login" role="tabpanel">
                                    <div class="text-center mb-4">
                                        <h5 style="color: #f3f4f6;">Login with Mobile Number</h5>
                                        <p style="color: #9ca3af;">We'll send you an OTP to verify</p>
                                    </div>
                                    
                                    <form id="userLoginForm" action="otp_request.php" method="POST">
                                        <div class="mb-3">
                                            <label for="user_name" class="form-label" style="color: #ffffff;">Full Name</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="fas fa-user" style="color: #9ca3af;"></i></span>
                                                <input type="text" class="form-control" id="user_name" name="name" required 
                                                       placeholder="Enter your full name">
                                            </div>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <label for="user_mobile" class="form-label" style="color: #ffffff;">Mobile Number</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="fas fa-phone" style="color: #9ca3af;"></i></span>
                                                <input type="tel" class="form-control" id="user_mobile" name="mobile" required 
                                                       placeholder="Enter 10-digit mobile number" maxlength="10">
                                            </div>
                                        </div>
                                        
                                        <button type="submit" class="btn btn-primary w-100" name="request_otp">
                                            <i class="fas fa-paper-plane me-2"></i>Send OTP
                                        </button>
                                    </form>
                                </div>

                                <!-- Admin Login Tab -->
                                <div class="tab-pane fade" id="admin-login" role="tabpanel">
                                    <div class="text-center mb-4">
                                        <h5 style="color: #f3f4f6;">Admin Portal</h5>
                                        <p style="color: #9ca3af;">Login with your admin credentials</p>
                                    </div>
                                    
                                    <form method="POST">
                                        <div class="mb-3">
                                            <label for="admin_email" class="form-label" style="color: #ffffff;">Email Address</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="fas fa-envelope" style="color: #9ca3af;"></i></span>
                                                <input type="email" class="form-control" id="admin_email" name="email" required
                                                       placeholder="admin@example.com" value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                                            </div>
                                        </div>
                                        
                                        <div class="mb-4">
                                            <label for="admin_password" class="form-label" style="color: #ffffff;">Password</label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="fas fa-lock" style="color: #9ca3af;"></i></span>
                                                <input type="password" class="form-control" id="admin_password" name="password" required
                                                       placeholder="Enter your password">
                                                <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                            </div>
                                        </div>
                                        
                                        <button type="submit" class="btn btn-success w-100" name="admin_login">
                                            <i class="fas fa-sign-in-alt me-2"></i>Login as Admin
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- App Features -->
                    <div class="row mt-5 text-center app-features">
                        <div class="col-md-4">
                            <i class="fas fa-shield-alt fa-2x mb-2" style="color: #6b7280;"></i>
                            <h6 style="color: #e5e7eb;">Secure Upload</h6>
                            <small style="color: #9ca3af;">End-to-end encrypted document uploads</small>
                        </div>
                        <div class="col-md-4">
                            <i class="fas fa-robot fa-2x mb-2" style="color: #6b7280;"></i>
                            <h6 style="color: #e5e7eb;">AI Validation</h6>
                            <small style="color: #9ca3af;">Automatic document verification</small>
                        </div>
                        <div class="col-md-4">
                            <i class="fas fa-wifi fa-2x mb-2" style="color: #6b7280;"></i>
                            <h6 style="color: #e5e7eb;">Works Offline</h6>
                            <small style="color: #9ca3af;">Upload even without internet</small>
                        </div>
                    </div>
                </div>
            </div>
            
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Custom JS -->
    <script src="../assets/js/app.js"></script>
    
    <script>
        // Password toggle functionality
        document.getElementById('togglePassword').addEventListener('click', function() {
            const password = document.getElementById('admin_password');
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            
            // Toggle icon
            this.innerHTML = type === 'password' ? '<i class="fas fa-eye"></i>' : '<i class="fas fa-eye-slash"></i>';
        });

        // Mobile number validation
        document.getElementById('user_mobile').addEventListener('input', function() {
            this.value = this.value.replace(/[^0-9]/g, '');
            if (this.value.length > 10) {
                this.value = this.value.slice(0, 10);
            }
        });

        // Form validation
        document.getElementById('userLoginForm').addEventListener('submit', function(e) {
            const mobile = document.getElementById('user_mobile').value;
            const name = document.getElementById('user_name').value;
            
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

        // Register service worker for PWA functionality
        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function() {
                navigator.serviceWorker.register('service-worker.js')
                .then(function(registration) {
                    console.log('ServiceWorker registration successful');
                })
                .catch(function(err) {
                    console.log('ServiceWorker registration failed: ', err);
                });
            });
        }
    </script>
</body>
</html>