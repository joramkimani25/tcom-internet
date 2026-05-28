<?php
// api/mpesa_result.php - M-Pesa Result Handler

require_once __DIR__ . '/../config/database.php';

// Set content type for JSON response
header('Content-Type: application/json');

// Log all incoming requests
$logData = [
    'timestamp' => date('Y-m-d H:i:s'),
    'endpoint' => 'result',
    'method' => $_SERVER['REQUEST_METHOD'],
    'body' => file_get_contents('php://input')
];

file_put_contents(__DIR__ . '/mpesa_result.log', json_encode($logData) . "\n", FILE_APPEND | LOCK_EX);

try {
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    error_log("M-Pesa Result Received: " . json_encode($data));
    
    // Process result data if needed
    // This endpoint is mainly for logging and monitoring
    
    echo json_encode([
        'ResultCode' => 0,
        'ResultDesc' => 'Result received successfully'
    ]);
    
} catch (Exception $e) {
    error_log("M-Pesa Result Error: " . $e->getMessage());
    
    echo json_encode([
        'ResultCode' => 1,
        'ResultDesc' => 'Result processing failed'
    ]);
}
?>