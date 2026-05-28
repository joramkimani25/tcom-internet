<?php
// STEP 6: Replace your config/sms.php with these LIVE settings

return [
    // Africa's Talking Configuration (LIVE PRODUCTION)
    'africas_talking' => [
        'username' => 'YOUR_ACTUAL_USERNAME_HERE', // Replace with your actual AT username (NOT 'sandbox')
        'api_key' => 'YOUR_LIVE_API_KEY_HERE',     // Replace with your live API key
        'sender_id' => 'TonyComm',                 // Your approved sender ID or leave empty for default
        'enabled' => true
    ],
    
    // Safaricom SMS Gateway (backup - not needed now)
    'safaricom' => [
        'api_key' => 'YOUR_SAFARICOM_API_KEY',
        'sender_id' => 'TonyComm',
        'endpoint' => 'https://api.safaricom.co.ke/sms/v1/mt/send',
        'enabled' => false
    ],
    
    // Twilio (International backup - not needed now)
    'twilio' => [
        'account_sid' => 'YOUR_TWILIO_ACCOUNT_SID',
        'auth_token' => 'YOUR_TWILIO_AUTH_TOKEN', 
        'phone_number' => 'YOUR_TWILIO_PHONE_NUMBER',
        'enabled' => false
    ],
    
    // SMS Settings
    'settings' => [
        'default_provider' => 'africas_talking',
        'otp_template' => 'Your TonyComm verification code is: {OTP}. This code expires in 10 minutes.',
        'sender_name' => 'TonyComm',
        'max_attempts' => 5,
        'cooldown_seconds' => 60,
        'expiry_minutes' => 10
    ]
];
?>