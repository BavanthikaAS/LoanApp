<?php
/**
 * List available Gemini models
 */

require_once 'includes/env.php';

$gemini_key = getenv('GEMINI_API_KEY');

if (empty($gemini_key)) {
    echo "❌ No Gemini API key configured\n";
    exit(1);
}

echo "🔍 Checking available Gemini models...\n";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, 'https://generativelanguage.googleapis.com/v1beta/models?key=' . $gemini_key);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_TIMEOUT, 10);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "HTTP Code: $httpCode\n";

if ($httpCode === 200) {
    $result = json_decode($response, true);
    if (isset($result['models'])) {
        echo "✅ Available models:\n";
        foreach ($result['models'] as $model) {
            if (isset($model['name']) && strpos($model['name'], 'gemini') !== false) {
                echo "   - " . $model['name'] . "\n";
                if (isset($model['supportedGenerationMethods'])) {
                    echo "     Methods: " . implode(', ', $model['supportedGenerationMethods']) . "\n";
                }
            }
        }
    }
} else {
    echo "❌ Failed to get models\n";
    echo "Response: " . substr($response, 0, 500) . "\n";
}
?>