<?php
// debug_sms.php - Debug SMS Service Issues
require_once 'config/sms.php';

echo "<h2>SMS Service Debug Tool</h2>";
echo "<style>
body { font-family: Arial, sans-serif; max-width: 800px; margin: 20px auto; padding: 20px; }
.section { background: #f8f9fa; padding: 15px; margin: 10px 0; border-radius: 8px; }
.error { background: #fff2f2; border: 1px solid #fecaca; }
.success { background: #f0fdf4; border: 1px solid #86efac; }
.info { background: #eff6ff; border: 1px solid #93c5fd; }
pre { background: #1f2937; color: #f9fafb; padding: 10px; border-radius: 4px; overflow-x: auto; }
</style>";

// Load SMS configuration
$smsConfig = require_once 'config/sms.php';

echo "<div class='section info'>";
echo "<h3>🔧 Configuration Check</h3>";
echo "<strong>Enabled:</strong> " . ($smsConfig['africas_talking']['enabled'] ? '✅ Yes' : '❌ No') . "<br>";
echo "<strong>Username:</strong> " . htmlspecialchars($smsConfig['africas_talking']['username']) . "<br>";
echo "<strong>API Key:</strong> " . substr($smsConfig['africas_talking']['api_key'], 0, 20) . "... (truncated)<br>";
echo "<strong>Sender ID:</strong> " . htmlspecialchars($smsConfig['africas_talking']['sender_id']) . "<br>";
echo "</div>";

if (!$smsConfig['africas_talking']['enabled']) {
    echo "<div class='section error'>";
    echo "<h3>❌ SMS Service Disabled</h3>";
    echo "<p>SMS service is disabled in config. Enable it first in config/sms.php</p>";
    echo "</div>";
    exit;
}

// Test API connection
echo "<div class='section'>";
echo "<h3>🌐 Testing API Connection</h3>";

$username = $smsConfig['africas_talking']['username'];
$apiKey = $smsConfig['africas_talking']['api_key'];
$testPhone = '+254712345678'; // Test phone number
$testMessage = 'Test message from TonyComm';

$url = 'https://api.africastalking.com/version1/messaging';

$data = [
    'username' => $username,
    'to' => $testPhone,
    'message' => $testMessage,
    'from' => $smsConfig['africas_talking']['sender_id']
];

echo "<strong>Request URL:</strong> $url<br>";
echo "<strong>Request Data:</strong><br>";
echo "<pre>" . json_encode($data, JSON_PRETTY_PRINT) . "</pre>";

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $url,
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => http_build_query($data),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => [
        'apiKey: ' . $apiKey,
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json'
    ],
    CURLOPT_TIMEOUT => 30,
    CURLOPT_SSL_VERIFYPEER => true,
    CURLOPT_VERBOSE => true
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlError = curl_error($ch);
$curlInfo = curl_getinfo($ch);
curl_close($ch);

echo "<strong>HTTP Status Code:</strong> $httpCode<br>";

if ($curlError) {
    echo "<div class='error'>";
    echo "<strong>❌ cURL Error:</strong> $curlError<br>";
    echo "</div>";
} else {
    echo "<strong>✅ cURL executed successfully</strong><br>";
}

echo "<strong>Response Body:</strong><br>";
echo "<pre>" . htmlspecialchars($response) . "</pre>";

echo "<strong>cURL Info:</strong><br>";
echo "<pre>" . json_encode($curlInfo, JSON_PRETTY_PRINT) . "</pre>";

// Parse response
if ($response) {
    $responseData = json_decode($response, true);
    if (json_last_error() === JSON_ERROR_NONE) {
        echo "<strong>Parsed Response:</strong><br>";
        echo "<pre>" . json_encode($responseData, JSON_PRETTY_PRINT) . "</pre>";
        
        // Check for specific errors
        if (isset($responseData['SMSMessageData']['Message'])) {
            $message = $responseData['SMSMessageData']['Message'];
            echo "<div class='info'>";
            echo "<strong>API Message:</strong> " . htmlspecialchars($message) . "<br>";
            echo "</div>";
        }
        
        if (isset($responseData['SMSMessageData']['Recipients'])) {
            $recipients = $responseData['SMSMessageData']['Recipients'];
            echo "<div class='section'>";
            echo "<h4>Recipients Status:</h4>";
            foreach ($recipients as $recipient) {
                $status = $recipient['status'] ?? 'Unknown';
                $number = $recipient['number'] ?? 'Unknown';
                $cost = $recipient['cost'] ?? 'Unknown';
                
                if ($status === 'Success') {
                    echo "<div class='success'>";
                    echo "✅ $number - $status (Cost: $cost)<br>";
                    echo "</div>";
                } else {
                    echo "<div class='error'>";
                    echo "❌ $number - $status<br>";
                    echo "</div>";
                }
            }
            echo "</div>";
        }
    } else {
        echo "<div class='error'>";
        echo "<strong>❌ JSON Parse Error:</strong> " . json_last_error_msg() . "<br>";
        echo "</div>";
    }
}

echo "</div>";

// Common issues and solutions
echo "<div class='section'>";
echo "<h3>🔍 Common Issues & Solutions</h3>";
echo "<ul>";
echo "<li><strong>HTTP 401:</strong> Invalid API key or username</li>";
echo "<li><strong>HTTP 400:</strong> Invalid request format or missing parameters</li>";
echo "<li><strong>HTTP 403:</strong> Insufficient credits or account suspended</li>";
echo "<li><strong>'InvalidPhoneNumber':</strong> Phone number format incorrect</li>";
echo "<li><strong>'InsufficientCredit':</strong> Top up your Africa's Talking account</li>";
echo "<li><strong>cURL SSL errors:</strong> Server SSL/certificate issues</li>";
echo "</ul>";
echo "</div>";

echo "<br><a href='login.php'>← Back to Login</a>";
?>