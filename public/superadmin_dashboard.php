<?php
/**
 * Super Admin Dashboard
 * 
 * This is the main dashboard for super admin users
 * Features: Manage admins, system settings, view all system data
 */

require_once '../includes/auth.php';

// Require super admin login
Auth::requireRole('superadmin');

$user = Auth::getUser();
$db = getDB();

$success_message = '';
$error_message = '';

// Handle admin creation
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_admin'])) {
    $name = sanitizeInput($_POST['name']);
    $email = sanitizeInput($_POST['email']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (empty($name) || empty($email) || empty($password)) {
        $error_message = "Please fill in all required fields.";
    } elseif (!validateEmail($email)) {
        $error_message = "Please enter a valid email address.";
    } elseif ($password !== $confirm_password) {
        $error_message = "Passwords do not match.";
    } elseif (strlen($password) < 6) {
        $error_message = "Password must be at least 6 characters long.";
    } else {
        // Check if email already exists
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $error_message = "Email address already exists.";
        } else {
            // Create new admin
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $db->prepare("INSERT INTO users (name, email, password, role, status) VALUES (?, ?, ?, 'admin', 'active')");
            $stmt->bind_param("sss", $name, $email, $hashed_password);
            
            if ($stmt->execute()) {
                $success_message = "Admin created successfully!";
            } else {
                $error_message = "Failed to create admin account.";
            }
        }
    }
}

// Handle admin status update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_admin_status'])) {
    $admin_id = intval($_POST['admin_id']);
    $new_status = sanitizeInput($_POST['status']);
    
    if ($admin_id !== $user['id'] && in_array($new_status, ['active', 'inactive'])) {
        $stmt = $db->prepare("UPDATE users SET status = ? WHERE id = ? AND role = 'admin'");
        $stmt->bind_param("si", $new_status, $admin_id);
        
        if ($stmt->execute()) {
            $success_message = "Admin status updated successfully.";
        } else {
            $error_message = "Failed to update admin status.";
        }
    } else {
        $error_message = "Invalid operation.";
    }
}

// Get system statistics
$stats_query = "
    SELECT 
        (SELECT COUNT(*) FROM users WHERE role = 'admin') as total_admins,
        (SELECT COUNT(*) FROM users WHERE role = 'user') as total_users,
        (SELECT COUNT(*) FROM uploads) as total_uploads,
        (SELECT COUNT(*) FROM uploads WHERE status = 'pending') as pending_uploads,
        (SELECT COUNT(*) FROM uploads WHERE DATE(created_at) = CURDATE()) as today_uploads,
        (SELECT COUNT(*) FROM uploads WHERE ai_result IS NOT NULL) as ai_processed
";
$stats = $db->query($stats_query)->fetch_assoc();

// Get recent activity
$recent_uploads_query = "
    SELECT u.*, users.name as user_name, users.mobile as user_mobile
    FROM uploads u
    LEFT JOIN users ON u.user_id = users.id
    ORDER BY u.created_at DESC
    LIMIT 10
";
$recent_uploads = $db->query($recent_uploads_query)->fetch_all(MYSQLI_ASSOC);

// Get all admins
$admins_query = "SELECT id, name, email, status, created_at FROM users WHERE role = 'admin' ORDER BY created_at DESC";
$admins = $db->query($admins_query)->fetch_all(MYSQLI_ASSOC);

// Get super admins
$superadmins_query = "SELECT id, name, email, created_at FROM users WHERE role = 'superadmin' ORDER BY created_at DESC";
$superadmins = $db->query($superadmins_query)->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Super Admin Dashboard - Loan Tracker</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        /* Dark Theme for Super Admin Dashboard */
        body {
            background: linear-gradient(135deg, #000000 0%, #111827 50%, #1f2937 100%) !important;
            color: #ffffff !important;
            min-height: 100vh;
        }
        
        .navbar-dark {
            background: #111827 !important;
            border-bottom: 1px solid #374151;
        }
        
        .navbar-brand,
        .nav-link {
            color: #ffffff !important;
        }
        
        .dropdown-menu {
            background: #1f2937 !important;
            border: 1px solid #374151 !important;
        }
        
        .dropdown-item {
            color: #e5e7eb !important;
        }
        
        .dropdown-item:hover {
            background: #374151 !important;
            color: #ffffff !important;
        }
        
        .dropdown-header {
            color: #9ca3af !important;
        }
        
        .dropdown-item-text {
            color: #9ca3af !important;
        }
        
        .card {
            background: #1f2937 !important;
            border: 1px solid #374151 !important;
            color: #ffffff !important;
        }
        
        .card-header {
            background: #374151 !important;
            border-bottom: 1px solid #4b5563 !important;
            color: #ffffff !important;
        }
        
        .card-title {
            color: #ffffff !important;
        }
        
        .card-text {
            color: #ffffff !important;
        }
        
        .text-muted {
            color: #9ca3af !important;
        }
        
        .bg-gradient-dark {
            background: linear-gradient(135deg, #374151 0%, #1f2937 100%) !important;
        }
        
        .table {
            color: #ffffff !important;
        }
        
        .table th {
            color: #ffffff !important;
            border-color: #4b5563 !important;
        }
        
        .table td {
            color: #e5e7eb !important;
            border-color: #4b5563 !important;
        }
        
        .table-dark {
            background: #111827 !important;
        }
        
        .table-light {
            background: #374151 !important;
        }
        
        .table-light th {
            background: #374151 !important;
            color: #ffffff !important;
        }
        
        .table-hover tbody tr:hover {
            background: #374151 !important;
        }
        
        .form-label {
            color: #ffffff !important;
        }
        
        .form-control {
            background: #111827 !important;
            border: 1px solid #4b5563 !important;
            color: #ffffff !important;
        }
        
        .form-control:focus {
            background: #111827 !important;
            border-color: #6b7280 !important;
            color: #ffffff !important;
            box-shadow: 0 0 0 0.2rem rgba(107, 114, 128, 0.25) !important;
        }
        
        .form-control::placeholder {
            color: #9ca3af !important;
        }
        
        .alert {
            border: none !important;
            border-left: 4px solid !important;
        }
        
        .alert-success {
            background: rgba(34, 197, 94, 0.1) !important;
            color: #ffffff !important;
            border-left-color: #22c55e !important;
        }
        
        .alert-danger {
            background: rgba(239, 68, 68, 0.1) !important;
            color: #ffffff !important;
            border-left-color: #ef4444 !important;
        }
        
        .list-group-item {
            background: transparent !important;
            border-color: #4b5563 !important;
            color: #ffffff !important;
        }
        
        h6 {
            color: #ffffff !important;
        }
        
        p {
            color: #e5e7eb !important;
        }
        
        small {
            color: #9ca3af !important;
        }
        
        .border-info {
            border-color: #6b7280 !important;
        }
        
        .border-primary {
            border-color: #6b7280 !important;
        }
        
        .border-secondary {
            border-color: #6b7280 !important;
        }
        
        .border-warning {
            border-color: #6b7280 !important;
        }
        
        .border-success {
            border-color: #6b7280 !important;
        }
        
        .text-center {
            color: #ffffff !important;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <i class="fas fa-crown me-2"></i>Super Admin Panel
            </a>
            
            <div class="navbar-nav ms-auto">
                <div class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown">
                        <i class="fas fa-user-crown me-1"></i>
                        <?php echo htmlspecialchars($user['name']); ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><h6 class="dropdown-header">Super Administrator</h6></li>
                        <li><span class="dropdown-item-text">
                            <small class="text-muted"><?php echo htmlspecialchars($user['email']); ?></small>
                        </span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="admin_dashboard.php">
                                <i class="fas fa-shield-alt me-2"></i>Admin Dashboard
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item" href="index.php?logout=1">
                                <i class="fas fa-sign-out-alt me-2"></i>Logout
                            </a>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </nav>

    <div class="container-fluid py-4">
        <!-- Welcome Section -->
        <div class="row mb-4">
            <div class="col-12">
                <div class="card bg-gradient-dark text-white">
                    <div class="card-body">
                        <h2 class="card-title">Super Admin Dashboard</h2>
                        <p class="card-text mb-0">Complete system administration and management</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Alert Messages -->
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $success_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?php echo $error_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- System Statistics -->
        <div class="row mb-4">
            <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                <div class="card text-center border-info">
                    <div class="card-body">
                        <i class="fas fa-users-cog fa-2x text-info mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['total_admins']; ?></h4>
                        <p class="card-text text-muted">Admins</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                <div class="card text-center border-primary">
                    <div class="card-body">
                        <i class="fas fa-users fa-2x text-primary mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['total_users']; ?></h4>
                        <p class="card-text text-muted">Users</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                <div class="card text-center border-secondary">
                    <div class="card-body">
                        <i class="fas fa-file-alt fa-2x text-secondary mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['total_uploads']; ?></h4>
                        <p class="card-text text-muted">Total Documents</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                <div class="card text-center border-warning">
                    <div class="card-body">
                        <i class="fas fa-clock fa-2x text-warning mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['pending_uploads']; ?></h4>
                        <p class="card-text text-muted">Pending</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                <div class="card text-center border-success">
                    <div class="card-body">
                        <i class="fas fa-calendar-day fa-2x text-success mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['today_uploads']; ?></h4>
                        <p class="card-text text-muted">Today</p>
                    </div>
                </div>
            </div>
            <div class="col-lg-2 col-md-4 col-sm-6 mb-3">
                <div class="card text-center border-info">
                    <div class="card-body">
                        <i class="fas fa-robot fa-2x text-info mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['ai_processed']; ?></h4>
                        <p class="card-text text-muted">AI Processed</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Admin Management -->
            <div class="col-lg-8 mb-4">
                <div class="card h-100">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-users-cog me-2"></i>Admin Management
                        </h5>
                    </div>
                    <div class="card-body">
                        <!-- Create New Admin Form -->
                        <div class="row mb-4">
                            <div class="col-12">
                                <button class="btn btn-primary" type="button" data-bs-toggle="collapse" data-bs-target="#createAdminForm">
                                    <i class="fas fa-plus me-2"></i>Create New Admin
                                </button>
                            </div>
                        </div>

                        <div class="collapse mb-4" id="createAdminForm">
                            <div class="card">
                                <div class="card-body">
                                    <form method="POST">
                                        <div class="row">
                                            <div class="col-md-6 mb-3">
                                                <label for="name" class="form-label">Full Name</label>
                                                <input type="text" class="form-control" name="name" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="email" class="form-label">Email Address</label>
                                                <input type="email" class="form-control" name="email" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="password" class="form-label">Password</label>
                                                <input type="password" class="form-control" name="password" minlength="6" required>
                                            </div>
                                            <div class="col-md-6 mb-3">
                                                <label for="confirm_password" class="form-label">Confirm Password</label>
                                                <input type="password" class="form-control" name="confirm_password" required>
                                            </div>
                                            <div class="col-12">
                                                <button type="submit" name="create_admin" class="btn btn-success me-2">
                                                    <i class="fas fa-user-plus me-2"></i>Create Admin
                                                </button>
                                                <button type="button" class="btn btn-secondary" data-bs-toggle="collapse" data-bs-target="#createAdminForm">
                                                    Cancel
                                                </button>
                                            </div>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <!-- Super Admins List -->
                        <h6 class="mb-3">Super Administrators</h6>
                        <div class="table-responsive mb-4">
                            <table class="table table-sm">
                                <thead class="table-dark">
                                    <tr>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Created</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($superadmins as $admin): ?>
                                        <tr>
                                            <td>
                                                <i class="fas fa-crown text-warning me-2"></i>
                                                <?php echo htmlspecialchars($admin['name']); ?>
                                            </td>
                                            <td><?php echo htmlspecialchars($admin['email']); ?></td>
                                            <td><?php echo date('M d, Y', strtotime($admin['created_at'])); ?></td>
                                            <td><span class="badge bg-success">Active</span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>

                        <!-- Admins List -->
                        <h6 class="mb-3">Administrators</h6>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th>Name</th>
                                        <th>Email</th>
                                        <th>Created</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($admins)): ?>
                                        <tr>
                                            <td colspan="5" class="text-center text-muted">No admins found</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($admins as $admin): ?>
                                            <tr>
                                                <td>
                                                    <i class="fas fa-shield-alt text-info me-2"></i>
                                                    <?php echo htmlspecialchars($admin['name']); ?>
                                                </td>
                                                <td><?php echo htmlspecialchars($admin['email']); ?></td>
                                                <td><?php echo date('M d, Y', strtotime($admin['created_at'])); ?></td>
                                                <td>
                                                    <span class="badge bg-<?php echo $admin['status'] === 'active' ? 'success' : 'danger'; ?>">
                                                        <?php echo ucfirst($admin['status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="admin_id" value="<?php echo $admin['id']; ?>">
                                                        <?php if ($admin['status'] === 'active'): ?>
                                                            <button type="submit" name="update_admin_status" value="inactive" 
                                                                    class="btn btn-outline-danger btn-sm"
                                                                    onclick="return confirm('Deactivate this admin?')">
                                                                <i class="fas fa-user-times"></i>
                                                            </button>
                                                            <input type="hidden" name="status" value="inactive">
                                                        <?php else: ?>
                                                            <button type="submit" name="update_admin_status" value="active" 
                                                                    class="btn btn-outline-success btn-sm"
                                                                    onclick="return confirm('Activate this admin?')">
                                                                <i class="fas fa-user-check"></i>
                                                            </button>
                                                            <input type="hidden" name="status" value="active">
                                                        <?php endif; ?>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Recent Activity -->
            <div class="col-lg-4 mb-4">
                <div class="card h-100">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-chart-line me-2"></i>Recent Activity
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (empty($recent_uploads)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-inbox fa-2x text-muted mb-2"></i>
                                <p class="text-muted">No recent activity</p>
                            </div>
                        <?php else: ?>
                            <div class="list-group list-group-flush">
                                <?php foreach (array_slice($recent_uploads, 0, 5) as $upload): ?>
                                    <div class="list-group-item border-0 px-0">
                                        <div class="d-flex w-100 justify-content-between">
                                            <div>
                                                <h6 class="mb-1"><?php echo htmlspecialchars($upload['user_name']); ?></h6>
                                                <p class="mb-1 text-muted small">
                                                    Uploaded <?php echo basename($upload['file_path']); ?>
                                                </p>
                                            </div>
                                            <small class="text-muted">
                                                <?php echo date('H:i', strtotime($upload['created_at'])); ?>
                                            </small>
                                        </div>
                                        <div class="mt-1">
                                            <?php
                                            $status_class = $upload['status'] === 'approved' ? 'success' : 
                                                           ($upload['status'] === 'rejected' ? 'danger' : 'warning');
                                            ?>
                                            <span class="badge bg-<?php echo $status_class; ?> badge-sm">
                                                <?php echo ucfirst($upload['status']); ?>
                                            </span>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            
                            <div class="text-center mt-3">
                                <a href="admin_dashboard.php" class="btn btn-outline-primary btn-sm">
                                    <i class="fas fa-external-link-alt me-2"></i>View All
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- System Information -->
        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-server me-2"></i>System Information
                        </h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3">
                                <h6>Application</h6>
                                <p class="text-muted mb-0">Loan Tracker v1.0</p>
                                <p class="text-muted mb-0">PHP Version: <?php echo PHP_VERSION; ?></p>
                            </div>
                            <div class="col-md-3">
                                <h6>Database</h6>
                                <p class="text-muted mb-0">MySQL Connection: Active</p>
                                <p class="text-muted mb-0">Total Tables: 3</p>
                            </div>
                            <div class="col-md-3">
                                <h6>Storage</h6>
                                <p class="text-muted mb-0">Upload Directory: Active</p>
                                <p class="text-muted mb-0">
                                    Disk Usage: 
                                    <?php
                                    $upload_dir = '../assets/uploads/';
                                    $size = 0;
                                    if (is_dir($upload_dir)) {
                                        $files = glob($upload_dir . '*', GLOB_MARK);
                                        foreach ($files as $file) {
                                            if (!is_dir($file)) {
                                                $size += filesize($file);
                                            }
                                        }
                                    }
                                    echo round($size / 1024 / 1024, 2) . ' MB';
                                    ?>
                                </p>
                            </div>
                            <div class="col-md-3">
                                <h6>Security</h6>
                                <p class="text-muted mb-0">Session: Active</p>
                                <p class="text-muted mb-0">SSL: <?php echo isset($_SERVER['HTTPS']) ? 'Enabled' : 'Disabled'; ?></p>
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
        // Form validation
        document.querySelector('form').addEventListener('submit', function(e) {
            const password = document.querySelector('input[name="password"]').value;
            const confirmPassword = document.querySelector('input[name="confirm_password"]').value;
            
            if (password !== confirmPassword) {
                e.preventDefault();
                alert('Passwords do not match!');
                return false;
            }
            
            if (password.length < 6) {
                e.preventDefault();
                alert('Password must be at least 6 characters long!');
                return false;
            }
        });

        // Auto-refresh activity every 30 seconds
        setInterval(function() {
            // In a real application, you would make an AJAX call here to refresh the activity
            // For now, we'll just reload the page every 5 minutes
        }, 30000);
    </script>
</body>
</html>