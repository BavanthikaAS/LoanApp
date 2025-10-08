<?php
/**
 * AI Validation Status Test
 */

echo "🤖 AI VALIDATION STATUS CHECK\n";
echo "=============================\n\n";

// Test environment configuration
require_once 'includes/env.php';

echo "1. Checking API Keys...\n";
$openrouter_key = getenv('OPENROUTER_API_KEY');

if (!empty($openrouter_key) && $openrouter_key !== 'your_api_key_here') {
    echo "✅ OpenRouter API key configured\n";
    
    // Test OpenRouter directly
    echo "\n2. Testing OpenRouter AI...\n";
    
    $test_prompt = "Analyze this income certificate: Monthly salary ₹50,000 from XYZ Company. Provide a confidence score.";
    
    $data = [
        'model' => 'meta-llama/llama-3.2-3b-instruct:free',
        'messages' => [
            [
                'role' => 'user',
                'content' => $test_prompt
            ]
        ]
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, 'https://openrouter.ai/api/v1/chat/completions');
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Authorization: Bearer ' . $openrouter_key,
        'HTTP-Referer: http://localhost',
        'X-Title: LoanApp Document Validator'
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($httpCode === 200 && !empty($response)) {
        $result = json_decode($response, true);
        if ($result && isset($result['choices'][0]['message']['content'])) {
            echo "✅ OpenRouter AI WORKING!\n";
            echo "   Response length: " . strlen($result['choices'][0]['message']['content']) . " characters\n";
            $ai_working = true;
        } else {
            echo "⚠️ OpenRouter returned unexpected format\n";
            $ai_working = false;
        }
    } else {
        echo "❌ OpenRouter AI FAILED\n";
        echo "   HTTP Code: $httpCode\n";
        echo "   Error: $error\n";
        $ai_working = false;
    }
} else {
    echo "❌ OpenRouter API key not configured\n";
    $ai_working = false;
}

echo "\n🏁 FINAL STATUS\n";
echo "===============\n";

if ($ai_working) {
    echo "✅ AI VALIDATION IS WORKING!\n";
    echo "Documents uploaded through the system will be automatically validated.\n";
} else {
    echo "❌ AI VALIDATION IS NOT WORKING\n";
    echo "Please check your API key configuration in the .env file.\n";
}
?>