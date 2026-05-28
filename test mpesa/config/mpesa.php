<?php
// config/mpesa.php - M-Pesa Configuration

// M-Pesa Sandbox Configuration
// Replace with your actual sandbox credentials
$mpesa_config = [
    'environment' => 'sandbox', // 'sandbox' or 'live'
    
    // Sandbox URLs
    'base_url' => 'https://sandbox.safaricom.co.ke',
    'auth_url' => 'https://sandbox.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials',
    'stk_push_url' => 'https://sandbox.safaricom.co.ke/mpesa/stkpush/v1/processrequest',
    'stk_query_url' => 'https://sandbox.safaricom.co.ke/mpesa/stkpushquery/v1/query',
    
    // Live URLs (uncomment when going live)
    // 'base_url' => 'https://api.safaricom.co.ke',
    // 'auth_url' => 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials',
    // 'stk_push_url' => 'https://api.safaricom.co.ke/mpesa/stkpush/v1/processrequest',
    // 'stk_query_url' => 'https://api.safaricom.co.ke/mpesa/stkpushquery/v1/query',
    
    // App Credentials
    'consumer_key' => '2NFlVUNLZrx9dRpqNWIzAQBKRorVAKbqs3kLF5N5A6a0qVeQ',
    'consumer_secret' => 'XCv81zcB369PlsUsdMnmoR3in14vGwpO1ydoMpg0wfadnE6tINFXNVvf46UGuNNf',
    'security_credential' => 'DrK5GxXVZAP7al2WK2+gEh3mjFEWPVMCAqO1OXKnaN/fhryeUDorPLqZkl5xb4/eLaVPMCsJDhqde0q/tZcf00QtwA+8ad3ED0+2s2Ve79hAx5yck/n/VeNfteNbNv9KmWTosddOUI8I8aHEt87LGVNltgsdt5R/7UiYrvUADhKm9inifGoxkGdVp7/wlIIn2eTgbR4flYbp999Ak7HIeUUCazHNxDapdKkuBV0bj05TCzzlgkDMCyKhIv0Dat/MITVSdl/1IdEJBDLrUl/aZYPdHNaQHRB/7dGLDollzgJLdNCf7M8jVB1tLgXRURqckaI4qd+TaNPdP4PN2lIbkg==',
    
    // Business Configuration
    'business_short_code' => '174379', // Sandbox test short code
    'passkey' => 'bfb279f9aa9bdbcf158e97dd71a467cd2e0c893059b10f78e6b72ada1ed2c919', // Sandbox passkey
    
    // Callback URLs - For testing, these can be dummy URLs since your billing system handles the real callbacks
    // In production, replace with your actual callback URLs where your billing system receives M-Pesa responses
    'callback_url' => 'https://portal.tonycommgroupltd.com/api/mpesa_callback.php',
    'result_url' => 'https://portal.tonycommgroupltd.com/api/mpesa_result.php',
    'queue_timeout_url' => 'https://portal.tonycommgroupltd.com/api/mpesa_timeout.php',
    
    // Transaction Details
    'transaction_type' => 'CustomerPayBillOnline',
    'account_reference' => 'TonyComm',
    'transaction_desc' => 'Payment for TonyComm Services'
];

// No need for local callback URLs since your billing system handles them
// Your existing billing system should be configured to handle M-Pesa callbacks

// Make config globally available
$GLOBALS['mpesa_config'] = $mpesa_config;

return $mpesa_config;
?>