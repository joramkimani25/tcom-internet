<?php
// login.php - Enhanced with Integrated OTP System (Updated)
ob_start(); // Start output buffering to prevent header issues

// Suppress all errors and warnings to prevent header issues
error_reporting(0);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

session_start();
require_once 'config/database.php';
require_once 'includes/sms_service.php';
require_once 'includes/enhanced_sms_service.php';
require_once 'includes/SessionManager.php';

$error = '';
$success = '';

// Check for logout success message
if (isset($_GET['logout']) && $_GET['logout'] === 'success') {
    $success = 'You have been logged out successfully.';
}

$action = isset($_POST['action']) ? $_POST['action'] : 'login';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $phone_number = isset($_POST['phone_number']) && $_POST['phone_number'] !== null ? trim($_POST['phone_number']) : '';
    
    if ($action === 'login') {
        // Existing user login
        $password = isset($_POST['password']) ? trim($_POST['password']) : '';
        
        if (empty($phone_number) || empty($password)) {
            $error = "Please enter both phone number and password";
        } else {
            try {
                // Try to find customer with different phone number formats
                $customer = null;
                $smsService = new SMSService();
                $validation = $smsService->validatePhoneNumber($phone_number);
                
                $phoneFormats = [
                    $phone_number,                                          // Original input
                    $validation['valid'] ? $validation['formatted'] : '',  // +254712345678
                    $validation['valid'] ? ltrim($validation['formatted'], '+') : '', // 254712345678
                    $validation['valid'] ? '0' . substr($validation['formatted'], 4) : '' // 0712345678
                ];
                
                // Remove empty formats
                $phoneFormats = array_filter($phoneFormats);
                
                foreach ($phoneFormats as $format) {
                    $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone_number = ?");
                    $stmt->execute([$format]);
                    $customer = $stmt->fetch();
                    if ($customer) {
                        break; // Found customer, stop searching
                    }
                }
                
                if ($customer && !empty($customer['password']) && password_verify($password, $customer['password'])) {
                    $_SESSION['customer_id'] = $customer['id'];
                    $_SESSION['customer_name'] = $customer['name'] ?? 'Customer';
                    
                    // Create session record for tracking
                    $sessionManager = new SessionManager($pdo);
                    $sessionManager->createSession($customer['id']);
                    
                    header('Location: dashboard.php');
                    exit();
                } else {
                    $error = "Invalid phone number or password";
                }
            } catch (Exception $e) {
                $error = "System error: " . $e->getMessage();
            }
        }
    } elseif ($action === 'signup') {
        // First-time user signup with enhanced OTP
        if (empty($phone_number)) {
            $error = "Please enter your phone number";
        } else {
            try {
                // Use enhanced SMS service
                $enhancedSMS = new EnhancedSMSService();
                $validation = $enhancedSMS->validatePhoneNumber($phone_number);
                
                if (!$validation['valid']) {
                    $error = $validation['error'];
                } else {
                    $normalized_phone = $validation['formatted'];
                    
                    // Check if customer exists in database with multiple phone formats
                    $customer = null;
                    $phoneFormats = [
                        $normalized_phone,                          // +254712345678
                        ltrim($normalized_phone, '+'),             // 254712345678
                        '0' . substr($normalized_phone, 4),        // 0712345678
                        $phone_number                              // Original input
                    ];
                    
                    foreach ($phoneFormats as $format) {
                        $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone_number = ?");
                        $stmt->execute([$format]);
                        $customer = $stmt->fetch();
                        if ($customer) {
                            break; // Found customer, stop searching
                        }
                    }
                    
                    if ($customer) {
                        // Check if already verified (has password)
                        if (!empty($customer['password'])) {
                            $error = "Account already exists and is verified. Please use Login instead.";
                        } else {
                            // Customer exists but not verified - send OTP
                            $smsResult = $enhancedSMS->sendOTP($normalized_phone);
                            
                            if ($smsResult['success']) {
                                // Store OTP data in session
                                $enhancedSMS->storeOTPInSession($normalized_phone, $smsResult['otp'], $customer['id']);
                                
                                // Log OTP attempt in database
                                $logStmt = $pdo->prepare("
                                    INSERT INTO otp_logs (phone_number, customer_id, otp_code, purpose, provider, status, message_id, provider_response, expires_at)
                                    VALUES (?, ?, ?, 'signup', ?, 'sent', ?, ?, ?)
                                ");
                                $logStmt->execute([
                                    $normalized_phone,
                                    $customer['id'],
                                    $smsResult['otp'],
                                    $smsResult['provider'],
                                    $smsResult['messageId'] ?? null,
                                    json_encode($smsResult),
                                    date('Y-m-d H:i:s', time() + 600) // 10 minutes
                                ]);
                                
                                header('Location: ?verify_otp=1');
                                exit();
                            } else {
                                $error = "Failed to send verification code: " . $smsResult['message'];
                                // Log failure
                                error_log("OTP sending failed for $normalized_phone: " . json_encode($smsResult));
                            }
                        }
                    } else {
                        $error = "Phone number not found in our system. Please contact support to register your service first.";
                    }
                }
            } catch (Exception $e) {
                $error = "System error: " . $e->getMessage();
                error_log("Signup error for $phone_number: " . $e->getMessage());
            }
        }
    } elseif ($action === 'verify_otp') {
        // Enhanced OTP verification
        $otp = isset($_POST['otp']) ? trim($_POST['otp']) : '';
        
        if (empty($otp)) {
            $error = "Please enter the verification code";
        } else {
            try {
                $enhancedSMS = new EnhancedSMSService();
                $verificationResult = $enhancedSMS->verifyOTP($otp);
                
                if ($verificationResult['success']) {
                    $customerId = $verificationResult['customer_id'];
                    
                    // Update OTP log as verified
                    $updateLogStmt = $pdo->prepare("
                        UPDATE otp_logs 
                        SET status = 'verified', verified_at = NOW(), attempts = attempts + 1
                        WHERE customer_id = ? AND status = 'sent' AND expires_at > NOW()
                        ORDER BY created_at DESC LIMIT 1
                    ");
                    $updateLogStmt->execute([$customerId]);
                    
                    // Mark customer as phone verified
                    $updateCustomerStmt = $pdo->prepare("
                        UPDATE customers 
                        SET phone_verified = 1, verification_date = NOW(), updated_at = NOW()
                        WHERE id = ?
                    ");
                    $updateCustomerStmt->execute([$customerId]);
                    
                    // Set up session for profile completion
                    $_SESSION['setup_customer_id'] = $customerId;
                    $enhancedSMS->clearOTPSession();
                    
                    // Redirect immediately to profile setup
                    header('Location: profile.php');
                    exit();
                    
                } else {
                    $error = $verificationResult['message'];
                    
                    // Update attempts in database if customer ID is available
                    if (isset($_SESSION['signup_customer_id'])) {
                        $updateAttemptsStmt = $pdo->prepare("
                            UPDATE otp_logs 
                            SET attempts = attempts + 1
                            WHERE customer_id = ? AND status = 'sent' AND expires_at > NOW()
                            ORDER BY created_at DESC LIMIT 1
                        ");
                        $updateAttemptsStmt->execute([$_SESSION['signup_customer_id']]);
                    }
                    
                    // If OTP expired or too many attempts, mark as expired in database
                    if (in_array($verificationResult['error'], ['expired', 'too_many_attempts'])) {
                        if (isset($_SESSION['signup_customer_id'])) {
                            $expireLogStmt = $pdo->prepare("
                                UPDATE otp_logs 
                                SET status = 'expired'
                                WHERE customer_id = ? AND status = 'sent'
                                ORDER BY created_at DESC LIMIT 1
                            ");
                            $expireLogStmt->execute([$_SESSION['signup_customer_id']]);
                        }
                    }
                }
            } catch (Exception $e) {
                $error = "Verification failed: " . $e->getMessage();
                error_log("OTP verification error: " . $e->getMessage());
            }
        }
    }
}


?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title>Login - TonyComm WiFi</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="css/app.css" rel="stylesheet">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <style>
        :root {
            --primary: #4f46e5;
            --primary-dark: #4338ca;
            --primary-light: #e0e7ff;
            --text: #1f2937;
            --text-light: #6b7280;
            --text-lighter: #9ca3af;
            --background: #f8fafc;
            --white: #ffffff;
            --error: #ef4444;
            --error-light: #fef2f2;
            --success: #10b981;
            --border: #e5e7eb;
            --radius: 12px;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
        }
        
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--background);
            margin: 0;
            padding: 0;
            min-height: 100vh;
            color: var(--text);
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }
        
        .login-container {
            min-height: 100vh;
            background: var(--background);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px;
            position: relative;
        }
        
        .login-logo {
            margin-bottom: 32px;
            text-align: center;
        }
        
        .login-logo img {
            height: 70px;
            width: auto;
            /* Remove filters to show original logo colors */
        }
        
        .login-card {
            background: var(--white);
            width: 100%;
            max-width: 420px;
            padding: 48px;
            border: 1px solid var(--border);
            border-radius: 16px;
            box-shadow: var(--shadow-lg);
        }
        
        .login-header {
            text-align: left;
            margin-bottom: 32px;
        }
        
        .login-title {
            font-size: 28px;
            font-weight: 700;
            color: var(--text);
            margin: 0 0 8px 0;
            line-height: 1.2;
        }
        
        .login-subtitle {
            font-size: 16px;
            color: var(--text-light);
            margin: 0;
            line-height: 1.5;
            font-weight: 400;
        }
        
        .form-group {
            margin-bottom: 24px;
        }
        
        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            color: var(--text);
            margin-bottom: 8px;
        }
        
        .form-control {
            width: 100%;
            padding: 16px;
            border: 1px solid var(--border);
            border-radius: var(--radius);
            font-size: 16px;
            color: var(--text);
            background: var(--white);
            transition: all 0.2s ease;
            box-sizing: border-box;
            -webkit-appearance: none;
            appearance: none;
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-light);
        }
        
        .form-control::placeholder {
            color: var(--text-lighter);
        }
        
        .btn {
            width: 100%;
            padding: 16px 24px;
            background: linear-gradient(135deg, #4f46e5, #4338ca);
            border: none;
            border-radius: var(--radius);
            color: var(--white);
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: var(--shadow);
            margin-top: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            position: relative;
            overflow: hidden;
        }
        
        .btn:hover {
            background: linear-gradient(135deg, #4338ca, #3730a3);
            transform: translateY(-1px);
            box-shadow: var(--shadow-lg);
        }
        
        .btn:active {
            transform: translateY(0);
            box-shadow: var(--shadow);
        }
        
        .btn:disabled {
            background: var(--text-lighter);
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }
        
        .btn-content {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            z-index: 1;
        }
        
        .btn-content i {
            font-size: 14px;
        }
        
        .btn-content span {
            font-weight: 600;
        }
        
        .forgot-password {
            text-align: right;
            margin-bottom: 24px;
        }
        
        .forgot-password a {
            color: var(--primary);
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
        }
        
        .forgot-password a:hover {
            text-decoration: underline;
        }
        
        .alert {
            background: var(--error-light);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: var(--error);
            padding: 14px 16px;
            border-radius: var(--radius);
            margin-bottom: 24px;
            font-size: 14px;
            display: flex;
            align-items: flex-start;
            gap: 10px;
            animation: slideIn 0.3s ease;
        }
        
        .password-container {
            position: relative;
        }
        
        .password-toggle {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            color: var(--text-lighter);
            cursor: pointer;
            padding: 8px;
            border-radius: 50%;
            transition: all 0.2s ease;
        }
        
        .password-toggle:hover {
            background: rgba(0, 0, 0, 0.05);
        }
        
        .help-text {
            font-size: 13px;
            color: var(--text-light);
            margin-top: 6px;
            line-height: 1.4;
        }
        
        .login-footer {
            text-align: center;
            margin-top: 32px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
        }
        
        .alert__icon {
            font-size: 16px;
            margin-top: 1px;
        }
        
        .btn-content {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        
        .input-container {
            position: relative;
        }
        
        .input-icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-lighter);
            font-size: 18px;
        }
        
        .input-with-icon {
            padding-left: 46px;
        }
        
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        /* Mobile-specific optimizations */
        @media (max-height: 700px) {
            .login-logo {
                margin-bottom: 30px;
            }
            
            .login-header {
                margin-bottom: 24px;
            }
        }
        
        @media (max-width: 480px) {
            .login-container {
                padding: 16px;
            }
            
            .login-card {
                padding: 32px 24px;
                border-radius: 12px;
            }
            
            .login-title {
                font-size: 24px;
            }
            
            .login-subtitle {
                font-size: 15px;
            }
        }
        
        /* iOS-style input improvements */
        input[type="tel"], input[type="password"] {
            -webkit-appearance: none;
            border-radius: var(--radius);
        }
        
        /* Focus state for password toggle */
        .password-toggle:focus {
            outline: none;
            box-shadow: 0 0 0 2px var(--primary-light);
        }
        
        /* Auth Tabs */
        .auth-tabs {
            display: flex;
            background: var(--gray-100);
            border-radius: 12px;
            padding: 4px;
            margin-bottom: 2rem;
            gap: 4px;
        }
        
        .auth-tab {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 16px;
            background: transparent;
            border: none;
            border-radius: 8px;
            font-weight: 500;
            color: var(--gray-600);
            cursor: pointer;
            transition: all 0.2s ease;
            font-size: 0.9rem;
        }
        
        .auth-tab.active {
            background: white;
            color: var(--primary);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .auth-tab:hover:not(.active) {
            color: var(--gray-800);
            background: rgba(255, 255, 255, 0.5);
        }
        
        .auth-tab i {
            font-size: 0.85rem;
        }
        
        /* Auth Forms */
        .auth-form {
            transition: all 0.3s ease;
        }
        
        .auth-form.hidden {
            display: none;
        }
        
        /* Success Alert */
        .alert.success {
            background: #f0fdf4;
            border: 1px solid #86efac;
            color: #166534;
        }
        
        .alert.success .alert__icon {
            color: #22c55e;
        }
        
        /* OTP specific styles */
        #countdown {
            font-weight: 600;
            color: var(--primary);
        }
        
        /* Mobile responsive adjustments */
        @media (max-width: 480px) {
            .auth-tab span {
                display: none;
            }
            
            .auth-tab {
                padding: 12px 8px;
            }
        }
        
        /* Join Us Today Link Styles */
        .join-us-link {
            margin-bottom: 1.5rem;
            text-align: center;
        }
        
        .join-us-link a {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
            text-decoration: none;
            border-radius: 25px;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }
        
        .join-us-link a:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
            color: white;
        }
        
        .join-us-link i {
            font-size: 0.8rem;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        
        /* Registration Link Styles */
        .registration-link {
            margin-top: 2rem;
            padding-top: 1.5rem;
            border-top: 1px solid #e2e8f0;
        }
        
        .divider {
            text-align: center;
            margin-bottom: 1rem;
            position: relative;
        }
        
        .divider span {
            background: white;
            padding: 0 1rem;
            color: #64748b;
            font-size: 0.9rem;
            font-weight: 500;
        }
        
        .divider::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 0;
            right: 0;
            height: 1px;
            background: #e2e8f0;
            z-index: -1;
        }
        
        .register-btn {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
            padding: 1rem 1.5rem;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            border-radius: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(102, 126, 234, 0.3);
            margin-bottom: 0.75rem;
        }
        
        .register-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(102, 126, 234, 0.4);
            color: white;
        }
        
        .register-btn i:first-child {
            font-size: 1.1rem;
        }
        
        .register-btn i:last-child {
            font-size: 0.9rem;
            transition: transform 0.3s ease;
        }
        
        .register-btn:hover i:last-child {
            transform: translateX(4px);
        }
        
        .register-benefits {
            text-align: center;
            font-size: 0.8rem;
            color: #64748b;
            line-height: 1.4;
            margin: 0;
        }
        
        .register-benefits i {
            color: #10b981;
            margin-right: 0.25rem;
        }
        
        @media (max-width: 768px) {
            .register-btn {
                padding: 0.875rem 1.25rem;
                font-size: 0.9rem;
            }
            
            .register-benefits {
                font-size: 0.75rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-logo">
            <img src="logo.png" alt="TonyComm">
        </div>
        
        <div class="login-card">
            <!-- Join Us Today Link -->
            <div class="join-us-link">
                <a href="join.php">
                    <i class="fas fa-star"></i> Join Us Today - Experience Superior Internet
                </a>
            </div>
            
            <?php if (isset($_GET['verify_otp'])): ?>
                <!-- OTP Verification Form -->
                <div class="login-header">
                    <h1 class="login-title">Verify Phone Number</h1>
                    <p class="login-subtitle">Enter the 6-digit code sent to <?php echo htmlspecialchars($_SESSION['signup_phone'] ?? ''); ?></p>
                </div>
                
                <?php if ($error): ?>
                    <div class="alert">
                        <i class="fas fa-exclamation-circle alert__icon"></i>
                        <div><?php echo htmlspecialchars($error); ?></div>
                    </div>
                <?php endif; ?>
                
                <form method="POST" id="otpForm">
                    <input type="hidden" name="action" value="verify_otp">
                    <div class="form-group">
                        <label class="form-label">Verification Code</label>
                        <div class="input-container">
                            <i class="fas fa-key input-icon"></i>
                            <input type="text" 
                                   class="form-control input-with-icon" 
                                   name="otp" 
                                   placeholder="Enter 6-digit code"
                                   required
                                   pattern="[0-9]{6}"
                                   maxlength="6"
                                   inputmode="numeric"
                                   autocomplete="one-time-code">
                        </div>
                        <div class="help-text">
                            Code expires in <span id="countdown">10:00</span>
                        </div>
                    </div>
                    
                    <button type="submit" class="btn">
                        <div class="btn-content">
                            <i class="fas fa-check"></i>
                            <span>Verify & Continue</span>
                        </div>
                    </button>
                </form>
                
                <div class="login-footer">
                    <p class="help-text">
                        Didn't receive the code? <a href="login.php" style="color: var(--primary);">Go back</a>
                    </p>
                </div>
                
            <?php else: ?>
                <!-- Login/Signup Tabs -->
                <div class="auth-tabs">
                    <button class="auth-tab active" onclick="switchTab('login')" id="loginTab">
                        <i class="fas fa-sign-in-alt"></i>
                        <span>Login</span>
                    </button>
                    <button class="auth-tab" onclick="switchTab('signup')" id="signupTab">
                        <i class="fas fa-user-plus"></i>
                        <span>First Time</span>
                    </button>
                </div>
                
                <?php if ($error): ?>
                    <div class="alert">
                        <i class="fas fa-exclamation-circle alert__icon"></i>
                        <div><?php echo htmlspecialchars($error); ?></div>
                    </div>
                <?php endif; ?>
                
                <?php if ($success): ?>
                    <div class="alert success">
                        <i class="fas fa-check-circle alert__icon"></i>
                        <div><?php echo htmlspecialchars($success); ?></div>
                    </div>
                <?php endif; ?>
                
                <!-- Login Form -->
                <div class="auth-form" id="loginForm">
                    <div class="login-header">
                        <h1 class="login-title">Welcome Back</h1>
                        <p class="login-subtitle">Sign in to your TonyComm account</p>
                    </div>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="login">
                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <div class="input-container">
                                <i class="fas fa-phone input-icon"></i>
                                <input type="tel" 
                                       class="form-control input-with-icon" 
                                       name="phone_number" 
                                       placeholder="0712345678"
                                       required
                                       inputmode="numeric"
                                       autocomplete="tel">
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label class="form-label">Password</label>
                            <div class="password-container">
                                <div class="input-container">
                                    <i class="fas fa-lock input-icon"></i>
                                    <input type="password" 
                                           id="loginPassword"
                                           class="form-control input-with-icon" 
                                           name="password" 
                                           placeholder="Enter your password"
                                           required
                                           autocomplete="current-password">
                                </div>
                                <button type="button" class="password-toggle" onclick="togglePassword('loginPassword', 'loginPasswordIcon')" aria-label="Toggle password visibility">
                                    <i class="fas fa-eye" id="loginPasswordIcon"></i>
                                </button>
                            </div>
                        </div>
                        
                        <div class="forgot-password">
                            <a href="forgot_password.php">Forgot your password?</a>
                        </div>
                        
                        <button type="submit" class="btn">
                            <div class="btn-content">
                                <i class="fas fa-sign-in-alt"></i>
                                <span>Sign In</span>
                            </div>
                        </button>
                    </form>
                </div>
                
                <!-- Signup Form -->
                <div class="auth-form hidden" id="signupForm">
                    <div class="login-header">
                        <h1 class="login-title">First Time User</h1>
                        <p class="login-subtitle">Verify your phone number to get started</p>
                    </div>
                    
                    <form method="POST">
                        <input type="hidden" name="action" value="signup">
                        <div class="form-group">
                            <label class="form-label">Phone Number</label>
                            <div class="input-container">
                                <i class="fas fa-phone input-icon"></i>
                                <input type="tel" 
                                       class="form-control input-with-icon" 
                                       name="phone_number" 
                                       placeholder="0712345678"
                                       required
                                       inputmode="numeric"
                                       autocomplete="tel">
                            </div>
                            <div class="help-text">
                                Enter the phone number registered with TonyComm
                            </div>
                        </div>
                        
                        <button type="submit" class="btn">
                            <div class="btn-content">
                                <i class="fas fa-paper-plane"></i>
                                <span>Send Verification Code</span>
                            </div>
                        </button>
                    </form>
                </div>
                
                <div class="login-footer">
                    <div class="help-text">
                        Need help? Contact support at support@tonycommgroupltd.com
                    </div>
                    
                    <!-- New Customer Registration Link -->
                    <div class="registration-link">
                        <div class="divider">
                            <span>New to TonyComm?</span>
                        </div>
                        <a href="register.php" class="register-btn">
                            <i class="fas fa-user-plus"></i>
                            <span>Get Connected - Join Today</span>
                            <i class="fas fa-arrow-right"></i>
                        </a>
                        <p class="register-benefits">
                            <i class="fas fa-gift"></i> Free installation • Earn KSh 500 per referral • 24/7 support
                        </p>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div></body>

    <script>
        // Tab switching functionality
        function switchTab(tab) {
            const loginTab = document.getElementById('loginTab');
            const signupTab = document.getElementById('signupTab');
            const loginForm = document.getElementById('loginForm');
            const signupForm = document.getElementById('signupForm');
            
            if (tab === 'login') {
                loginTab.classList.add('active');
                signupTab.classList.remove('active');
                loginForm.classList.remove('hidden');
                signupForm.classList.add('hidden');
            } else {
                signupTab.classList.add('active');
                loginTab.classList.remove('active');
                signupForm.classList.remove('hidden');
                loginForm.classList.add('hidden');
            }
        }
        
        // Password toggle functionality
        function togglePassword(fieldId, iconId) {
            const passwordField = document.getElementById(fieldId);
            const passwordIcon = document.getElementById(iconId);
            
            if (passwordField.type === 'password') {
                passwordField.type = 'text';
                passwordIcon.className = 'fas fa-eye-slash';
            } else {
                passwordField.type = 'password';
                passwordIcon.className = 'fas fa-eye';
            }
        }
        
        // OTP countdown timer
        function startCountdown() {
            const countdownElement = document.getElementById('countdown');
            if (!countdownElement) return;
            
            let timeLeft = 600; // 10 minutes in seconds
            
            const timer = setInterval(function() {
                const minutes = Math.floor(timeLeft / 60);
                const seconds = timeLeft % 60;
                
                countdownElement.textContent = `${minutes}:${seconds.toString().padStart(2, '0')}`;
                
                if (timeLeft <= 0) {
                    clearInterval(timer);
                    countdownElement.textContent = 'Expired';
                    countdownElement.style.color = '#ef4444';
                }
                
                timeLeft--;
            }, 1000);
        }
        
        // Form submission feedback
        document.addEventListener('DOMContentLoaded', function() {
            // Handle form submissions
            const forms = document.querySelectorAll('form');
            forms.forEach(form => {
                form.addEventListener('submit', function() {
                    const submitBtn = form.querySelector('button[type="submit"]');
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        const originalContent = submitBtn.innerHTML;
                        submitBtn.innerHTML = '<div class="btn-content"><i class="fas fa-spinner fa-spin"></i><span>Processing...</span></div>';
                        
                        // Re-enable after 3 seconds (in case of error)
                        setTimeout(() => {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = originalContent;
                        }, 3000);
                    }
                });
            });
            
            // Start countdown if on OTP page
            if (document.getElementById('countdown')) {
                startCountdown();
            }
            
            // Phone number formatting
            const phoneInputs = document.querySelectorAll('input[type="tel"]');
            phoneInputs.forEach(input => {
                input.addEventListener('input', function() {
                    // Remove all non-digits
                    let value = this.value.replace(/\D/g, '');
                    
                    // Format for Kenyan numbers
                    if (value.startsWith('254')) {
                        value = value.substring(3);
                        this.value = '0' + value;
                    } else if (value.startsWith('0')) {
                        this.value = value;
                    } else {
                        this.value = '0' + value;
                    }
                });
            });
            
            // Add subtle animation to form elements
            const formElements = document.querySelectorAll('.form-group, .btn, .login-header, .auth-tabs');
            formElements.forEach((el, index) => {
                el.style.opacity = '0';
                el.style.transform = 'translateY(10px)';
                
                setTimeout(() => {
                    el.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
                    el.style.opacity = '1';
                    el.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });
    </script>
</body>
</html>
<?php
// Flush output buffer
ob_end_flush();
?>