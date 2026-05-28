<?php
// api/mpesa_timeout.php - M-Pesa Timeout Handler

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/mpesa_service.php';

// Set content type for JSON response
header('Content-Type: application/json');

// Log all incoming requests
$logData = [
    'timestamp' => date('Y-m-d H:i:s'),
    'endpoint' => 'timeout',
    'method' => $_SERVER['REQUEST_METHOD'],
    'body' => file_get_contents('php://input')
];

file_put_contents(__DIR__ . '/mpesa_timeout.log', json_encode($logData) . "\n", FILE_APPEND | LOCK_EX);

try {
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    error_log("M-Pesa Timeout Received: " . json_encode($data));
    
    // Extract timeout data
    $checkoutRequestId = $data['CheckoutRequestID'] ?? null;
    
    if ($checkoutRequestId) {
        // Update transaction status to timeout/failed
        $mpesa = new MpesaService();
        $updateData = [
            'status' => 'failed',
            'error_message' => 'Transaction timeout',
            'result_code' => 1037,
            'result_desc' => 'Timeout - Transaction expired'
        ];
        
        $mpesa->updateTransaction($checkoutRequestId, $updateData);
        
        error_log("M-Pesa Transaction Timeout: " . $checkoutRequestId);
    }
    
    echo json_encode([
        'ResultCode' => 0,
        'ResultDesc' => 'Timeout processed successfully'
    ]);
    
} catch (Exception $e) {
    error_log("M-Pesa Timeout Error: " . $e->getMessage());
    
    echo json_encode([
        'ResultCode' => 1,
        'ResultDesc' => 'Timeout processing failed'
    ]);
}
?>