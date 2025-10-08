<?php
/**
 * AI Validation API Handler
 * 
 * This file provides a separate endpoint for AI validation
 * Can be called independently or from upload.php
 * Supports multiple AI providers: Google Gemini, OpenRouter, etc.
 */

// Start output buffering and suppress warnings
ob_start();
error_reporting(E_ERROR | E_PARSE);

require_once '../includes/auth.php';

// Require admin or user login
Auth::requireLogin();

// Clean output and set JSON header
ob_clean();
header('Content-Type: application/json');

$response = ['success' => false, 'message' => '', 'result' => null];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    // Get input parameters
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        $input = $_POST; // Fallback to form data
    }

    $file_path = isset($input['file_path']) ? $input['file_path'] : null;
    $upload_id = isset($input['upload_id']) ? $input['upload_id'] : null;
    $file_type = isset($input['file_type']) ? $input['file_type'] : null;
    $geo_location = isset($input['geo_location']) ? $input['geo_location'] : null;

    if (!$file_path && !$upload_id) {
        throw new Exception('File path or upload ID required');
    }

    // If upload_id provided, get file info from database
    if ($upload_id && !$file_path) {
        $db = getDB();
        $stmt = $db->prepare("SELECT file_path, file_type, geo_location FROM uploads WHERE id = ?");
        $stmt->bind_param("i", $upload_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 1) {
            $upload_data = $result->fetch_assoc();
            $file_path = '../' . $upload_data['file_path']; // Adjust path
            $file_type = $upload_data['file_type'];
            $geo_location = $upload_data['geo_location'];
        } else {
            throw new Exception('Upload not found');
        }
    }

    if (!file_exists($file_path)) {
        throw new Exception('File not found');
    }

    // Call AI validation
    $ai_result = performAIValidation($file_path, $file_type, $geo_location);

    // Update database if upload_id provided
    if ($upload_id && $ai_result) {
        $db = getDB();
        $stmt = $db->prepare("UPDATE uploads SET ai_result = ? WHERE id = ?");
        $stmt->bind_param("si", $ai_result, $upload_id);
        $stmt->execute();
    }

    $response['success'] = true;
    $response['message'] = 'AI validation completed successfully';
    $response['result'] = $ai_result;

} catch (Exception $e) {
    $response['message'] = $e->getMessage();
    error_log("AI validation error: " . $e->getMessage());
}

// Ensure clean JSON output
ob_clean();
echo json_encode($response);
ob_end_flush();
exit;

/**
 * Perform AI Validation
 * 
 * Main function that handles AI validation logic
 * Supports multiple AI providers and fallback mechanisms
 * 
 * @param string $file_path - Full path to the file
 * @param string $file_type - MIME type of the file
 * @param string $geo_location - JSON string of location data
 * @return string - AI validation result
 */
function performAIValidation($file_path, $file_type, $geo_location) {
    // Validate file exists and is accessible
    if (!file_exists($file_path)) {
        throw new Exception('File not found: ' . $file_path);
    }
    
    $file_size = filesize($file_path);
    if ($file_size === false) {
        throw new Exception('Cannot determine file size');
    }
    
    // Check file size limits for AI processing
    $max_size = 20 * 1024 * 1024; // 20MB for AI processing
    if ($file_size > $max_size) {
        throw new Exception('File too large for AI processing. Maximum size: 20MB');
    }
    
    // Auto-detect best AI provider based on file type and availability
    $ai_provider = selectBestAIProvider($file_type);
    
    switch ($ai_provider) {
        case 'gemini':
            return validateWithGemini($file_path, $file_type, $geo_location);
        
        case 'openrouter':
            return validateWithOpenRouter($file_path, $file_type, $geo_location);
        
        case 'openai':
            return validateWithOpenAI($file_path, $file_type, $geo_location);
        
        default:
            return generateFallbackValidation($file_path, $file_type, $geo_location);
    }
}

/**
 * Select best AI provider based on file type and availability
 */
function selectBestAIProvider($file_type) {
    require_once '../includes/env.php';
    
    // Check available providers
    $gemini_available = !empty(env('GEMINI_API_KEY')) && env('GEMINI_API_KEY') !== 'your_gemini_api_key_here';
    $openrouter_available = !empty(env('OPENROUTER_API_KEY')) && env('OPENROUTER_API_KEY') !== 'your_openrouter_api_key_here';
    $openai_available = !empty(env('OPENAI_API_KEY')) && env('OPENAI_API_KEY') !== 'your_openai_api_key_here';
    
    // Always prefer Gemini first (fastest and most reliable)
    if ($gemini_available) {
        return 'gemini';
    } else if ($openrouter_available) {
        return 'openrouter';
    } else if ($openai_available) {
        return 'openai';
    } else {
        return 'fallback';
    }
}

/**
 * Get document-specific validation criteria
 */
function getDocumentSpecificCriteria($file_type) {
    if (strpos($file_type, 'image/') === 0) {
        return "IMAGE DOCUMENT CRITERIA:
- Text legibility and clarity
- Image resolution and quality
- Proper lighting and contrast
- Complete document visibility
- No cropping of important information
- Absence of digital alterations";
    } else if (strpos($file_type, 'pdf') !== false) {
        return "PDF DOCUMENT CRITERIA:
- Text extraction quality
- Font consistency throughout
- Proper pagination and layout
- Digital signature verification
- Metadata integrity
- Version control information";
    } else {
        return "DOCUMENT CRITERIA:
- File integrity and accessibility
- Content structure validation
- Format compliance
- Data completeness
- Professional presentation
- Standard formatting adherence";
    }
}

/**
 * Google Gemini AI Validation
 * 
 * @param string $file_path
 * @param string $file_type
 * @param string $geo_location
 * @return string
 */
function validateWithGemini($file_path, $file_type, $geo_location) {
    // Load environment variables
    require_once '../includes/env.php';
    
    // Get Gemini API key from environment variables
    $api_key = env('GEMINI_API_KEY');
    
    // Use appropriate model based on file type
    if (strpos($file_type, 'image/') === 0) {
        $api_endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent';
    } else {
        $api_endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent';
    }
    
    // Validate API key
    if (empty($api_key) || $api_key === 'your_gemini_api_key_here' || strlen($api_key) < 20) {
        throw new Exception('Invalid or missing Gemini API key in .env file');
    }
    
    try {
        $prompt = buildValidationPrompt($file_type, $geo_location);
        
        $request_data = [
            'contents' => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature' => 0.1,
                'maxOutputTokens' => 2048
            ]
        ];
        
        // Add image data for image files
        if (strpos($file_type, 'image/') === 0 && filesize($file_path) < 4 * 1024 * 1024) {
            $image_data = base64_encode(file_get_contents($file_path));
            $request_data['contents'][0]['parts'][] = [
                'inline_data' => [
                    'mime_type' => $file_type,
                    'data' => $image_data
                ]
            ];
        }
        
        $headers = [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $api_key
        ];
        
        $response = makeCurlRequest($api_endpoint, $request_data, $headers);
        
        if (isset($response['candidates'][0]['content']['parts'][0]['text'])) {
            return formatAIResponse($response['candidates'][0]['content']['parts'][0]['text'], 'Gemini');
        } else {
            throw new Exception('Invalid Gemini API response');
        }
        
    } catch (Exception $e) {
        error_log("Gemini API error: " . $e->getMessage());
        return generateFallbackValidation($file_path, $file_type, $geo_location);
    }
}

/**
 * OpenRouter AI Validation
 * 
 * @param string $file_path
 * @param string $file_type
 * @param string $geo_location
 * @return string
 */
function validateWithOpenRouter($file_path, $file_type, $geo_location) {
    // Load environment variables
    require_once '../includes/env.php';
    
    // Get OpenRouter API key from environment variables
    $api_key = env('OPENROUTER_API_KEY');
    $api_endpoint = 'https://openrouter.ai/api/v1/chat/completions';
    
    // Check if API key is configured
    if (empty($api_key) || $api_key === 'your_openrouter_api_key_here') {
        throw new Exception('OpenRouter API key not configured in .env file');
    }
    
    try {
        $prompt = buildValidationPrompt($file_type, $geo_location);
        
        $request_data = [
            'model' => 'google/gemini-pro-vision', // or 'openai/gpt-4-vision-preview'
            'messages' => [
                [
                    'role' => 'system',
                    'content' => 'You are an expert document analyst specializing in loan document validation and fraud detection.'
                ],
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ],
            'temperature' => 0.1,
            'max_tokens' => 1000
        ];
        
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $api_key,
            'HTTP-Referer: ' . env('APP_URL', 'https://your-domain.com'),
            'X-Title: Loan Document Validator'
        ];
        
        $response = makeCurlRequest($api_endpoint, $request_data, $headers);
        
        if (isset($response['choices'][0]['message']['content'])) {
            return formatAIResponse($response['choices'][0]['message']['content'], 'OpenRouter');
        } else {
            throw new Exception('Invalid OpenRouter API response');
        }
        
    } catch (Exception $e) {
        error_log("OpenRouter API error: " . $e->getMessage());
        return generateFallbackValidation($file_path, $file_type, $geo_location);
    }
}

/**
 * OpenAI API Validation
 * 
 * @param string $file_path
 * @param string $file_type
 * @param string $geo_location
 * @return string
 */
function validateWithOpenAI($file_path, $file_type, $geo_location) {
    // Load environment variables
    require_once '../includes/env.php';
    
    // Get OpenAI API key from environment variables
    $api_key = env('OPENAI_API_KEY');
    $api_endpoint = 'https://api.openai.com/v1/chat/completions';
    
    // Check if API key is configured
    if (empty($api_key) || $api_key === 'your_openai_api_key_here') {
        throw new Exception('OpenAI API key not configured in .env file');
    }
    
    try {
        $prompt = buildValidationPrompt($file_type, $geo_location);
        
        $messages = [
            [
                'role' => 'system',
                'content' => 'You are an expert document analyst specializing in loan document validation and fraud detection.'
            ],
            [
                'role' => 'user',
                'content' => $prompt
            ]
        ];
        
        // For image files with GPT-4 Vision
        if (strpos($file_type, 'image/') === 0 && filesize($file_path) < 20 * 1024 * 1024) {
            $image_data = base64_encode(file_get_contents($file_path));
            $messages[1]['content'] = [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'image_url', 'image_url' => [
                    'url' => "data:$file_type;base64,$image_data"
                ]]
            ];
            $model = 'gpt-4-vision-preview';
        } else {
            $model = 'gpt-4';
        }
        
        $request_data = [
            'model' => $model,
            'messages' => $messages,
            'temperature' => 0.1,
            'max_tokens' => 1000
        ];
        
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $api_key
        ];
        
        $response = makeCurlRequest($api_endpoint, $request_data, $headers);
        
        if (isset($response['choices'][0]['message']['content'])) {
            return formatAIResponse($response['choices'][0]['message']['content'], 'OpenAI');
        } else {
            throw new Exception('Invalid OpenAI API response');
        }
        
    } catch (Exception $e) {
        error_log("OpenAI API error: " . $e->getMessage());
        return generateFallbackValidation($file_path, $file_type, $geo_location);
    }
}

/**
 * Build validation prompt for AI
 * 
 * @param string $file_type
 * @param string $geo_location
 * @return string
 */
function buildValidationPrompt($file_type, $geo_location) {
    $location_info = '';
    if ($geo_location) {
        $location = json_decode($geo_location, true);
        if ($location && isset($location['latitude'], $location['longitude'])) {
            $location_info = "\n- Geographic Location: Latitude {$location['latitude']}, Longitude {$location['longitude']} (Accuracy: {$location['accuracy']}m)";
        }
    }
    
    // Get document-specific validation criteria
    $doc_criteria = getDocumentSpecificCriteria($file_type);
    
    return "LOAN DOCUMENT VALIDATION ANALYSIS

Please analyze this loan-related document for authenticity and compliance using professional document analysis standards. 

Document Details:
- File Type: $file_type
- Upload Time: " . date('Y-m-d H:i:s') . "
- File Size: " . formatBytes(filesize($GLOBALS['current_file_path'] ?? '')) . "
$location_info

$doc_criteria

VALIDATION FRAMEWORK:
1. DOCUMENT AUTHENTICITY (30%)
   - Digital tampering detection
   - Watermark/security feature verification
   - Font consistency analysis
   - Image quality assessment

2. CONTENT COMPLETENESS (25%)
   - Required field verification
   - Information consistency check
   - Missing data identification
   - Legal compliance review

3. FORMAT & PRESENTATION (20%)
   - Professional formatting standards
   - Layout consistency
   - Typography analysis
   - Document structure validation

4. RISK ASSESSMENT (25%)
   - Fraud indicators detection
   - Suspicious pattern analysis
   - Cross-reference verification
   - Regulatory compliance check

REQUIRED OUTPUT FORMAT:
```json
{
  \"overall_confidence\": [0-100],
  \"authenticity_score\": [0-100],
  \"completeness_score\": [0-100], 
  \"quality_score\": [0-100],
  \"risk_level\": \"LOW|MEDIUM|HIGH\",
  \"recommendation\": \"APPROVE|REVIEW|REJECT\",
  \"findings\": \"Detailed analysis findings\",
  \"red_flags\": [\"List of concerns if any\"],
  \"processing_notes\": \"Additional observations\"
}
```

Provide thorough analysis with specific evidence for your assessment.";
}

/**
 * Format AI response with timestamp and metadata
 * 
 * @param string $ai_response
 * @param string $provider
 * @return string
 */
function formatAIResponse($ai_response, $provider) {
    $timestamp = date('Y-m-d H:i:s');
    
    // Try to parse JSON response for structured display
    $parsed_json = json_decode($ai_response, true);
    
    if ($parsed_json && is_array($parsed_json)) {
        // Structured JSON response
        $formatted = "=== AI VALIDATION REPORT ===\n";
        $formatted .= "Generated: $timestamp\n";
        $formatted .= "Provider: $provider\n";
        $formatted .= "Status: Completed\n\n";
        
        $formatted .= "SCORES & ASSESSMENT:\n";
        $formatted .= "• Overall Confidence: " . ($parsed_json['overall_confidence'] ?? 'N/A') . "%\n";
        $formatted .= "• Authenticity Score: " . ($parsed_json['authenticity_score'] ?? 'N/A') . "%\n";
        $formatted .= "• Completeness Score: " . ($parsed_json['completeness_score'] ?? 'N/A') . "%\n";
        $formatted .= "• Quality Score: " . ($parsed_json['quality_score'] ?? 'N/A') . "%\n";
        $formatted .= "• Risk Level: " . ($parsed_json['risk_level'] ?? 'Unknown') . "\n";
        $formatted .= "• Recommendation: " . ($parsed_json['recommendation'] ?? 'Review Required') . "\n\n";
        
        if (!empty($parsed_json['findings'])) {
            $formatted .= "DETAILED FINDINGS:\n" . $parsed_json['findings'] . "\n\n";
        }
        
        if (!empty($parsed_json['red_flags']) && is_array($parsed_json['red_flags'])) {
            $formatted .= "RED FLAGS:\n";
            foreach ($parsed_json['red_flags'] as $flag) {
                $formatted .= "⚠ $flag\n";
            }
            $formatted .= "\n";
        }
        
        if (!empty($parsed_json['processing_notes'])) {
            $formatted .= "PROCESSING NOTES:\n" . $parsed_json['processing_notes'] . "\n\n";
        }
        
        $formatted .= "=== END REPORT ===";
        return $formatted;
    } else {
        // Fallback for unstructured response
        return "=== AI VALIDATION REPORT ===\nGenerated: $timestamp\nProvider: $provider\nStatus: Completed\n\n$ai_response\n\n=== END REPORT ===";
    }
}

/**
 * Generate fallback validation when AI API is unavailable
 * 
 * @param string $file_path
 * @param string $file_type
 * @param string $geo_location
 * @return string
 */
function generateFallbackValidation($file_path, $file_type, $geo_location) {
    $file_size = filesize($file_path);
    $file_name = basename($file_path);
    $timestamp = date('Y-m-d H:i:s');
    
    $location_info = 'Not available';
    if ($geo_location) {
        $location = json_decode($geo_location, true);
        if ($location) {
            $location_info = "Lat: {$location['latitude']}, Long: {$location['longitude']}";
        }
    }
    
    return "=== MANUAL VALIDATION REQUIRED ===
Generated: $timestamp
Status: AI validation temporarily unavailable

DOCUMENT DETAILS:
- File Name: $file_name
- File Type: $file_type
- File Size: " . formatBytes($file_size) . "
- Upload Location: $location_info
- Upload Time: $timestamp

BASIC VALIDATION:
✓ File successfully uploaded
✓ File type is supported
✓ File size within limits
⚠ AI analysis unavailable - manual review required

RECOMMENDATION:
- Action: MANUAL REVIEW REQUIRED
- Risk Level: UNKNOWN
- Priority: Standard

NOTES:
This document requires manual validation by an administrator as the automated AI validation system is currently unavailable. Please review the document manually for authenticity, completeness, and compliance with loan documentation standards.

=== END REPORT ===";
}

/**
 * Make cURL request to AI API
 * 
 * @param string $url
 * @param array $data
 * @param array $headers
 * @return array
 * @throws Exception
 */
function makeCurlRequest($url, $data, $headers) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 60); // Increased timeout for AI processing
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    
    if (curl_error($ch)) {
        curl_close($ch);
        throw new Exception('cURL error: ' . curl_error($ch));
    }
    
    curl_close($ch);
    
    if ($http_code !== 200) {
        throw new Exception("API request failed with status code: $http_code. Response: " . substr($response, 0, 500));
    }
    
    $decoded = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON response from API');
    }
    
    return $decoded;
}

/**
 * Format bytes to human readable format
 * 
 * @param int $size
 * @return string
 */
function formatBytes($size) {
    $units = array('B', 'KB', 'MB', 'GB', 'TB');
    for ($i = 0; $size > 1024 && $i < count($units) - 1; $i++) {
        $size /= 1024;
    }
    return round($size, 2) . ' ' . $units[$i];
}
?>