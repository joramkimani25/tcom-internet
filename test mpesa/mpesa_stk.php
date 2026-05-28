<?php
/**
 * Clean M-Pesa STK Push Service
 * Simple, database-free implementation that just sends STK push
 */

class MpesaSTK {
    private $consumerKey;
    private $consumerSecret;
    private $businessShortCode;
    private $passkey;
    private $callbackUrl;
    private $baseUrl;
    
    public function __construct() {
        // Sandbox credentials
        $this->consumerKey = '2NFlVUNLZrx9dRpqNWIzAQBKRorVAKbqs3kLF5N5A6a0qVeQ';
        $this->consumerSecret = 'XCv81zcB369PlsUsdMnmoR3in14vGwpO1ydoMpg0wfadnE6tINFXNVvf46UGuNNf';
        $this->businessShortCode = '174379';
        $this->passkey = 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919';
        $this->callbackUrl = 'https://portal.tonycommgroupltd.com/api/mpesa_callback.php';
        $this->baseUrl = 'https://sandbox.safaricom.co.ke';
    }
    
    /**
     * Get OAuth access token
     */
    public function getAccessToken() {
        $url = $this->baseUrl . '/oauth/v1/generate?grant_type=client_credentials';
        $credentials = base64_encode($this->consumerKey . ':' . $this->consumerSecret);
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Basic ' . $credentials]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode == 200) {
            $data = json_decode($response, true);
            return $data['access_token'] ?? null;
        }
        
        return null;
    }
    
    /**
     * Format phone number to M-Pesa format
     */
    private function formatPhone($phone) {
        // Remove any non-numeric characters
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Convert to 254 format
        if (strlen($phone) == 10 && substr($phone, 0, 1) == '0') {
            return '254' . substr($phone, 1);
        } elseif (strlen($phone) == 9) {
            return '254' . $phone;
        } elseif (strlen($phone) == 12 && substr($phone, 0, 3) == '254') {
            return $phone;
        }
        
        return null;
    }
    
    /**
     * Generate password for STK push
     */
    private function generatePassword() {
        $timestamp = date('YmdHis');
        $password = base64_encode($this->businessShortCode . $this->passkey . $timestamp);
        return ['password' => $password, 'timestamp' => $timestamp];
    }
    
    /**
     * Send STK Push
     */
    public function sendSTKPush($phone, $amount, $reference = null, $description = null) {
        // Get access token
        $token = $this->getAccessToken();
        if (!$token) {
            return ['success' => false, 'message' => 'Failed to get access token'];
        }
        
        // Format phone
        $formattedPhone = $this->formatPhone($phone);
        if (!$formattedPhone) {
            return ['success' => false, 'message' => 'Invalid phone number format'];
        }
        
        // Generate password
        $passwordData = $this->generatePassword();
        
        // Prepare request
        $url = $this->baseUrl . '/mpesa/stkpush/v1/processrequest';
        $data = [
            'BusinessShortCode' => $this->businessShortCode,
            'Password' => $passwordData['password'],
            'Timestamp' => $passwordData['timestamp'],
            'TransactionType' => 'CustomerPayBillOnline',
            'Amount' => (int)$amount,
            'PartyA' => $formattedPhone,
            'PartyB' => $this->businessShortCode,
            'PhoneNumber' => $formattedPhone,
            'CallBackURL' => $this->callbackUrl,
            'AccountReference' => $reference ?: 'TonyComm-' . time(),
            'TransactionDesc' => $description ?: 'Payment for TonyComm Services'
        ];
        
        // Send request
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Authorization: Bearer ' . $token,
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        $result = json_decode($response, true);
        
        if ($httpCode == 200 && isset($result['CheckoutRequestID'])) {
            return [
                'success' => true,
                'message' => 'STK Push sent successfully',
                'checkout_request_id' => $result['CheckoutRequestID'],
                'merchant_request_id' => $result['MerchantRequestID'],
                'response_description' => $result['ResponseDescription'] ?? 'Success'
            ];
        }
        
        return [
            'success' => false,
            'message' => $result['errorMessage'] ?? $result['ResponseDescription'] ?? 'STK Push failed',
            'error_code' => $result['errorCode'] ?? 'UNKNOWN'
        ];
    }
}
?>