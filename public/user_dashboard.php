<?php
/**
 * User Dashboard
 * 
 * This is the main dashboard for regular users
 * Features: File upload with geolocation, view upload history, offline support
 */

require_once '../includes/auth.php';
require_once '../includes/ai_validation_viewer.php';

// Require user login
Auth::requireRole('user');

$user = Auth::getUser();
$db = getDB();

// Get user's upload history
$stmt = $db->prepare("SELECT * FROM uploads WHERE user_id = ? ORDER BY created_at DESC");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$uploads = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Get upload statistics
$stmt = $db->prepare("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
    FROM uploads WHERE user_id = ?
");
$stmt->bind_param("i", $user['id']);
$stmt->execute();
$stats = $stmt->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Dashboard - Loan Tracker</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <!-- Custom CSS -->
    <link href="../assets/css/style.css" rel="stylesheet">
    
    <!-- PWA Manifest -->
    <link rel="manifest" href="../assets/manifest.json">
    <meta name="theme-color" content="#000000">
    
    <style>
        /* Dark Theme for User Dashboard */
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
        
        .bg-gradient-primary {
            background: linear-gradient(135deg, #1f2937 0%, #374151 100%) !important;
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
        
        .form-label {
            color: #ffffff !important;
        }
        
        .form-text {
            color: #9ca3af !important;
        }
        
        .alert {
            border: none !important;
            border-left: 4px solid !important;
        }
        
        .alert-info {
            background: rgba(107, 114, 128, 0.2) !important;
            color: #ffffff !important;
            border-left-color: #6b7280 !important;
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
            background: #6b7280 !important;
        }
        
        .fas {
            color: #6b7280 !important;
        }
        
        .text-success .fas {
            color: #10b981 !important;
        }
        
        .text-warning .fas {
            color: #f59e0b !important;
        }
        
        .text-danger .fas {
            color: #ef4444 !important;
        }
        
        .text-primary .fas {
            color: #6b7280 !important;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: linear-gradient(135deg, #000000 0%, #1f2937 100%);">
        <div class="container-fluid">
            <a class="navbar-brand" href="#" style="color: #ffffff;">
                <i class="fas fa-university me-2" style="color: #6b7280;"></i>Loan Tracker
            </a>
            
            <div class="navbar-nav ms-auto">
                <div class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" style="color: #ffffff;">
                        <i class="fas fa-user-circle me-1" style="color: #6b7280;"></i>
                        <?php echo htmlspecialchars($user['name']); ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><h6 class="dropdown-header" style="color: #ffffff;">Account</h6></li>
                        <li><span class="dropdown-item-text">
                            <small style="color: #9ca3af;">Mobile: <?php echo htmlspecialchars($user['mobile']); ?></small>
                        </span></li>
                        <li><hr class="dropdown-divider"></li>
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
                        <h2 class="card-title" style="color: #ffffff;">Welcome, <?php echo htmlspecialchars($user['name']); ?>! 👋</h2>
                        <p class="card-text mb-0" style="color: #d1d5db;">Upload your loan documents securely with AI-powered verification</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-file-upload fa-2x mb-2" style="color: #6b7280;"></i>
                        <h4 class="card-title" style="color: #ffffff;"><?php echo $stats['total']; ?></h4>
                        <p class="card-text" style="color: #d1d5db;">Total Uploads</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-clock fa-2x mb-2" style="color: #f59e0b;"></i>
                        <h4 class="card-title" style="color: #ffffff;"><?php echo $stats['pending']; ?></h4>
                        <p class="card-text" style="color: #d1d5db;">Pending</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-check-circle fa-2x mb-2" style="color: #10b981;"></i>
                        <h4 class="card-title" style="color: #ffffff;"><?php echo $stats['approved']; ?></h4>
                        <p class="card-text" style="color: #d1d5db;">Approved</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3 col-sm-6 mb-3">
                <div class="card text-center">
                    <div class="card-body">
                        <i class="fas fa-times-circle fa-2x mb-2" style="color: #ef4444;"></i>
                        <h4 class="card-title" style="color: #ffffff;"><?php echo $stats['rejected']; ?></h4>
                        <p class="card-text" style="color: #d1d5db;">Rejected</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Upload Section -->
            <div class="col-lg-4 mb-4">
                <div class="card h-100">
                    <div class="card-header">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-cloud-upload-alt me-2"></i>Upload Document
                        </h5>
                    </div>
                    <div class="card-body">
                        <!-- Online Status Indicator -->
                        <div class="alert alert-info" id="onlineStatus">
                            <i class="fas fa-wifi me-2"></i>
                            <span id="statusText">Online - Ready to upload</span>
                        </div>

                        <form id="uploadForm" enctype="multipart/form-data">
                            <div class="mb-3">
                                <label for="fileInput" class="form-label">Choose File</label>
                                <input type="file" class="form-control" id="fileInput" name="file" 
                                       accept="image/*,video/*,.pdf,.doc,.docx" required>
                                <div class="form-text">Supported: Images, Videos, PDF, Word documents</div>
                            </div>

                            <!-- File Preview -->
                            <div id="filePreview" class="mb-3" style="display: none;">
                                <div class="border rounded p-3 text-center">
                                    <div id="previewContent"></div>
                                    <small class="text-muted" id="fileInfo"></small>
                                </div>
                            </div>

                            <!-- Location Status -->
                            <div class="mb-3">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-map-marker-alt text-success me-2"></i>
                                    <span id="locationStatus" class="text-muted">Getting location...</span>
                                </div>
                                <div id="locationDetails" class="mt-2" style="display: none;">
                                    <small class="text-muted">
                                        <strong>Coordinates:</strong> <span id="coordinates"></span><br>
                                        <strong>Accuracy:</strong> <span id="accuracy"></span> meters
                                    </small>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary w-100" id="uploadBtn">
                                <i class="fas fa-upload me-2"></i>Upload Document
                            </button>
                        </form>

                        <!-- Progress Bar -->
                        <div id="uploadProgress" class="mt-3" style="display: none;">
                            <div class="progress">
                                <div class="progress-bar progress-bar-striped progress-bar-animated" 
                                     role="progressbar" style="width: 0%"></div>
                            </div>
                            <div class="text-center mt-2">
                                <small class="text-muted" id="progressText">Uploading...</small>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Upload History -->
            <div class="col-lg-8 mb-4">
                <div class="card h-100">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-history me-2"></i>Upload History
                        </h5>
                        <button class="btn btn-outline-primary btn-sm" onclick="refreshHistory()">
                            <i class="fas fa-refresh me-1"></i>Refresh
                        </button>
                    </div>
                    <div class="card-body p-0">
                        <?php if (empty($uploads)): ?>
                            <div class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <h6 class="text-muted">No uploads yet</h6>
                                <p class="text-muted">Your uploaded documents will appear here</p>
                            </div>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>File</th>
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
                                                                onclick="showEnhancedAIResult(<?php echo $upload['id']; ?>, '<?php echo addslashes($upload['ai_result']); ?>')">
                                                            <i class="fas fa-robot me-1"></i>View AI Analysis
                                                        </button>
                                                    <?php else: ?>
                                                        <button class="btn btn-outline-secondary btn-sm" 
                                                                onclick="requestAIValidation(<?php echo $upload['id']; ?>)">
                                                            <i class="fas fa-sync me-1"></i>Request Analysis
                                                        </button>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <button class="btn btn-outline-primary btn-sm" 
                                                                onclick="viewFile(<?php echo $upload['id']; ?>)">
                                                            <i class="fas fa-eye"></i>
                                                        </button>
                                                        <?php if (!empty($upload['geo_location'])): ?>
                                                            <button class="btn btn-outline-success btn-sm" 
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
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Enhanced AI Result Modal -->
    <div class="modal fade" id="aiResultModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-robot me-2"></i>AI Validation Analysis
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="aiResultContent">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Loading...</span>
                            </div>
                            <p class="mt-2">Processing AI validation result...</p>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" onclick="reprocessAIResult()">
                        <i class="fas fa-sync"></i> Reprocess
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Location Modal -->
    <div class="modal fade" id="locationModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-map-marker-alt me-2"></i>Upload Location
                    </h5>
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

    <!-- AI Result Modal -->
    <div class="modal fade" id="aiResultModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-robot me-2"></i>AI Validation Results
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="aiResultContent"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-primary" onclick="reprocessAIResult()">
                        <i class="fas fa-sync me-1"></i>Reprocess
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <!-- Custom JS -->
    <script src="../assets/js/user-dashboard.js"></script>
    <script src="../assets/js/offline-manager.js"></script>
    
    <script>
        // Initialize user dashboard
        document.addEventListener('DOMContentLoaded', function() {
            initializeGeolocation();
            initializeFileUpload();
            checkOnlineStatus();
            
            // Check online status periodically
            setInterval(checkOnlineStatus, 5000);
        });

        let currentLocation = null;

        // Initialize geolocation
        function initializeGeolocation() {
            if ('geolocation' in navigator) {
                navigator.geolocation.getCurrentPosition(
                    function(position) {
                        currentLocation = {
                            latitude: position.coords.latitude,
                            longitude: position.coords.longitude,
                            accuracy: position.coords.accuracy,
                            timestamp: new Date().toISOString()
                        };
                        
                        document.getElementById('locationStatus').innerHTML = 
                            '<span class="text-success">Location captured</span>';
                        document.getElementById('coordinates').textContent = 
                            `${currentLocation.latitude.toFixed(6)}, ${currentLocation.longitude.toFixed(6)}`;
                        document.getElementById('accuracy').textContent = currentLocation.accuracy.toFixed(0);
                        document.getElementById('locationDetails').style.display = 'block';
                    },
                    function(error) {
                        document.getElementById('locationStatus').innerHTML = 
                            '<span class="text-warning">Location unavailable</span>';
                        console.warn('Geolocation error:', error);
                    },
                    {
                        enableHighAccuracy: true,
                        timeout: 10000,
                        maximumAge: 300000 // 5 minutes
                    }
                );
            } else {
                document.getElementById('locationStatus').innerHTML = 
                    '<span class="text-muted">Geolocation not supported</span>';
            }
        }

        // Initialize file upload
        function initializeFileUpload() {
            const fileInput = document.getElementById('fileInput');
            const uploadForm = document.getElementById('uploadForm');

            fileInput.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    showFilePreview(file);
                }
            });

            // Add debounced form submission handler
            let submitTimeout = null;
            uploadForm.addEventListener('submit', function(e) {
                e.preventDefault();
                
                // Clear any pending timeouts
                if (submitTimeout) {
                    clearTimeout(submitTimeout);
                }
                
                // Debounce form submission to prevent rapid clicks
                submitTimeout = setTimeout(() => {
                    handleFileUpload();
                }, 100); // 100ms debounce
            });
        }

        // Show file preview
        function showFilePreview(file) {
            const preview = document.getElementById('filePreview');
            const content = document.getElementById('previewContent');
            const info = document.getElementById('fileInfo');

            // Show file info
            info.textContent = `${file.name} (${formatFileSize(file.size)})`;

            if (file.type.startsWith('image/')) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    content.innerHTML = `<img src="${e.target.result}" class="img-thumbnail" style="max-width: 200px; max-height: 200px;">`;
                };
                reader.readAsDataURL(file);
            } else {
                let icon = 'fa-file';
                if (file.type.includes('video')) icon = 'fa-video';
                else if (file.type.includes('pdf')) icon = 'fa-file-pdf';
                else if (file.type.includes('word')) icon = 'fa-file-word';
                
                content.innerHTML = `<i class="fas ${icon} fa-4x text-primary"></i>`;
            }

            preview.style.display = 'block';
        }

        // Handle file upload
        // Add upload state tracking
        let isUploading = false;

        function handleFileUpload() {
            // Prevent duplicate uploads
            if (isUploading) {
                console.log('Upload already in progress, ignoring duplicate request');
                return;
            }

            const fileInput = document.getElementById('fileInput');
            const file = fileInput.files[0];

            if (!file) {
                alert('Please select a file to upload.');
                return;
            }

            // Check if online
            if (!navigator.onLine) {
                // Store for offline upload
                storeOfflineUpload(file, currentLocation);
                showUploadSuccess('File queued for upload when online');
                return;
            }

            // Set upload state
            isUploading = true;

            const formData = new FormData();
            formData.append('file', file);
            if (currentLocation) {
                formData.append('geo_location', JSON.stringify(currentLocation));
            }

            showUploadProgress();

            fetch('upload.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin' // Include session cookies
            })
            .then(response => {
                // Check if response is ok and JSON
                if (!response.ok) {
                    if (response.status === 302 || response.status === 401) {
                        throw new Error('Authentication required. Please login again.');
                    }
                    throw new Error(`Upload failed with status: ${response.status}`);
                }
                
                // Check content type
                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    throw new Error('Invalid response format. Please try again.');
                }
                
                return response.json();
            })
            .then(data => {
                hideUploadProgress();
                isUploading = false; // Reset upload state
                if (data.success) {
                    showUploadSuccess(data.message);
                    resetUploadForm();
                    refreshHistory();
                } else {
                    showUploadError(data.message);
                }
            })
            .catch(error => {
                hideUploadProgress();
                isUploading = false; // Reset upload state
                if (error.message.includes('Authentication required')) {
                    showUploadError('Session expired. Please refresh the page and login again.');
                    // Optionally redirect to login
                    setTimeout(() => {
                        window.location.href = 'index.php';
                    }, 3000);
                } else {
                    showUploadError('Upload failed: ' + error.message);
                }
            });
        }

        // Utility functions
        function formatFileSize(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }

        function showUploadProgress() {
            document.getElementById('uploadProgress').style.display = 'block';
            const uploadBtn = document.getElementById('uploadBtn');
            uploadBtn.disabled = true;
            uploadBtn.style.opacity = '0.6';
            uploadBtn.style.cursor = 'not-allowed';
            uploadBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Uploading...';
        }

        function hideUploadProgress() {
            document.getElementById('uploadProgress').style.display = 'none';
            const uploadBtn = document.getElementById('uploadBtn');
            uploadBtn.disabled = false;
            uploadBtn.style.opacity = '1';
            uploadBtn.style.cursor = 'pointer';
            uploadBtn.innerHTML = '<i class="fas fa-cloud-upload-alt me-2"></i>Upload Document';
        }

        function showUploadSuccess(message) {
            // You can implement a toast or alert here
            alert('Success: ' + message);
        }

        function showUploadError(message) {
            alert('Error: ' + message);
        }

        function resetUploadForm() {
            document.getElementById('uploadForm').reset();
            document.getElementById('filePreview').style.display = 'none';
            // Clear file input to prevent duplicate uploads of same file
            const fileInput = document.getElementById('fileInput');
            if (fileInput) {
                fileInput.value = '';
            }
        }

        function refreshHistory() {
            window.location.reload();
        }

        function checkOnlineStatus() {
            const statusElement = document.getElementById('statusText');
            if (navigator.onLine) {
                statusElement.innerHTML = '<i class="fas fa-wifi me-2"></i>Online - Ready to upload';
                document.getElementById('onlineStatus').className = 'alert alert-success';
            } else {
                statusElement.innerHTML = '<i class="fas fa-wifi-slash me-2"></i>Offline - Files will be queued';
                document.getElementById('onlineStatus').className = 'alert alert-warning';
            }
        }

        // Modal functions
        function showAIResult(result) {
            document.getElementById('aiResultContent').innerHTML = 
                '<pre class="bg-light p-3 rounded">' + result + '</pre>';
            new bootstrap.Modal(document.getElementById('aiResultModal')).show();
        }

        function showEnhancedAIResult(uploadId, aiResult) {
            const modal = new bootstrap.Modal(document.getElementById('aiResultModal'));
            const resultContent = document.getElementById('aiResultContent');
            
            // Show loading state
            resultContent.innerHTML = `
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading...</span>
                    </div>
                    <p class="mt-2">Processing AI validation result...</p>
                </div>
            `;
            
            modal.show();
            
            // Store for reprocessing
            lastAIResult = aiResult;
            lastUploadId = uploadId;
            
            // Process the AI result
            fetch('../includes/ai_validation_viewer.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    ai_result: aiResult,
                    upload_id: uploadId
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    resultContent.innerHTML = data.html;
                } else {
                    resultContent.innerHTML = `
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Processing Note:</strong> ${data.message || 'Unable to process AI result with enhanced viewer.'}
                            <hr>
                            <div class="bg-light p-3 rounded mt-3">
                                <h6>Raw AI Response:</h6>
                                <pre style="white-space: pre-wrap; max-height: 400px; overflow-y: auto;">${aiResult}</pre>
                            </div>
                        </div>
                    `;
                }
            })
            .catch(error => {
                console.error('Error processing AI result:', error);
                resultContent.innerHTML = `
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle me-2"></i>
                        <strong>Processing Error:</strong> Unable to load enhanced AI result viewer.
                        <hr>
                        <div class="bg-light p-3 rounded mt-3">
                            <h6>Raw AI Response:</h6>
                            <pre style="white-space: pre-wrap; max-height: 400px; overflow-y: auto;">${aiResult}</pre>
                        </div>
                    </div>
                `;
            });
        }

        function reprocessAIResult() {
            if (lastAIResult && lastUploadId) {
                showEnhancedAIResult(lastUploadId, lastAIResult);
            }
        }

        // Request AI validation for a file
        function requestAIValidation(uploadId) {
            fetch('ai_validate.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    upload_id: uploadId
                })
            })
            .then(response => {
                if (!response.ok) {
                    if (response.status === 302 || response.status === 401) {
                        throw new Error('Authentication required. Please login again.');
                    }
                    throw new Error(`Request failed with status: ${response.status}`);
                }
                
                const contentType = response.headers.get('content-type');
                if (!contentType || !contentType.includes('application/json')) {
                    throw new Error('Invalid response format.');
                }
                
                return response.json();
            })
            .then(data => {
                if (data.success) {
                    showEnhancedAIResult(uploadId, data.ai_result);
                    // Refresh the page to show updated AI result
                    setTimeout(() => {
                        window.location.reload();
                    }, 2000);
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error requesting AI validation:', error);
                if (error.message.includes('Authentication required')) {
                    alert('Session expired. Please refresh the page and login again.');
                    setTimeout(() => {
                        window.location.href = 'index.php';
                    }, 3000);
                } else {
                    alert('Error requesting AI validation: ' + error.message);
                }
            });
        }

        let lastAIResult = null;
        let lastUploadId = null;

        function showLocation(location) {
            const loc = JSON.parse(location);
            document.getElementById('locationContent').innerHTML = `
                <p><strong>Coordinates:</strong> ${loc.latitude}, ${loc.longitude}</p>
                <p><strong>Accuracy:</strong> ${loc.accuracy} meters</p>
                <p><strong>Timestamp:</strong> ${new Date(loc.timestamp).toLocaleString()}</p>
                <a href="https://www.google.com/maps?q=${loc.latitude},${loc.longitude}" 
                   target="_blank" class="btn btn-primary">
                    <i class="fas fa-map me-2"></i>View on Google Maps
                </a>
            `;
            new bootstrap.Modal(document.getElementById('locationModal')).show();
        }

        function viewFile(fileId) {
            window.open('view_file.php?id=' + fileId, '_blank');
        }
    </script>
</body>
</html>