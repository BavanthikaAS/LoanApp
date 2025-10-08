<?php
/**
 * Alternative SMS Sender using cURL instead of Twilio SDK
 * 
 * This bypasses the PHP version requirement by using direct HTTP requests
 */

require_once __DIR__ . '/env.php';

/**
 * Send OTP via Twilio REST API using cURL (no SDK required)
 */
function sendOTPViaCURL($mobile, $otp) {
    // Clean and format mobile number
    $clean_mobile = preg_replace('/[^0-9]/', '', $mobile);
    if (substr($clean_mobile, 0, 2) === '91' && strlen($clean_mobile) > 10) {
        $clean_mobile = substr($clean_mobile, 2);
    }
    $to_number = '+91' . $clean_mobile;
    
    // Get Twilio credentials
    $twilio_sid = env('TWILIO_ACCOUNT_SID');
    $twilio_token = env('TWILIO_AUTH_TOKEN');
    $twilio_phone = env('TWILIO_PHONE_NUMBER');
    
    // Validate credentials
    if (empty($twilio_sid) || empty($twilio_token) || empty($twilio_phone)) {
        error_log("Twilio credentials missing");
        return false;
    }
    
    // Check environment mode - send SMS if in production OR if force send is enabled
    $should_send_sms = (env('APP_ENV') === 'production') || (env('FORCE_SMS_SEND') === 'true');
    if (!$should_send_sms) {
        error_log("SMS sending disabled - APP_ENV: " . env('APP_ENV') . ", FORCE_SMS_SEND: " . env('FORCE_SMS_SEND'));
        error_log("OTP for $to_number is $otp (SMS bypassed)");
        return false; // Return false to show OTP on screen
    }
    
    // Prepare SMS message
    $message = "Your OTP for Loan Tracker login is: $otp. Valid for 5 minutes. Do not share with anyone.";
    
    // Twilio API endpoint
    $url = "https://api.twilio.com/2010-04-01/Accounts/$twilio_sid/Messages.json";
    
    // Prepare POST data
    $data = [
        'From' => $twilio_phone,
        'To' => $to_number,
        'Body' => $message
    ];
    
    // Initialize cURL
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_USERPWD, "$twilio_sid:$twilio_token");
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/x-www-form-urlencoded'
    ]);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    
    // Execute request
    $response = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_error = curl_error($ch);
    curl_close($ch);
    
    // Log attempt
    error_log("Twilio API attempt - To: $to_number, HTTP Code: $http_code");
    
    // Handle cURL errors
    if ($curl_error) {
        error_log("cURL Error: $curl_error");
        return false;
    }
    
    // Handle HTTP errors
    if ($http_code !== 201) {
        error_log("Twilio API Error - HTTP $http_code: $response");
        return false;
    }
    
    // Parse response
    $response_data = json_decode($response, true);
    if (isset($response_data['sid'])) {
        error_log("SMS sent successfully - SID: " . $response_data['sid']);
        return true;
    } else {
        error_log("Unexpected Twilio response: $response");
        return false;
    }
}

// Test the function if called directly
if (basename(__FILE__) === basename($_SERVER['SCRIPT_NAME'])) {
    echo "<h2>Testing cURL-based SMS Sending</h2>";
    
    $test_mobile = "9876543210"; // Replace with your test number
    $test_otp = random_int(100000, 999999);
    
    echo "Testing SMS to: +91$test_mobile<br>";
    echo "Test OTP: $test_otp<br><br>";
    
    $result = sendOTPViaCURL($test_mobile, $test_otp);
    
    if ($result) {
        echo "✅ <strong>SMS sent successfully via cURL!</strong><br>";
        echo "Check your phone for the OTP message.";
    } else {
        echo "❌ <strong>SMS failed.</strong><br>";
        echo "Check the error logs for details.<br>";
        echo "In development mode, your OTP is: <strong>$test_otp</strong>";
    }
    
    echo "<br><br><a href='../public/otp_request.php'>Test with OTP Request Form</a>";
}
?>