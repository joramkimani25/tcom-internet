<?php
/**
 * M-Pesa Callback Handler
 * This file receives callbacks from Safaricom when payments are processed
 */

// Set content type for JSON response
header('Content-Type: application/json');

// Log all incoming requests
$logData = [
    'timestamp' => date('Y-m-d H:i:s'),
    'method' => $_SERVER['REQUEST_METHOD'],
    'headers' => getallheaders(),
    'body' => file_get_contents('php://input'),
    'get' => $_GET,
    'post' => $_POST
];

file_put_contents(__DIR__ . '/mpesa_callback.log', json_encode($logData) . "\n", FILE_APPEND | LOCK_EX);

try {
    // Get the raw POST data
    $json = file_get_contents('php://input');
    $data = json_decode($json, true);
    
    if (!$data) {
        throw new Exception('Invalid JSON data received');
    }
    
    // Log the callback data
    error_log("M-Pesa Callback Received: " . json_encode($data));
    
    // Extract callback data
    $stkCallback = $data['Body']['stkCallback'] ?? null;
    
    if (!$stkCallback) {
        throw new Exception('Invalid callback structure');
    }
    
    $merchantRequestId = $stkCallback['MerchantRequestID'] ?? null;
    $checkoutRequestId = $stkCallback['CheckoutRequestID'] ?? null;
    $resultCode = $stkCallback['ResultCode'] ?? null;
    $resultDesc = $stkCallback['ResultDesc'] ?? null;
    
    // Initialize M-Pesa service
    $mpesa = new MpesaService();
    
    // Prepare update data
    $updateData = [
        'merchant_request_id' => $merchantRequestId,
        'result_code' => $resultCode,
        'result_desc' => $resultDesc,
        'callback_data' => $data
    ];
    
    // Process based on result code
    if ($resultCode == 0) {
        // Success
        $updateData['status'] = 'completed';
        
        // Extract metadata
        $callbackMetadata = $stkCallback['CallbackMetadata']['Item'] ?? [];
        
        foreach ($callbackMetadata as $item) {
            switch ($item['Name']) {
                case 'Amount':
                    $updateData['amount'] = $item['Value'];
                    break;
                case 'MpesaReceiptNumber':
                    $updateData['mpesa_receipt_number'] = $item['Value'];
                    break;
                case 'TransactionDate':
                    $updateData['transaction_date'] = date('Y-m-d H:i:s', strtotime($item['Value']));
                    break;
                case 'PhoneNumber':
                    $updateData['phone_number'] = $item['Value'];
                    break;
            }
        }
        
        // Log successful payment
        error_log("M-Pesa Payment Successful: " . $checkoutRequestId . " - Receipt: " . ($updateData['mpesa_receipt_number'] ?? 'N/A'));
        
    } else {
        // Failed or cancelled
        $updateData['status'] = 'failed';
        
        // Common error codes
        $errorMessages = [
            1 => 'Insufficient funds',
            17 => 'User cancelled transaction',
            26 => 'Invalid phone number',
            2001 => 'Invalid PIN',
            1032 => 'Transaction cancelled by user',
            1037 => 'Timeout - User cannot be reached'
        ];
        
        $updateData['error_message'] = $errorMessages[$resultCode] ?? $resultDesc;
        
        error_log("M-Pesa Payment Failed: " . $checkoutRequestId . " - Error: " . $updateData['error_message']);
    }
    
    // Update transaction in database
    if ($checkoutRequestId) {
        $success = $mpesa->updateTransaction($checkoutRequestId, $updateData);
        
        if ($success) {
            // Send notification or trigger other actions
            if ($resultCode == 0) {
                // Payment successful - you can add code here to:
                // - Send confirmation email/SMS
                // - Update user account balance
                // - Activate services
                // - Generate receipt
                sendPaymentNotification($checkoutRequestId, $updateData);
            }
            
            // Return success response
            echo json_encode([
                'ResultCode' => 0,
                'ResultDesc' => 'Callback processed successfully'
            ]);
        } else {
            throw new Exception('Failed to update transaction');
        }
    } else {
        throw new Exception('No checkout request ID provided');
    }
    
} catch (Exception $e) {
    // Log error
    error_log("M-Pesa Callback Error: " . $e->getMessage());
    
    // Return error response
    echo json_encode([
        'ResultCode' => 1,
        'ResultDesc' => 'Callback processing failed: ' . $e->getMessage()
    ]);
}

/**
 * Send payment notification (customize as needed)
 */
function sendPaymentNotification($checkoutRequestId, $paymentData) {
    try {
        global $pdo;
        
        // Get detailed transaction and customer information
        $stmt = $pdo->prepare("
            SELECT t.*, c.email, c.phone_number as customer_phone, c.name,
                   i.invoice_number, i.total_amount as invoice_total,
                   p.id as payment_id
            FROM mpesa_transactions t
            LEFT JOIN customers c ON t.customer_id = c.id
            LEFT JOIN invoices i ON t.invoice_id = i.id
            LEFT JOIN payments p ON p.mpesa_transaction_id = t.id
            WHERE t.checkout_request_id = ?
        ");
        $stmt->execute([$checkoutRequestId]);
        $transaction = $stmt->fetch();
        
        if ($transaction && !empty($transaction['email'])) {
            // Send payment confirmation email
            $subject = "Payment Confirmation - TonyComm Services";
            
            if (!empty($transaction['invoice_number'])) {
                $subject = "Payment Received for Invoice #" . $transaction['invoice_number'];
            }
            
            $message = buildPaymentEmailTemplate($transaction, $paymentData);
            
            // Send email (uncomment when ready)
            // mail($transaction['email'], $subject, $message, getEmailHeaders());
            
            error_log("Payment notification prepared for: " . $transaction['email']);
        }
        
        // Send SMS notification using your existing SMS service
        if (!empty($transaction['customer_phone'])) {
            sendPaymentSMS($transaction, $paymentData);
        }
        
        // Log successful notification
        error_log("Payment notification sent for transaction: " . $checkoutRequestId);
        
    } catch (Exception $e) {
        error_log("Notification Error: " . $e->getMessage());
    }
}

/**
 * Build payment confirmation email template
 */
function buildPaymentEmailTemplate($transaction, $paymentData) {
    $amount = number_format($paymentData['amount'], 2);
    $receiptNumber = $paymentData['mpesa_receipt_number'];
    $customerName = $transaction['name'] ?? 'Valued Customer';
    
    $html = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; color: #333; }
            .header { background: #00a651; color: white; padding: 20px; text-align: center; }
            .content { padding: 20px; }
            .amount { font-size: 24px; font-weight: bold; color: #00a651; }
            .details { background: #f8f9fa; padding: 15px; margin: 15px 0; }
        </style>
    </head>
    <body>
        <div class='header'>
            <h2>Payment Confirmation</h2>
        </div>
        <div class='content'>
            <p>Dear {$customerName},</p>
            <p>We have successfully received your M-Pesa payment.</p>
            
            <div class='details'>
                <h3>Payment Details:</h3>
                <p><strong>Amount:</strong> <span class='amount'>KES {$amount}</span></p>
                <p><strong>M-Pesa Receipt:</strong> {$receiptNumber}</p>
                <p><strong>Date:</strong> " . date('d M Y, H:i') . "</p>";
    
    if (!empty($transaction['invoice_number'])) {
        $html .= "<p><strong>Invoice:</strong> #{$transaction['invoice_number']}</p>";
    }
    
    $html .= "
            </div>
            
            <p>Thank you for choosing TonyComm Services!</p>
            <p>If you have any questions, please contact our support team.</p>
        </div>
    </body>
    </html>";
    
    return $html;
}

/**
 * Send payment SMS notification
 */
function sendPaymentSMS($transaction, $paymentData) {
    try {
        require_once __DIR__ . '/../includes/sms_service.php';
        
        $amount = number_format($paymentData['amount'], 2);
        $receiptNumber = $paymentData['mpesa_receipt_number'];
        
        $message = "Payment received! KES {$amount} has been successfully processed. ";
        $message .= "M-Pesa Receipt: {$receiptNumber}. Thank you for choosing TonyComm Services.";
        
        // Use your existing SMS service
        $smsService = new SMSService();
        $result = $smsService->sendSMS($transaction['customer_phone'], $message);
        
        if ($result['success']) {
            error_log("Payment SMS sent successfully to: " . $transaction['customer_phone']);
        } else {
            error_log("Payment SMS failed: " . $result['message']);
        }
        
    } catch (Exception $e) {
        error_log("SMS Notification Error: " . $e->getMessage());
    }
}

/**
 * Get email headers for HTML emails
 */
function getEmailHeaders() {
    return [
        'MIME-Version: 1.0',
        'Content-type: text/html; charset=UTF-8',
        'From: TonyComm Services <noreply@tonycommgroupltd.com>',
        'Reply-To: support@tonycommgroupltd.com',
        'X-Mailer: PHP/' . phpversion()
    ];
}
?>