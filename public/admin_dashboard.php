<?php
/**
 * Admin Dashboard
 * 
 * This is the main dashboard for admin users
 * Features: View all uploads, manage user submissions, approve/reject documents
 */

require_once '../includes/auth.php';

// Require admin login (includes superadmin)
Auth::requireAdmin();

$user = Auth::getUser();
$db = getDB();

// Handle admin actions
$success_message = '';
$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_status'])) {
        $upload_id = intval($_POST['upload_id']);
        $new_status = sanitizeInput($_POST['status']);
        $admin_notes = sanitizeInput($_POST['admin_notes']);
        
        if (in_array($new_status, ['pending', 'approved', 'rejected'])) {
            $stmt = $db->prepare("UPDATE uploads SET status = ?, admin_notes = ? WHERE id = ?");
            $stmt->bind_param("ssi", $new_status, $admin_notes, $upload_id);
            
            if ($stmt->execute()) {
                $success_message = "Upload status updated successfully.";
            } else {
                $error_message = "Failed to update status.";
            }
        }
    }
    
    if (isset($_POST['bulk_action'])) {
        $action = sanitizeInput($_POST['bulk_action']);
        $selected_uploads = isset($_POST['selected_uploads']) ? $_POST['selected_uploads'] : [];
        
        if (!empty($selected_uploads) && in_array($action, ['approve', 'reject', 'pending'])) {
            $placeholders = str_repeat('?,', count($selected_uploads) - 1) . '?';
            $stmt = $db->prepare("UPDATE uploads SET status = ? WHERE id IN ($placeholders)");
            
            // Prepare parameters for binding
            $status = $action === 'approve' ? 'approved' : ($action === 'reject' ? 'rejected' : 'pending');
            $params = array_merge([$status], $selected_uploads);
            $types = 's' . str_repeat('i', count($selected_uploads));
            
            // Use call_user_func_array for bind_param with variable arguments
            $refs = [];
            foreach ($params as $key => $value) {
                $refs[$key] = &$params[$key];
            }
            array_unshift($refs, $types);
            call_user_func_array([$stmt, 'bind_param'], $refs);
            
            if ($stmt->execute()) {
                $count = $stmt->affected_rows;
                $success_message = "Updated $count uploads successfully.";
            } else {
                $error_message = "Failed to perform bulk action.";
            }
        }
    }
}

// Get filter parameters
$status_filter = isset($_GET['status']) ? sanitizeInput($_GET['status']) : '';
$date_filter = isset($_GET['date']) ? sanitizeInput($_GET['date']) : '';
$search_query = isset($_GET['search']) ? sanitizeInput($_GET['search']) : '';

// Build WHERE clause for filters
$where_conditions = [];
$params = [];
$param_types = '';

if (!empty($status_filter)) {
    $where_conditions[] = "u.status = ?";
    $params[] = $status_filter;
    $param_types .= 's';
}

if (!empty($date_filter)) {
    $where_conditions[] = "DATE(u.created_at) = ?";
    $params[] = $date_filter;
    $param_types .= 's';
}

if (!empty($search_query)) {
    $where_conditions[] = "(users.name LIKE ? OR users.mobile LIKE ?)";
    $params[] = "%$search_query%";
    $params[] = "%$search_query%";
    $param_types .= 'ss';
}

$where_clause = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';

// Get uploads with user information
$query = "
    SELECT u.*, users.name as user_name, users.mobile as user_mobile, users.email as user_email
    FROM uploads u
    LEFT JOIN users ON u.user_id = users.id
    $where_clause
    ORDER BY u.created_at DESC
    LIMIT 100
";

$stmt = $db->prepare($query);
if (!empty($params)) {
    $stmt->bind_param($param_types, ...$params);
}
$stmt->execute();
$uploads = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get statistics
$stats_query = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        COUNT(DISTINCT user_id) as total_users
    FROM uploads
";
$stats = $db->query($stats_query)->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Loan Tracker</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <style>
        /* Dark Theme for Admin Dashboard */
        body {
            background: linear-gradient(135deg, #000000 0%, #111827 50%, #1f2937 100%) !important;
            color: #ffffff !important;
            min-height: 100vh;
        }
        
        .navbar {
            background: linear-gradient(135deg, #000000 0%, #1f2937 100%) !important;
        }
        
        .navbar-brand, .nav-link {
            color: #ffffff !important;
        }
        
        .card {
            background: #1f2937 !important;
            border: 1px solid #374151 !important;
            color: #ffffff !important;
        }
        
        .card-header {
            background: #111827 !important;
            border-bottom: 1px solid #374151 !important;
            color: #ffffff !important;
        }
        
        .card-title {
            color: #ffffff !important;
        }
        
        .card-text {
            color: #d1d5db !important;
        }
        
        .text-muted {
            color: #9ca3af !important;
        }
        
        .bg-gradient-success {
            background: linear-gradient(135deg, #1f2937 0%, #374151 100%) !important;
        }
        
        .form-control, .form-select {
            background: #111827 !important;
            border: 1px solid #4b5563 !important;
            color: #ffffff !important;
        }
        
        .form-control:focus, .form-select:focus {
            background: #111827 !important;
            border-color: #6b7280 !important;
            color: #ffffff !important;
            box-shadow: 0 0 0 0.2rem rgba(107, 114, 128, 0.25) !important;
        }
        
        .form-label {
            color: #ffffff !important;
        }
        
        .table {
            background: #1f2937 !important;
            color: #ffffff !important;
        }
        
        .table thead th {
            background: #111827 !important;
            color: #ffffff !important;
            border-color: #374151 !important;
        }
        
        .table tbody td {
            border-color: #374151 !important;
            color: #d1d5db !important;
        }
        
        .dropdown-menu {
            background: #1f2937 !important;
            border: 1px solid #374151 !important;
        }
        
        .dropdown-item {
            color: #d1d5db !important;
        }
        
        .dropdown-item:hover {
            background: #374151 !important;
            color: #ffffff !important;
        }
        
        .dropdown-header {
            color: #ffffff !important;
        }
        
        .dropdown-item-text {
            color: #9ca3af !important;
        }
        
        .badge {
            color: #000000 !important;
        }
        
        .badge.bg-warning {
            background: #f59e0b !important;
        }
        
        .badge.bg-success {
            background: #10b981 !important;
        }
        
        .badge.bg-danger {
            background: #ef4444 !important;
        }
        
        .badge.bg-secondary {
            background: #6b7280 !important;
        }
        
        .btn-outline-primary {
            border-color: #6b7280 !important;
            color: #6b7280 !important;
        }
        
        .btn-outline-primary:hover {
            background: #6b7280 !important;
            border-color: #6b7280 !important;
            color: #ffffff !important;
        }
        
        .fas {
            color: #6b7280 !important;
        }
        
        .modal-content {
            background: #1f2937 !important;
            color: #ffffff !important;
        }
        
        .modal-header {
            background: #111827 !important;
            border-bottom: 1px solid #374151 !important;
        }
        
        .modal-footer {
            background: #111827 !important;
            border-top: 1px solid #374151 !important;
        }
        
        .input-group-text {
            background: #374151 !important;
            border-color: #4b5563 !important;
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
        
        .text-success {
            color: #10b981 !important;
        }
        
        .text-warning {
            color: #f59e0b !important;
        }
        
        .text-danger {
            color: #ef4444 !important;
        }
        
        .text-secondary {
            color: #6b7280 !important;
        }
        
        h1, h2, h3, h4, h5, h6 {
            color: #ffffff !important;
        }
        
        p {
            color: #d1d5db !important;
        }
        
        small {
            color: #9ca3af !important;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, #000000 0%, #1f2937 100%);">
        <div class="container-fluid">
            <a class="navbar-brand" href="#" style="color: #ffffff;">
                <i class="fas fa-shield-alt me-2" style="color: #6b7280;"></i>Admin Panel
            </a>
            
            <div class="navbar-nav ms-auto">
                <div class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" style="color: #ffffff;">
                        <i class="fas fa-user-shield me-1" style="color: #6b7280;"></i>
                        <?php echo htmlspecialchars($user['name']); ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><h6 class="dropdown-header" style="color: #ffffff;">Administrator</h6></li>
                        <li><span class="dropdown-item-text">
                            <small style="color: #9ca3af;"><?php echo htmlspecialchars($user['email']); ?></small>
                        </span></li>
                        <li><hr class="dropdown-divider"></li>
                        <?php if (Auth::isSuperAdmin()): ?>
                        <li>
                            <a class="dropdown-item" href="superadmin_dashboard.php" style="color: #d1d5db;">
                                <i class="fas fa-crown me-2" style="color: #6b7280;"></i>Super Admin Panel
                            </a>
                        </li>
                        <li><hr class="dropdown-divider"></li>
                        <?php endif; ?>
                        <li>
                            <a class="dropdown-item" href="index.php?logout=1" style="color: #d1d5db;">
                                <i class="fas fa-sign-out-alt me-2" style="color: #6b7280;"></i>Logout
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
                <div class="card" style="background: linear-gradient(135deg, #1f2937 0%, #374151 100%); color: #ffffff;">
                    <div class="card-body">
                        <h2 class="card-title" style="color: #ffffff;">Admin Dashboard</h2>
                        <p class="card-text mb-0" style="color: #d1d5db;">Manage user uploads and document verification</p>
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

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card text-center border-primary">
                    <div class="card-body">
                        <i class="fas fa-file-alt fa-2x text-primary mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['total']; ?></h4>
                        <p class="card-text text-muted">Total Documents</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card text-center border-warning">
                    <div class="card-body">
                        <i class="fas fa-clock fa-2x text-warning mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['pending']; ?></h4>
                        <p class="card-text text-muted">Pending Review</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card text-center border-success">
                    <div class="card-body">
                        <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['approved']; ?></h4>
                        <p class="card-text text-muted">Approved</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card text-center border-danger">
                    <div class="card-body">
                        <i class="fas fa-times-circle fa-2x text-danger mb-2"></i>
                        <h4 class="card-title"><?php echo $stats['rejected']; ?></h4>
                        <p class="card-text text-muted">Rejected</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters and Search -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-3">
                        <label for="status" class="form-label">Filter by Status</label>
                        <select class="form-select" id="status" name="status">
                            <option value="">All Status</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="approved" <?php echo $status_filter === 'approved' ? 'selected' : ''; ?>>Approved</option>
                            <option value="rejected" <?php echo $status_filter === 'rejected' ? 'selected' : ''; ?>>Rejected</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label for="date" class="form-label">Filter by Date</label>
                        <input type="date" class="form-control" id="date" name="date" value="<?php echo $date_filter; ?>">
                    </div>
                    <div class="col-md-4">
                        <label for="search" class="form-label">Search User</label>
                        <input type="text" class="form-control" id="search" name="search" 
                               placeholder="Name or mobile number" value="<?php echo $search_query; ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">&nbsp;</label>
                        <div class="d-grid">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-search me-2"></i>Filter
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- Document Management -->
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="card-title mb-0">
                    <i class="fas fa-list me-2"></i>Document Reviews
                </h5>
                <div>
                    <button class="btn btn-outline-primary btn-sm me-2" onclick="selectAll()">
                        <i class="fas fa-check-square me-1"></i>Select All
                    </button>
                    <button class="btn btn-outline-secondary btn-sm" onclick="clearSelection()">
                        <i class="fas fa-square me-1"></i>Clear All
                    </button>
                </div>
            </div>
            <div class="card-body">
                <?php if (empty($uploads)): ?>
                    <div class="text-center py-5">
                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                        <h6 class="text-muted">No documents found</h6>
                        <p class="text-muted">No uploads match your current filters</p>
                    </div>
                <?php else: ?>
                    <!-- Bulk Actions -->
                    <form method="POST" id="bulkForm">
                        <div class="row mb-3">
                            <div class="col-md-4">
                                <select class="form-select" name="bulk_action" required>
                                    <option value="">Select bulk action...</option>
                                    <option value="approve">Approve Selected</option>
                                    <option value="reject">Reject Selected</option>
                                    <option value="pending">Mark as Pending</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-warning w-100" id="bulkBtn" disabled>
                                    <i class="fas fa-tasks me-2"></i>Apply
                                </button>
                            </div>
                        </div>

                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead class="table-light">
                                    <tr>
                                        <th width="50px">
                                            <input type="checkbox" class="form-check-input" id="selectAllCheckbox">
                                        </th>
                                        <th>User</th>
                                        <th>Document</th>
                                        <th>Upload Date</th>
                                        <th>Status</th>
                                        <th>AI Result</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($uploads as $upload): ?>
                                        <tr>
                                            <td>
                                                <input type="checkbox" class="form-check-input upload-checkbox" 
                                                       name="selected_uploads[]" value="<?php echo $upload['id']; ?>">
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <i class="fas fa-user-circle fa-2x text-muted me-2"></i>
                                                    <div>
                                                        <div class="fw-bold"><?php echo htmlspecialchars($upload['user_name']); ?></div>
                                                        <small class="text-muted"><?php echo htmlspecialchars($upload['user_mobile']); ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <?php
                                                    $file_icon = 'fa-file';
                                                    if (strpos($upload['file_type'], 'image') !== false) {
                                                        $file_icon = 'fa-image';
                                                    } elseif (strpos($upload['file_type'], 'video') !== false) {
                                                        $file_icon = 'fa-video';
                                                    } elseif (strpos($upload['file_type'], 'pdf') !== false) {
                                                        $file_icon = 'fa-file-pdf';
                                                    }
                                                    ?>
                                                    <i class="fas <?php echo $file_icon; ?> me-2 text-primary"></i>
                                                    <div>
                                                        <div class="fw-bold"><?php echo basename($upload['file_path']); ?></div>
                                                        <small class="text-muted"><?php echo $upload['file_type']; ?></small>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div><?php echo date('M d, Y', strtotime($upload['created_at'])); ?></div>
                                                <small class="text-muted"><?php echo date('h:i A', strtotime($upload['created_at'])); ?></small>
                                            </td>
                                            <td>
                                                <?php
                                                $status_class = '';
                                                $status_icon = '';
                                                switch ($upload['status']) {
                                                    case 'pending':
                                                        $status_class = 'warning';
                                                        $status_icon = 'clock';
                                                        break;
                                                    case 'approved':
                                                        $status_class = 'success';
                                                        $status_icon = 'check-circle';
                                                        break;
                                                    case 'rejected':
                                                        $status_class = 'danger';
                                                        $status_icon = 'times-circle';
                                                        break;
                                                }
                                                ?>
                                                <span class="badge bg-<?php echo $status_class; ?>">
                                                    <i class="fas fa-<?php echo $status_icon; ?> me-1"></i>
                                                    <?php echo ucfirst($upload['status']); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if (!empty($upload['ai_result'])): ?>
                                                    <button class="btn btn-outline-info btn-sm" 
                                                            onclick="showAIResult(<?php echo $upload['id']; ?>, '<?php echo addslashes($upload['ai_result']); ?>')">
                                                        <i class="fas fa-robot me-1"></i>View AI Result
                                                    </button>
                                                <?php else: ?>
                                                    <button class="btn btn-outline-secondary btn-sm" 
                                                            onclick="requestAIValidation(<?php echo $upload['id']; ?>)">
                                                        <i class="fas fa-sync me-1"></i>Request AI
                                                    </button>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <div class="btn-group" role="group">
                                                    <button class="btn btn-outline-primary btn-sm" 
                                                            onclick="viewDocument('<?php echo $upload['file_path']; ?>')">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button class="btn btn-outline-success btn-sm" 
                                                            onclick="showUpdateModal(<?php echo $upload['id']; ?>, '<?php echo $upload['status']; ?>', '<?php echo addslashes($upload['admin_notes'] ?? ''); ?>')">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <?php if (!empty($upload['geo_location'])): ?>
                                                        <button class="btn btn-outline-info btn-sm" 
                                                                onclick="showLocation('<?php echo addslashes($upload['geo_location']); ?>')">
                                                            <i class="fas fa-map-marker-alt"></i>
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Update Status Modal -->
    <div class="modal fade" id="updateModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <div class="modal-header">
                        <h5 class="modal-title">Update Document Status</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <input type="hidden" name="upload_id" id="updateUploadId">
                        
                        <div class="mb-3">
                            <label for="updateStatus" class="form-label">Status</label>
                            <select class="form-select" name="status" id="updateStatus" required>
                                <option value="pending">Pending</option>
                                <option value="approved">Approved</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="adminNotes" class="form-label">Admin Notes</label>
                            <textarea class="form-control" name="admin_notes" id="adminNotes" rows="3"
                                      placeholder="Add your comments or reasons for this decision..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_status" class="btn btn-primary">Update Status</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- AI Result Modal -->
    <div class="modal fade" id="aiResultModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">AI Validation Result</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="aiResultContent"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-primary" id="revalidateBtn" onclick="revalidateDocument()">
                        <i class="fas fa-sync me-2"></i>Re-validate
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Location Modal -->
    <div class="modal fade" id="locationModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Upload Location</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="locationContent"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
        let currentUploadId = null;

        // Checkbox management
        document.getElementById('selectAllCheckbox').addEventListener('change', function() {
            const checkboxes = document.querySelectorAll('.upload-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = this.checked;
            });
            updateBulkButton();
        });

        document.querySelectorAll('.upload-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', updateBulkButton);
        });

        function updateBulkButton() {
            const checkedBoxes = document.querySelectorAll('.upload-checkbox:checked');
            document.getElementById('bulkBtn').disabled = checkedBoxes.length === 0;
        }

        function selectAll() {
            document.getElementById('selectAllCheckbox').checked = true;
            document.getElementById('selectAllCheckbox').dispatchEvent(new Event('change'));
        }

        function clearSelection() {
            document.getElementById('selectAllCheckbox').checked = false;
            document.getElementById('selectAllCheckbox').dispatchEvent(new Event('change'));
        }

        // Modal functions
        function showUpdateModal(uploadId, currentStatus, adminNotes) {
            document.getElementById('updateUploadId').value = uploadId;
            document.getElementById('updateStatus').value = currentStatus;
            document.getElementById('adminNotes').value = adminNotes;
            new bootstrap.Modal(document.getElementById('updateModal')).show();
        }

        function showAIResult(uploadId, result) {
            currentUploadId = uploadId;
            document.getElementById('aiResultContent').innerHTML = 
                '<pre class="bg-light p-3 rounded" style="max-height: 400px; overflow-y: auto;">' + result + '</pre>';
            new bootstrap.Modal(document.getElementById('aiResultModal')).show();
        }

        function showLocation(location) {
            const loc = JSON.parse(location);
            document.getElementById('locationContent').innerHTML = `
                <div class="row">
                    <div class="col-6"><strong>Latitude:</strong></div>
                    <div class="col-6">${loc.latitude}</div>
                </div>
                <div class="row">
                    <div class="col-6"><strong>Longitude:</strong></div>
                    <div class="col-6">${loc.longitude}</div>
                </div>
                <div class="row">
                    <div class="col-6"><strong>Accuracy:</strong></div>
                    <div class="col-6">${loc.accuracy} meters</div>
                </div>
                <div class="row">
                    <div class="col-6"><strong>Timestamp:</strong></div>
                    <div class="col-6">${new Date(loc.timestamp).toLocaleString()}</div>
                </div>
                <hr>
                <a href="https://www.google.com/maps?q=${loc.latitude},${loc.longitude}" 
                   target="_blank" class="btn btn-primary w-100">
                    <i class="fas fa-map me-2"></i>View on Google Maps
                </a>
            `;
            new bootstrap.Modal(document.getElementById('locationModal')).show();
        }

        function viewDocument(filePath) {
            window.open(filePath, '_blank');
        }

        function requestAIValidation(uploadId) {
            if (confirm('Request AI validation for this document?')) {
                fetch('ai_validate.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                    },
                    body: JSON.stringify({
                        upload_id: uploadId
                    })
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert('AI validation completed successfully!');
                        location.reload();
                    } else {
                        alert('AI validation failed: ' + data.message);
                    }
                })
                .catch(error => {
                    alert('Error: ' + error.message);
                });
            }
        }

        function revalidateDocument() {
            if (currentUploadId && confirm('Re-run AI validation for this document?')) {
                requestAIValidation(currentUploadId);
            }
        }

        // Bulk form submission
        document.getElementById('bulkForm').addEventListener('submit', function(e) {
            const checkedBoxes = document.querySelectorAll('.upload-checkbox:checked');
            if (checkedBoxes.length === 0) {
                e.preventDefault();
                alert('Please select at least one document.');
                return false;
            }
            
            const action = document.querySelector('select[name="bulk_action"]').value;
            if (!action) {
                e.preventDefault();
                alert('Please select a bulk action.');
                return false;
            }
            
            return confirm(`Are you sure you want to ${action} ${checkedBoxes.length} selected documents?`);
        });
    </script>
</body>
</html>