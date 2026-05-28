<?php
// includes/mpesa_service.php - M-Pesa STK Push Service (Database-free version)

require_once __DIR__ . '/../config/mpesa.php';

class MpesaService {
    private $config;
    
    public function __construct() {
        global $mpesa_config;
        $this->config = $mpesa_config;
    }
    
    /**
     * Generate access token for M-Pesa API
     */
    public function getAccessToken() {
        try {
            $credentials = base64_encode($this->config['consumer_key'] . ':' . $this->config['consumer_secret']);
            
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => $this->config['auth_url'],
                CURLOPT_HTTPHEADER => ['Authorization: Basic ' . $credentials],
                CURLOPT_HEADER => false,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            
            $response = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            
            if ($httpCode == 200) {
                $result = json_decode($response, true);
                return $result['access_token'] ?? null;
            }
            
            error_log("M-Pesa Auth Error: " . $response);
            return null;
            
        } catch (Exception $e) {
            error_log("M-Pesa Auth Exception: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * Generate password for STK Push
     */
    private function generatePassword($timestamp = null) {
        if (!$timestamp) {
            $timestamp = date('YmdHis');
        }
        
        $password = base64_encode(
            $this->config['business_short_code'] . 
            $this->config['passkey'] . 
            $timestamp
        );
        
        return ['password' => $password, 'timestamp' => $timestamp];
    }
    
    /**
     * Initiate STK Push payment (Database-free version)
     */
    public function initiateSTKPush($phone, $amount, $account_reference = null, $transaction_desc = null) {
        try {
            // Get access token
            $access_token = $this->getAccessToken();
            if (!$access_token) {
                return ['success' => false, 'message' => 'Failed to get access token'];
            }
            
            // Format phone number
            $phone = $this->formatPhoneNumber($phone);
            if (!$phone) {
                return ['success' => false, 'message' => 'Invalid phone number format'];
            }
            
            // Generate password and timestamp
            $passwordData = $this->generatePassword();
            
            // Prepare request data
            $requestData = [
                'BusinessShortCode' => $this->config['business_short_code'],
                'Password' => $passwordData['password'],
                'Timestamp' => $passwordData['timestamp'],
                'TransactionType' => $this->config['transaction_type'],
                'Amount' => (int)$amount,
                'PartyA' => $phone,
                'PartyB' => $this->config['business_short_code'],
                'PhoneNumber' => $phone,
                'CallBackURL' => $this->config['callback_url'],
                'AccountReference' => $account_reference ?? $this->config['account_reference'],
                'TransactionDesc' => $transaction_desc ?? $this->config['transaction_desc']
            ];
            
            // Log the request for debugging
            error_log("M-Pesa STK Push Request: " . json_encode($requestData));
            
            // Make API request
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => $this->config['stk_push_url'],
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $access_token,
                    'Content-Type: application/json'
                ],
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($requestData),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            
            $response = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            curl_close($curl);
            
            $result = json_decode($response, true);
            
            // Log the response for debugging
            error_log("M-Pesa STK Push Response (HTTP $httpCode): " . $response);
            
            if ($httpCode == 200 && isset($result['CheckoutRequestID'])) {
                return [
                    'success' => true,
                    'message' => 'STK Push sent successfully',
                    'data' => [
                        'CheckoutRequestID' => $result['CheckoutRequestID'],
                        'MerchantRequestID' => $result['MerchantRequestID'],
                        'ResponseCode' => $result['ResponseCode'],
                        'ResponseDescription' => $result['ResponseDescription'],
                        'CustomerMessage' => $result['CustomerMessage'] ?? 'Check your phone for M-Pesa prompt'
                    ]
                ];
            } else {
                error_log("M-Pesa STK Push Error: " . $response);
                return [
                    'success' => false,
                    'message' => $result['errorMessage'] ?? $result['ResponseDescription'] ?? 'STK Push failed',
                    'error_code' => $result['errorCode'] ?? $result['ResponseCode'] ?? 'UNKNOWN'
                ];
            }
            
        } catch (Exception $e) {
            error_log("M-Pesa STK Push Exception: " . $e->getMessage());
            return ['success' => false, 'message' => 'System error occurred'];
        }
    }
    
    /**
     * Query STK Push transaction status
     */
    public function querySTKPush($checkoutRequestId) {
        try {
            $access_token = $this->getAccessToken();
            if (!$access_token) {
                return ['success' => false, 'message' => 'Failed to get access token'];
            }
            
            $passwordData = $this->generatePassword();
            
            $requestData = [
                'BusinessShortCode' => $this->config['business_short_code'],
                'Password' => $passwordData['password'],
                'Timestamp' => $passwordData['timestamp'],
                'CheckoutRequestID' => $checkoutRequestId
            ];
            
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => $this->config['stk_query_url'],
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $access_token,
                    'Content-Type: application/json'
                ],
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => json_encode($requestData),
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            
            $response = curl_exec($curl);
            curl_close($curl);
            
            return ['success' => true, 'data' => json_decode($response, true)];
            
        } catch (Exception $e) {
            error_log("M-Pesa Query Exception: " . $e->getMessage());
            return ['success' => false, 'message' => 'Query failed'];
        }
    }
    
    /**
     * Format phone number to M-Pesa format (254xxxxxxxxx)
     */
    private function formatPhoneNumber($phone) {
        // Remove any non-numeric characters
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Handle different formats
        if (strlen($phone) == 10 && substr($phone, 0, 1) == '0') {
            // 0xxxxxxxxx -> 254xxxxxxxxx
            return '254' . substr($phone, 1);
        } elseif (strlen($phone) == 9) {
            // xxxxxxxxx -> 254xxxxxxxxx
            return '254' . $phone;
        } elseif (strlen($phone) == 12 && substr($phone, 0, 3) == '254') {
            // Already in correct format
            return $phone;
        }
        
        return null; // Invalid format
    }
    

}
?>