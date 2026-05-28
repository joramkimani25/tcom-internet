<?php
/**
 * Enhanced SMS Service - Integrates both Africa's Talking and MobiTech APIs
 * Provides unified OTP functionality for first-time user verification
 */

class EnhancedSMSService {
    private $config;
    private $mobitekConfig;
    
    public function __construct() {
        // Load existing SMS config
        $this->config = require_once(__DIR__ . '/../config/sms.php');
        
        // MobiTech configuration from OTP setup folder
        $this->mobitekConfig = [
            'api_key' => 'cc2bee9087862f43f7e11e9c1b33b8316f58c8d2d5067739ca35e9c08e8a7b88',
            'api_url' => 'https://app.mobitechtechnologies.com/sms/sendsms',
            'sender_name' => 'FULL_CIRCLE'
        ];
    }
    
    /**
     * Generate a secure OTP code
     */
    public function generateOTP($length = 6) {
        $otp = '';
        for ($i = 0; $i < $length; $i++) {
            $otp .= mt_rand(0, 9);
        }
        return $otp;
    }
    
    /**
     * Validate phone number format
     */
    public function validatePhoneNumber($phoneNumber) {
        // Remove any spaces or special characters except +
        $phone = preg_replace('/[^\d+]/', '', $phoneNumber);
        
        // Convert different formats to international format
        if (strpos($phone, '+') === 0) {
            // Already international format
            $formatted = $phone;
        } elseif (strpos($phone, '254') === 0) {
            // Starts with country code
            $formatted = '+' . $phone;
        } elseif (strpos($phone, '0') === 0) {
            // Starts with 0, convert to international
            $formatted = '+254' . substr($phone, 1);
        } else {
            // Assume it needs country code
            $formatted = '+254' . $phone;
        }
        
        // Validate format
        if (!preg_match('/^\+254[0-9]{9}$/', $formatted)) {
            return [
                'valid' => false,
                'error' => 'Invalid phone number format. Please use format: 0712345678 or +254712345678',
                'formatted' => $formatted
            ];
        }
        
        return [
            'valid' => true,
            'formatted' => $formatted,
            'error' => null
        ];
    }
    
    /**
     * Send OTP using MobiTech API (primary method)
     */
    public function sendOTPViaMobiTech($phoneNumber, $otp) {
        $message = "Your TonyComm Account verification code is: {$otp}\n\nThis code will expire in 10 minutes. Do not share this code with anyone.\n\n- FULL_CIRCLE Security";
        
        $curl = curl_init();
        
        $postData = json_encode([
            'mobile' => $phoneNumber,
            'response_type' => 'json',
            'sender_name' => $this->mobitekConfig['sender_name'],
            'service_id' => 0,
            'message' => $message
        ]);
        
        curl_setopt_array($curl, array(
            CURLOPT_URL => $this->mobitekConfig['api_url'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_ENCODING => '',
            CURLOPT_MAXREDIRS => 10,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_CUSTOMREQUEST => 'POST',
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
            CURLOPT_POSTFIELDS => $postData,
            CURLOPT_HTTPHEADER => array(
                'h_api_key: ' . $this->mobitekConfig['api_key'],
                'Content-Type: application/json'
            ),
        ));

        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($error) {
            return [
                'success' => false,
                'message' => 'Network error occurred',
                'error' => $error,
                'provider' => 'mobitech'
            ];
        }

        $responseData = json_decode($response, true);
        
        if ($httpCode === 200 && $responseData) {
            if (isset($responseData['status_code']) && $responseData['status_code'] == '1000') {
                return [
                    'success' => true,
                    'message' => 'OTP sent successfully via MobiTech',
                    'messageId' => $responseData['message_id'] ?? 'unknown',
                    'provider' => 'mobitech',
                    'cost' => $responseData['message_cost'] ?? 0,
                    'balance' => $responseData['credit_balance'] ?? 0
                ];
            } else {
                return [
                    'success' => false,
                    'message' => 'SMS sending failed: ' . ($responseData['status_desc'] ?? 'Unknown error'),
                    'error' => $responseData,
                    'provider' => 'mobitech'
                ];
            }
        }

        return [
            'success' => false,
            'message' => 'Invalid response from SMS provider',
            'error' => "HTTP {$httpCode}: {$response}",
            'provider' => 'mobitech'
        ];
    }
    
    /**
     * Send OTP using Africa's Talking API (fallback method)
     */
    public function sendOTPViaAfricasTalking($phoneNumber, $otp) {
        if (!$this->config['africas_talking']['enabled']) {
            return [
                'success' => false,
                'message' => 'Africa\'s Talking service is disabled',
                'provider' => 'africas_talking'
            ];
        }
        
        $username = $this->config['africas_talking']['username'];
        $apiKey = $this->config['africas_talking']['api_key'];
        $senderId = $this->config['africas_talking']['sender_id'];
        
        if (empty($username) || empty($apiKey)) {
            return [
                'success' => false,
                'message' => 'Africa\'s Talking service not configured',
                'error' => 'Missing API credentials',
                'provider' => 'africas_talking'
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
        
        if (!empty($senderId)) {
            $data['from'] = $senderId;
        }
        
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
                'error' => $error,
                'provider' => 'africas_talking'
            ];
        }
        
        if ($httpCode !== 201) {
            return [
                'success' => false,
                'message' => 'SMS sending failed',
                'error' => "HTTP {$httpCode}: {$response}",
                'provider' => 'africas_talking'
            ];
        }
        
        return [
            'success' => true,
            'message' => 'OTP sent successfully via Africa\'s Talking',
            'messageId' => time(),
            'provider' => 'africas_talking'
        ];
    }
    
    /**
     * Send OTP with automatic fallback between providers
     */
    public function sendOTP($phoneNumber, $otp = null) {
        // Generate OTP if not provided
        if ($otp === null) {
            $otp = $this->generateOTP();
        }
        
        // For development/testing - uncomment to bypass SMS
        /*
        error_log("SMS BYPASS: OTP for $phoneNumber is: $otp");
        return [
            'success' => true,
            'message' => 'OTP sent successfully (Development mode - check error log)',
            'messageId' => 'dev_' . time(),
            'otp' => $otp,
            'provider' => 'development'
        ];
        */
        
        // Try MobiTech first (your preferred provider)
        $result = $this->sendOTPViaMobiTech($phoneNumber, $otp);
        
        if ($result['success']) {
            $result['otp'] = $otp;
            return $result;
        }
        
        // Log MobiTech failure
        error_log("MobiTech SMS failed for $phoneNumber: " . $result['message']);
        
        // Fallback to Africa's Talking
        $fallbackResult = $this->sendOTPViaAfricasTalking($phoneNumber, $otp);
        
        if ($fallbackResult['success']) {
            $fallbackResult['otp'] = $otp;
            $fallbackResult['message'] .= ' (fallback after MobiTech failure)';
            return $fallbackResult;
        }
        
        // Both failed
        error_log("Both SMS providers failed for $phoneNumber. MobiTech: " . $result['message'] . ", Africa's Talking: " . $fallbackResult['message']);
        
        return [
            'success' => false,
            'message' => 'Unable to send SMS. Both providers failed.',
            'error' => [
                'mobitech' => $result,
                'africas_talking' => $fallbackResult
            ],
            'otp' => $otp // Still return OTP for logging/debugging
        ];
    }
    
    /**
     * Store OTP in session for verification
     */
    public function storeOTPInSession($phoneNumber, $otp, $customerId = null) {
        $_SESSION['signup_phone'] = $phoneNumber;
        $_SESSION['signup_otp'] = $otp;
        $_SESSION['otp_expires'] = time() + (10 * 60); // 10 minutes
        $_SESSION['otp_attempts'] = 0; // Reset attempts
        
        if ($customerId) {
            $_SESSION['signup_customer_id'] = $customerId;
        }
    }
    
    /**
     * Verify OTP from session
     */
    public function verifyOTP($inputOTP) {
        // Check if OTP exists in session
        if (!isset($_SESSION['signup_otp'])) {
            return [
                'success' => false,
                'message' => 'No OTP found. Please request a new one.',
                'error' => 'no_otp_in_session'
            ];
        }
        
        // Check if OTP has expired
        if (time() > $_SESSION['otp_expires']) {
            // Clean up expired OTP
            unset($_SESSION['signup_otp'], $_SESSION['otp_expires'], $_SESSION['otp_attempts']);
            return [
                'success' => false,
                'message' => 'OTP has expired. Please request a new one.',
                'error' => 'expired'
            ];
        }
        
        // Check attempt limit
        $attempts = $_SESSION['otp_attempts'] ?? 0;
        if ($attempts >= 3) {
            // Clean up after too many attempts
            unset($_SESSION['signup_otp'], $_SESSION['otp_expires'], $_SESSION['otp_attempts']);
            return [
                'success' => false,
                'message' => 'Too many invalid attempts. Please request a new OTP.',
                'error' => 'too_many_attempts'
            ];
        }
        
        // Verify OTP
        if ($inputOTP === $_SESSION['signup_otp']) {
            // Success - clean up OTP data but keep customer info for profile setup
            $customerId = $_SESSION['signup_customer_id'] ?? null;
            unset($_SESSION['signup_otp'], $_SESSION['otp_expires'], $_SESSION['otp_attempts']);
            
            return [
                'success' => true,
                'message' => 'OTP verified successfully',
                'customer_id' => $customerId
            ];
        } else {
            // Invalid OTP - increment attempts
            $_SESSION['otp_attempts'] = $attempts + 1;
            $remainingAttempts = 3 - $_SESSION['otp_attempts'];
            
            return [
                'success' => false,
                'message' => "Invalid OTP. You have {$remainingAttempts} attempts remaining.",
                'error' => 'invalid_otp',
                'attempts_remaining' => $remainingAttempts
            ];
        }
    }
    
    /**
     * Clean up OTP session data
     */
    public function clearOTPSession() {
        unset($_SESSION['signup_phone'], $_SESSION['signup_customer_id'], $_SESSION['signup_otp'], $_SESSION['otp_expires'], $_SESSION['otp_attempts']);
    }
}
?>