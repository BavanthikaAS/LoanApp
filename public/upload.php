<?php
/**
 * File Upload Handler
 * 
 * This file handles file uploads, stores them on server, and calls AI validation API
 * It processes uploaded files with metadata (geolocation, timestamp) and stores in database
 */

// Start output buffering to prevent any accidental output
ob_start();

// Suppress any PHP warnings/notices that might interfere with JSON
error_reporting(E_ERROR | E_PARSE);

require_once '../includes/auth.php';

// Require user login
Auth::requireRole('user');

// Clear any previous output and set JSON header
ob_clean();
header('Content-Type: application/json');

$response = ['success' => false, 'message' => ''];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    if (!isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        throw new Exception('File upload failed');
    }

    $file = $_FILES['file'];
    $user = Auth::getUser();
    $geo_location = isset($_POST['geo_location']) ? $_POST['geo_location'] : null;

    // Validate file
    $max_size = 10 * 1024 * 1024; // 10MB
    if ($file['size'] > $max_size) {
        throw new Exception('File size exceeds 10MB limit');
    }

    // Allowed file types
    $allowed_types = [
        'image/jpeg', 'image/png', 'image/gif', 'image/webp',
        'video/mp4', 'video/webm', 'video/ogg',
        'application/pdf',
        'application/msword',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
    ];

    if (!in_array($file['type'], $allowed_types)) {
        throw new Exception('File type not supported');
    }

    // Generate unique filename
    $file_extension = pathinfo($file['name'], PATHINFO_EXTENSION);
    $unique_name = $user['id'] . '_' . uniqid() . '.' . $file_extension;
    $upload_dir = '../assets/uploads/';
    
    // Create upload directory if it doesn't exist
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    $file_path = $upload_dir . $unique_name;

    // Move uploaded file
    if (!move_uploaded_file($file['tmp_name'], $file_path)) {
        throw new Exception('Failed to save uploaded file');
    }

    // Store file info in database
    require_once '../includes/db.php';
    $db_instance = Database::getInstance();
    $db = $db_instance->getConnection();
    
    $stmt = $db->prepare("INSERT INTO uploads (user_id, file_name, file_path, file_type, geo_location, status, upload_time) VALUES (?, ?, ?, ?, ?, 'pending', NOW())");
    $relative_path = 'assets/uploads/' . $unique_name; // Store relative path for web access
    $stmt->bind_param("issss", $user['id'], $file['name'], $relative_path, $file['type'], $geo_location);

    if (!$stmt->execute()) {
        // Clean up uploaded file if database insert fails
        unlink($file_path);
        throw new Exception('Failed to save file information');
    }

    $upload_id = $db->insert_id;

    // Call AI validation API
    $ai_result = callEnhancedAIValidation($upload_id, $file_path, $file['type'], $geo_location);
    
    if ($ai_result) {
        // Update database with AI result
        $stmt = $db->prepare("UPDATE uploads SET ai_result = ? WHERE id = ?");
        $stmt->bind_param("si", $ai_result, $upload_id);
        $stmt->execute();
    }

    $response['success'] = true;
    $response['message'] = 'File uploaded successfully and sent for AI validation';
    $response['upload_id'] = $upload_id;

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    error_log("Upload error: " . $e->getMessage());
}

// Ensure clean JSON output
ob_clean();
echo json_encode($response);
ob_end_flush();
exit;

/**
 * Call Enhanced AI Validation
 * 
 * This function calls the enhanced AI validation system
 * 
 * @param int $upload_id - Database ID of the upload
 * @param string $file_path - Path to the uploaded file
 * @param string $file_type - MIME type of the file
 * @param string $geo_location - JSON string of geolocation data
 * @return string|null - AI validation result or null if failed
 */
function callEnhancedAIValidation($upload_id, $file_path, $file_type, $geo_location) {
    try {
        // Prepare document content for AI analysis
        $document_content = "Document Analysis Request:\n";
        $document_content .= "File Type: " . $file_type . "\n";
        $document_content .= "File Path: " . $file_path . "\n";
        
        if ($geo_location) {
            $location = json_decode($geo_location, true);
            if ($location) {
                $document_content .= "Location: Lat {$location['latitude']}, Long {$location['longitude']}\n";
            }
        }
        
        // Determine document type based on filename and type
        $document_type = 'general_document';
        if (strpos($file_type, 'image/') === 0) {
            $document_type = 'identity_document';
        } elseif (strpos($file_type, 'pdf') !== false) {
            $document_type = 'income_certificate';
        }
        
        $document_content .= "Document Type: " . $document_type . "\n";
        $document_content .= "Please analyze this loan application document for authenticity, compliance, and fraud indicators.";
        
        // Call the enhanced AI validation endpoint
        $validation_data = [
            'upload_id' => $upload_id,
            'document_content' => $document_content,
            'document_type' => $document_type
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'http://localhost/LoanApp/public/ai_validate.php');
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($validation_data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            $result = json_decode($response, true);
            if ($result && $result['success']) {
                return $result['ai_result'];
            }
        }
        
        return null;
        
    } catch (Exception $e) {
        error_log('Enhanced AI validation error: ' . $e->getMessage());
        return null;
    }
}
?>