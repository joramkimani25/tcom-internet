<?php
// login_fixed.php - Clean version without errors
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

session_start();
require_once 'config/database.php';
require_once 'includes/sms_service.php';
require_once 'includes/enhanced_sms_service.php';

$error = '';
$success = '';
$action = 'login';

// Safely get POST data
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = !empty($_POST['action']) ? $_POST['action'] : 'login';
    $phone_number = !empty($_POST['phone_number']) ? trim($_POST['phone_number']) : '';
    $password = !empty($_POST['password']) ? trim($_POST['password']) : '';
    $otp = !empty($_POST['otp']) ? trim($_POST['otp']) : '';
    
    if ($action === 'login') {
        // Existing user login
        if (empty($phone_number) || empty($password)) {
            $error = "Please enter both phone number and password";
        } else {
            try {
                // Try to find customer with different phone number formats
                $customer = null;
                $smsService = new SMSService();
                $validation = $smsService->validatePhoneNumber($phone_number);
                
                $phoneFormats = [
                    $phone_number,
                    $validation['valid'] ? $validation['formatted'] : '',
                    $validation['valid'] ? ltrim($validation['formatted'], '+') : '',
                    $validation['valid'] ? '0' . substr($validation['formatted'], 4) : ''
                ];
                
                $phoneFormats = array_filter($phoneFormats);
                
                foreach ($phoneFormats as $format) {
                    $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone_number = ?");
                    $stmt->execute([$format]);
                    $customer = $stmt->fetch();
                    if ($customer) {
                        break;
                    }
                }
                
                if ($customer && !empty($customer['password']) && password_verify($password, $customer['password'])) {
                    $_SESSION['customer_id'] = $customer['id'];
                    $_SESSION['customer_name'] = $customer['name'] ?? 'Customer';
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
        // First-time user signup
        if (empty($phone_number)) {
            $error = "Please enter your phone number";
        } else {
            try {
                $enhancedSMS = new EnhancedSMSService();
                $validation = $enhancedSMS->validatePhoneNumber($phone_number);
                
                if (!$validation['valid']) {
                    $error = $validation['error'];
                } else {
                    $normalized_phone = $validation['formatted'];
                    
                    // Check if customer exists
                    $customer = null;
                    $phoneFormats = [
                        $normalized_phone,
                        ltrim($normalized_phone, '+'),
                        '0' . substr($normalized_phone, 4),
                        $phone_number
                    ];
                    
                    foreach ($phoneFormats as $format) {
                        $stmt = $pdo->prepare("SELECT * FROM customers WHERE phone_number = ?");
                        $stmt->execute([$format]);
                        $customer = $stmt->fetch();
                        if ($customer) {
                            break;
                        }
                    }
                    
                    if ($customer) {
                        if (!empty($customer['password'])) {
                            $error = "Account already exists and is verified. Please use Login instead.";
                        } else {
                            // Send OTP
                            $smsResult = $enhancedSMS->sendOTP($normalized_phone);
                            
                            if ($smsResult['success']) {
                                $enhancedSMS->storeOTPInSession($normalized_phone, $smsResult['otp'], $customer['id']);
                                
                                // Log OTP attempt
                                try {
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
                                        date('Y-m-d H:i:s', time() + 600)
                                    ]);
                                } catch (Exception $e) {
                                    // Log error but don't stop the process
                                    error_log("Failed to log OTP: " . $e->getMessage());
                                }
                                
                                header('Location: ?verify_otp=1');
                                exit();
                            } else {
                                $error = "Failed to send verification code: " . $smsResult['message'];
                            }
                        }
                    } else {
                        $error = "Phone number not found in our system. Please contact support.";
                    }
                }
            } catch (Exception $e) {
                $error = "System error: " . $e->getMessage();
            }
        }
    } elseif ($action === 'verify_otp') {
        // OTP verification
        if (empty($otp)) {
            $error = "Please enter the verification code";
        } else {
            try {
                $enhancedSMS = new EnhancedSMSService();
                $verificationResult = $enhancedSMS->verifyOTP($otp);
                
                if ($verificationResult['success']) {
                    $customerId = $verificationResult['customer_id'];
                    
                    // Update database
                    try {
                        $updateLogStmt = $pdo->prepare("
                            UPDATE otp_logs 
                            SET status = 'verified', verified_at = NOW(), attempts = attempts + 1
                            WHERE customer_id = ? AND status = 'sent' AND expires_at > NOW()
                            ORDER BY created_at DESC LIMIT 1
                        ");
                        $updateLogStmt->execute([$customerId]);
                        
                        $updateCustomerStmt = $pdo->prepare("
                            UPDATE customers 
                            SET phone_verified = 1, verification_date = NOW(), updated_at = NOW()
                            WHERE id = ?
                        ");
                        $updateCustomerStmt->execute([$customerId]);
                    } catch (Exception $e) {
                        error_log("Database update error: " . $e->getMessage());
                    }
                    
                    // Set up session and redirect
                    $_SESSION['setup_customer_id'] = $customerId;
                    $enhancedSMS->clearOTPSession();
                    
                    header('Location: setup.php');
                    exit();
                    
                } else {
                    $error = $verificationResult['message'];
                }
            } catch (Exception $e) {
                $error = "Verification failed: " . $e->getMessage();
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
        
        * { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--background);
            margin: 0;
            padding: 0;
            min-height: 100vh;
            color: var(--text);
            line-height: 1.5;
        }
        
        .login-container {
            min-height: 100vh;
            background: var(--background);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 24px;
        }
        
        .login-logo {
            margin-bottom: 32px;
            text-align: center;
        }
        
        .login-logo img {
            height: 70px;
            width: auto;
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
        }
        
        .login-subtitle {
            font-size: 16px;
            color: var(--text-light);
            margin: 0;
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
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-light);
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
            margin-top: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }
        
        .btn:hover {
            background: linear-gradient(135deg, #4338ca, #3730a3);
            transform: translateY(-1px);
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
        }
        
        .btn:active {
            transform: translateY(0);
        }
        
        .btn:disabled {
            background: #9ca3af;
            cursor: not-allowed;
            transform: none;
        }
        
        .alert {
            background: var(--error-light);
            border: 1px solid rgba(239, 68, 68, 0.2);
            color: var(--error);
            padding: 14px 16px;
            border-radius: var(--radius);
            margin-bottom: 24px;
            font-size: 14px;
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
        
        .auth-tabs {
            display: flex;
            background: #f3f4f6;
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
            color: #6b7280;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        
        .auth-tab.active {
            background: white;
            color: var(--primary);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        
        .auth-form.hidden {
            display: none;
        }
        
        .help-text {
            font-size: 13px;
            color: var(--text-light);
            margin-top: 6px;
        }
        
        .login-footer {
            text-align: center;
            margin-top: 32px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-logo">
            <img src="logo.png" alt="TonyComm">
        </div>
        
        <div class="login-card">
            <?php if (isset($_GET['verify_otp'])): ?>
                <!-- OTP Verification Form -->
                <div class="login-header">
                    <h1 class="login-title">Verify Phone Number</h1>
                    <p class="login-subtitle">Enter the 6-digit code sent to <?php echo htmlspecialchars($_SESSION['signup_phone'] ?? ''); ?></p>
                </div>
                
                <?php if ($error): ?>
                    <div class="alert"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                
                <form method="POST">
                    <input type="hidden" name="action" value="verify_otp">
                    <div class="form-group">
                        <label class="form-label">Verification Code</label>
                        <input type="text" class="form-control" name="otp" placeholder="Enter 6-digit code" required pattern="[0-9]{6}" maxlength="6">
                        <div class="help-text">Code expires in 10 minutes</div>
                    </div>
                    <button type="submit" class="btn">Verify & Continue</button>
                </form>
                
                <div class="login-footer">
                    <p class="help-text">
                        Didn't receive the code? <a href="login_fixed.php" style="color: var(--primary);">Go back</a>
                    </p>
                </div>
                
            <?php else: ?>
                <!-- Login/Signup Forms -->
                <div class="auth-tabs">
                    <button class="auth-tab active" onclick="switchTab('login')" id="loginTab">
                        <i class="fas fa-sign-in-alt"></i> <span>Login</span>
                    </button>
                    <button class="auth-tab" onclick="switchTab('signup')" id="signupTab">
                        <i class="fas fa-user-plus"></i> <span>First Time</span>
                    </button>
                </div>
                
                <?php if ($error): ?>
                    <div class="alert"><?php echo htmlspecialchars($error); ?></div>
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
                            <input type="tel" class="form-control" name="phone_number" placeholder="0712345678" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Password</label>
                            <input type="password" class="form-control" name="password" placeholder="Enter your password" required>
                        </div>
                        <div class="forgot-password">
                            <a href="forgot_password.php">Forgot your password?</a>
                        </div>
                        <button type="submit" class="btn">Sign In</button>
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
                            <input type="tel" class="form-control" name="phone_number" placeholder="0712345678" required>
                            <div class="help-text">Enter the phone number registered with TonyComm</div>
                        </div>
                        <button type="submit" class="btn">Send Verification Code</button>
                    </form>
                </div>
                
                <div class="login-footer">
                    <p class="help-text">Need help? Contact support</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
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
    </script>
</body>
</html>
<?php ob_end_flush(); ?>