<?php
/**
 * File Viewer/Server
 * 
 * This script safely serves uploaded files to authenticated users
 * Only allows users to view their own files or admins to view any file
 */

require_once '../includes/auth.php';

// Require user login
Auth::requireLogin();

$user = Auth::getUser();

try {
    // Get file ID or path from URL parameter
    if (!isset($_GET['file']) && !isset($_GET['id'])) {
        throw new Exception('File parameter required');
    }

    require_once '../includes/db.php';
    $db = getDB();

    // If file ID is provided, get file info from database
    if (isset($_GET['id'])) {
        $file_id = intval($_GET['id']);
        
        $stmt = $db->prepare("SELECT file_path, file_name, file_type, user_id FROM uploads WHERE id = ?");
        $stmt->bind_param("i", $file_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if (!$result || $result->num_rows === 0) {
            throw new Exception('File not found');
        }
        
        $file_info = $result->fetch_assoc();
        
        // Check if user owns the file or is admin/superadmin
        if ($file_info['user_id'] != $user['id'] && !in_array($user['role'], ['admin', 'superadmin'])) {
            throw new Exception('Access denied');
        }
        
        $file_path = '../' . $file_info['file_path'];
        $file_name = $file_info['file_name'];
        $file_type = $file_info['file_type'];
        
    } else {
        // Direct file path provided (legacy support)
        $file_path = $_GET['file'];
        
        // Security check - ensure file is in uploads directory
        $real_path = realpath($file_path);
        $uploads_dir = realpath('../assets/uploads/');
        
        if (!$real_path || strpos($real_path, $uploads_dir) !== 0) {
            throw new Exception('Invalid file path');
        }
        
        // Extract user ID from filename and check ownership
        $filename = basename($file_path);
        $user_id_from_file = explode('_', $filename)[0];
        
        if ($user_id_from_file != $user['id'] && !in_array($user['role'], ['admin', 'superadmin'])) {
            throw new Exception('Access denied');
        }
        
        $file_name = $filename;
        $file_type = mime_content_type($file_path);
    }

    // Check if file exists
    if (!file_exists($file_path)) {
        throw new Exception('File not found on server');
    }

    // Set appropriate headers
    header('Content-Type: ' . $file_type);
    header('Content-Disposition: inline; filename="' . addslashes($file_name) . '"');
    header('Content-Length: ' . filesize($file_path));
    
    // Disable caching for sensitive documents
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    // Output file
    readfile($file_path);
    exit;

} catch (Exception $e) {
    // Return 404 error
    http_response_code(404);
    echo '<!DOCTYPE html>
<html>
<head>
    <title>File Not Found</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 50px; text-align: center; }
        .error { color: #dc3545; }
    </style>
</head>
<body>
    <h1 class="error">File Not Found</h1>
    <p>' . htmlspecialchars($e->getMessage()) . '</p>
    <a href="user_dashboard.php">← Back to Dashboard</a>
</body>
</html>';
    exit;
}
?>