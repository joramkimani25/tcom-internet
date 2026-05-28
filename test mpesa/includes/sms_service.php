<?php
// includes/sms_service.php - SMS Service with Africa's Talking Integration
class SMSService {
    private $config;
    
    public function __construct() {
        $this->config = require_once(__DIR__ . '/../config/sms.php');
    }
    
    /**
     * Send OTP via SMS using Africa's Talking
     */
    public function sendOTP($phoneNumber, $otp) {
        if (!$this->config['africas_talking']['enabled']) {
            // For testing/development - log the OTP
            error_log("SMS Service: OTP for $phoneNumber is: $otp");
            return [
                'success' => true,
                'message' => 'OTP sent successfully (Development mode)',
                'messageId' => 'dev_' . time()
            ];
        }
        
        // TEMPORARY: Enable this for testing without SMS
        // Uncomment the lines below to bypass SMS and use error log instead
        /*
        error_log("SMS BYPASS: OTP for $phoneNumber is: $otp");
        return [
            'success' => true,
            'message' => 'OTP sent successfully (Bypass mode - check error log)',
            'messageId' => 'bypass_' . time()
        ];
        */
        
        $username = $this->config['africas_talking']['username'];
        $apiKey = $this->config['africas_talking']['api_key'];
        $senderId = $this->config['africas_talking']['sender_id'];
        
        if (empty($username) || empty($apiKey)) {
            return [
                'success' => false,
                'message' => 'SMS service not configured',
                'error' => 'Missing API credentials'
            ];
        }
        
        // Format the message
        $message = str_replace('{OTP}', $otp, $this->config['settings']['otp_template']);
        
        // Prepare the request
        $url = 'https://api.africastalking.com/version1/messaging';
        
        $data = [
            'username' => $username,
            'to' => $phoneNumber,
            'message' => $message
        ];
        
        // Only add 'from' parameter if sender ID is provided (not needed for sandbox)
        if (!empty($senderId)) {
            $data['from'] = $senderId;
        }
        
        // Send the SMS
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
            CURLOPT_SSL_VERIFYPEER => true
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            return [
                'success' => false,
                'message' => 'Network error occurred',
                'error' => $error
            ];
        }
        
        if ($httpCode !== 201) {
            // Log detailed error for debugging
            error_log("SMS API Error - HTTP $httpCode: $response");
            
            // Return user-friendly error with details
            $errorDetail = '';
            if ($httpCode === 401) {
                $errorDetail = 'Invalid API credentials';
            } elseif ($httpCode === 400) {
                $errorDetail = 'Invalid request format';
            } elseif ($httpCode === 403) {
                $errorDetail = 'Insufficient credits or account suspended';
            } else {
                $errorDetail = "HTTP $httpCode";
            }
            
            return [
                'success' => false,
                'message' => 'SMS service error: ' . $errorDetail,
                'error' => "HTTP $httpCode: $response"
            ];
        }
        
        $responseData = json_decode($response, true);
        
        if ($responseData && isset($responseData['SMSMessageData']['Recipients'])) {
            $recipients = $responseData['SMSMessageData']['Recipients'];
            
            if (!empty($recipients) && $recipients[0]['status'] === 'Success') {
                return [
                    'success' => true,
                    'message' => 'OTP sent successfully',
                    'messageId' => $recipients[0]['messageId'] ?? null,
                    'cost' => $recipients[0]['cost'] ?? null
                ];
            } else {
                $errorMessage = $recipients[0]['status'] ?? 'Unknown error';
                return [
                    'success' => false,
                    'message' => 'Failed to send SMS',
                    'error' => $errorMessage
                ];
            }
        }
        
        return [
            'success' => false,
            'message' => 'Invalid response from SMS service',
            'error' => 'Unexpected response format'
        ];
    }
    
    /**
     * Validate phone number format for Kenya
     */
    public function validatePhoneNumber($phoneNumber) {
        // Remove spaces and special characters
        $phone = preg_replace('/[^\d+]/', '', $phoneNumber);
        
        // Check if it matches Kenyan phone number patterns
        if (preg_match('/^(\+254|254|0)([17][0-9]{8})$/', $phone)) {
            return [
                'valid' => true,
                'formatted' => $this->formatPhoneNumber($phone)
            ];
        }
        
        return [
            'valid' => false,
            'formatted' => null,
            'error' => 'Invalid Kenyan phone number format'
        ];
    }
    
    /**
     * Format phone number to international format
     */
    public function formatPhoneNumber($phoneNumber) {
        // Remove all non-digits and plus sign
        $phone = preg_replace('/[^\d+]/', '', $phoneNumber);
        
        // Convert to international format
        if (preg_match('/^0([17][0-9]{8})$/', $phone, $matches)) {
            return '+254' . $matches[1];
        } elseif (preg_match('/^254([17][0-9]{8})$/', $phone, $matches)) {
            return '+254' . $matches[1];
        } elseif (preg_match('/^\+254([17][0-9]{8})$/', $phone, $matches)) {
            return '+254' . $matches[1];
        }
        
        return $phone; // Return as-is if format not recognized
    }
    
    /**
     * Generate a secure 6-digit OTP
     */
    public function generateOTP() {
        return sprintf('%06d', mt_rand(100000, 999999));
    }
    
    /**
     * Log SMS activity (for tracking and debugging)
     */
    private function logActivity($phoneNumber, $success, $message = '', $messageId = null) {
        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'phone' => $phoneNumber,
            'success' => $success,
            'message' => $message,
            'messageId' => $messageId
        ];
        
        error_log('SMS Activity: ' . json_encode($logEntry));
    }
}

// Helper functions for backward compatibility
function generateOTP() {
    $smsService = new SMSService();
    return $smsService->generateOTP();
}

function sendOTP($phoneNumber, $otp) {
    $smsService = new SMSService();
    $result = $smsService->sendOTP($phoneNumber, $otp);
    return $result['success'];
}

function validatePhoneNumber($phoneNumber) {
    $smsService = new SMSService();
    return $smsService->validatePhoneNumber($phoneNumber);
}
?>