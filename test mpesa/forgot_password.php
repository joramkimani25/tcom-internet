<?php
// forgot_password.php - Password Reset Request Page
ob_start();
error_reporting(0);
ini_set('display_errors', 0);

session_start();
require_once 'config/database.php';
require_once 'includes/sms_service.php';
require_once 'includes/enhanced_sms_service.php';

$error = '';
$success = '';
$step = 1; // 1 = phone input, 2 = OTP verification, 3 = new password

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'request_reset';
    
    if ($action === 'request_reset') {
        // Step 1: Request password reset
        $phone_number = trim($_POST['phone_number'] ?? '');
        
        if (empty($phone_number)) {
            $error = "Please enter your phone number";
        } else {
            try {
                // Validate and format phone number
                $smsService = new SMSService();
                $validation = $smsService->validatePhoneNumber($phone_number);
                
                if (!$validation['valid']) {
                    $error = "Please enter a valid Kenyan phone number";
                } else {
                    $normalized_phone = $validation['formatted'];
                    
                    // Check if customer exists with this phone number
                    $phoneFormats = [
                        $phone_number,
                        $normalized_phone,
                        ltrim($normalized_phone, '+'),
                        '0' . substr($normalized_phone, 4)
                    ];
                    
                    $customer = null;
                    foreach (array_filter($phoneFormats) as $format) {
                        $stmt = $pdo->prepare("SELECT c.*, u.id as user_id FROM customers c 
                                             LEFT JOIN users u ON c.user_id = u.id 
                                             WHERE c.phone_number = ?");
                        $stmt->execute([$format]);
                        $customer = $stmt->fetch();
                        if ($customer) break;
                    }
                    
                    if (!$customer) {
                        $error = "No account found with this phone number. Please check and try again.";
                    } else {
                        // Check rate limiting (max 3 attempts per hour)
                        $stmt = $pdo->prepare("SELECT COUNT(*) FROM otp_logs 
                                             WHERE phone_number = ? AND purpose = 'password_reset' 
                                             AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
                        $stmt->execute([$normalized_phone]);
                        $recent_attempts = $stmt->fetchColumn();
                        
                        if ($recent_attempts >= 3) {
                            $error = "Too many reset attempts. Please wait 1 hour before trying again.";
                        } else {
                            // Generate and send OTP
                            $enhancedSMS = new EnhancedSMSService();
                            $smsResult = $enhancedSMS->sendOTP($normalized_phone);
                            
                            if ($smsResult['success']) {
                                // Store OTP in session
                                $_SESSION['reset_phone'] = $normalized_phone;
                                $_SESSION['reset_customer_id'] = $customer['id'];
                                $_SESSION['reset_otp'] = $smsResult['otp'];
                                $_SESSION['reset_expires'] = time() + (10 * 60); // 10 minutes
                                
                                // Log OTP attempt
                                $logStmt = $pdo->prepare("
                                    INSERT INTO otp_logs (phone_number, customer_id, otp_code, purpose, provider, status, message_id, provider_response, expires_at, created_at)
                                    VALUES (?, ?, ?, 'password_reset', ?, 'sent', ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE), NOW())
                                ");
                                $logStmt->execute([
                                    $normalized_phone,
                                    $customer['id'],
                                    $smsResult['otp'],
                                    $smsResult['provider'] ?? 'mobitech',
                                    $smsResult['messageId'] ?? null,
                                    json_encode($smsResult)
                                ]);
                                
                                $step = 2;
                                $success = "Verification code sent to " . substr($normalized_phone, 0, -4) . "****";
                            } else {
                                $error = "Failed to send verification code. Please try again.";
                                error_log("SMS Error for password reset: " . json_encode($smsResult));
                            }
                        }
                    }
                }
            } catch (Exception $e) {
                $error = "An error occurred. Please try again.";
                error_log("Password reset error: " . $e->getMessage());
            }
        }
    } elseif ($action === 'verify_otp') {
        // Step 2: Verify OTP
        $otp = trim($_POST['otp'] ?? '');
        
        if (empty($otp)) {
            $error = "Please enter the verification code";
            $step = 2;
        } elseif (!isset($_SESSION['reset_otp']) || !isset($_SESSION['reset_expires'])) {
            $error = "Session expired. Please start over.";
            session_unset();
        } elseif (time() > $_SESSION['reset_expires']) {
            $error = "Verification code has expired. Please request a new one.";
            session_unset();
        } elseif ($otp !== $_SESSION['reset_otp']) {
            $error = "Invalid verification code. Please try again.";
            $step = 2;
        } else {
            // OTP verified successfully
            $step = 3;
            $success = "Code verified! Please enter your new password.";
        }
    } elseif ($action === 'reset_password') {
        // Step 3: Reset password
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? '';
        
        if (empty($password)) {
            $error = "Please enter a new password";
            $step = 3;
        } elseif (empty($confirm_password)) {
            $error = "Please confirm your password";
            $step = 3;
        } elseif ($password !== $confirm_password) {
            $error = "Passwords do not match";
            $step = 3;
        } elseif (strlen($password) < 6) {
            $error = "Password must be at least 6 characters long";
            $step = 3;
        } elseif (!isset($_SESSION['reset_customer_id']) || !isset($_SESSION['reset_phone'])) {
            $error = "Session expired. Please start over.";
            session_unset();
        } else {
            try {
                // Update password in both users and customers tables
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                
                // Update users table
                if (!empty($customer['user_id'])) {
                    $stmt = $pdo->prepare("UPDATE users SET password = ?, reset_token = NULL, password_change_at = NOW() WHERE id = ?");
                    $stmt->execute([$hashed_password, $customer['user_id']]);
                }
                
                // Update customers table
                $stmt = $pdo->prepare("UPDATE customers SET password = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$hashed_password, $_SESSION['reset_customer_id']]);
                
                // Log successful reset
                $stmt = $pdo->prepare("UPDATE otp_logs SET status = 'verified', verified_at = NOW() 
                                     WHERE phone_number = ? AND purpose = 'password_reset' AND status = 'sent' 
                                     ORDER BY created_at DESC LIMIT 1");
                $stmt->execute([$_SESSION['reset_phone']]);
                
                // Clear session
                session_unset();
                
                $success = "Password reset successfully! You can now login with your new password.";
                
                // Auto redirect to login after 3 seconds
                echo "<script>setTimeout(() => window.location.href = 'login.php', 3000);</script>";
                
            } catch (Exception $e) {
                $error = "Failed to update password. Please try again.";
                error_log("Password reset update error: " . $e->getMessage());
                $step = 3;
            }
        }
    }
}

// Clear any existing reset session if starting fresh (no POST data)
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    // Clear any previous reset session when loading page fresh
    unset($_SESSION['reset_phone']);
    unset($_SESSION['reset_customer_id']);
    unset($_SESSION['reset_otp']);
    unset($_SESSION['reset_expires']);
    $step = 1;
}

// Get current step from session if not set
if (isset($_SESSION['reset_phone']) && $step === 1) {
    $step = 2;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - TonyComm</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #1e40af;
            --primary-dark: #1e3a8a;
            --primary-light: #eff6ff;
            --success: #10b981;
            --success-light: #d1fae5;
            --error: #ef4444;
            --error-light: #fee2e2;
            --warning: #f59e0b;
            --warning-light: #fef3c7;
            --text: #1f2937;
            --text-light: #6b7280;
            --text-lighter: #9ca3af;
            --border: #e5e7eb;
            --border-light: #f3f4f6;
            --white: #ffffff;
            --gray-50: #f9fafb;
            --gray-100: #f3f4f6;
            --radius: 12px;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 20px 25px -5px rgba(0, 0, 0, 0.1);
            --transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
            --transition-fast: all 0.15s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .reset-container {
            background: var(--white);
            padding: 2.5rem;
            border-radius: 20px;
            box-shadow: var(--shadow-lg);
            width: 100%;
            max-width: 440px;
            position: relative;
            overflow: hidden;
        }

        .reset-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--success));
        }

        .reset-header {
            text-align: center;
            margin-bottom: 2rem;
        }

        .reset-icon {
            width: 60px;
            height: 60px;
            background: var(--primary-light);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 24px;
            color: var(--primary);
        }

        .reset-title {
            font-size: 28px;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 0.5rem;
        }

        .reset-subtitle {
            color: var(--text-light);
            font-size: 15px;
            line-height: 1.5;
        }

        .step-indicator {
            display: flex;
            justify-content: center;
            margin-bottom: 2rem;
        }

        .step {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 600;
            margin: 0 8px;
            position: relative;
        }

        .step.active {
            background: var(--primary);
            color: white;
        }

        .step.completed {
            background: var(--success);
            color: white;
        }

        .step.pending {
            background: var(--border-light);
            color: var(--text-lighter);
        }

        .step::after {
            content: '';
            position: absolute;
            top: 50%;
            left: 100%;
            width: 24px;
            height: 2px;
            background: var(--border);
            transform: translateY(-50%);
        }

        .step:last-child::after {
            display: none;
        }

        .step.completed::after {
            background: var(--success);
        }

        .form-group {
            margin-bottom: 1.5rem;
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
            transition: var(--transition);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1);
        }

        .otp-input {
            text-align: center;
            font-size: 24px;
            font-weight: 600;
            letter-spacing: 8px;
            font-family: monospace;
        }

        .btn {
            width: 100%;
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            border: none;
            padding: 16px 24px;
            border-radius: var(--radius);
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn:hover {
            transform: translateY(-1px);
            box-shadow: var(--shadow);
        }

        .btn:disabled {
            background: var(--text-lighter);
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .alert {
            padding: 16px;
            border-radius: var(--radius);
            margin-bottom: 1.5rem;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .alert-error {
            background: var(--error-light);
            color: var(--error);
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .alert-success {
            background: var(--success-light);
            color: var(--success);
            border: 1px solid rgba(16, 185, 129, 0.2);
        }

        .back-link {
            text-align: center;
            margin-top: 2rem;
        }

        .back-link a {
            color: var(--primary);
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .back-link a:hover {
            text-decoration: underline;
        }

        .resend-link {
            text-align: center;
            margin-top: 1rem;
        }

        .resend-link button {
            background: none;
            border: none;
            color: var(--primary);
            cursor: pointer;
            font-size: 14px;
            text-decoration: underline;
        }

        .password-strength {
            margin-top: 8px;
        }

        .strength-bar {
            display: flex;
            gap: 4px;
            margin-bottom: 4px;
        }

        .strength-segment {
            height: 4px;
            flex: 1;
            background: var(--border-light);
            border-radius: 2px;
            transition: var(--transition-fast);
        }

        .strength-text {
            font-size: 12px;
            color: var(--text-light);
        }

        @media (max-width: 480px) {
            .reset-container {
                padding: 2rem 1.5rem;
                margin: 1rem 0;
            }
            
            .reset-title {
                font-size: 24px;
            }
        }

        /* Animation */
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(10px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .reset-container {
            animation: slideIn 0.4s ease;
        }
    </style>
</head>
<body>
    <div class="reset-container">
        <div class="reset-header">
            <div class="reset-icon">
                <?php if ($step === 1): ?>
                    <i class="fas fa-key"></i>
                <?php elseif ($step === 2): ?>
                    <i class="fas fa-mobile-alt"></i>
                <?php else: ?>
                    <i class="fas fa-lock"></i>
                <?php endif; ?>
            </div>
            <h1 class="reset-title">
                <?php if ($step === 1): ?>
                    Forgot Password?
                <?php elseif ($step === 2): ?>
                    Verify Code
                <?php else: ?>
                    New Password
                <?php endif; ?>
            </h1>
            <p class="reset-subtitle">
                <?php if ($step === 1): ?>
                    Enter your phone number to receive a verification code
                <?php elseif ($step === 2): ?>
                    Enter the 6-digit code sent to your phone
                <?php else: ?>
                    Create a new secure password for your account
                <?php endif; ?>
            </p>
        </div>

        <!-- Step Indicator -->
        <div class="step-indicator">
            <div class="step <?= $step >= 1 ? ($step > 1 ? 'completed' : 'active') : 'pending' ?>">1</div>
            <div class="step <?= $step >= 2 ? ($step > 2 ? 'completed' : 'active') : 'pending' ?>">2</div>
            <div class="step <?= $step >= 3 ? 'active' : 'pending' ?>">3</div>
        </div>

        <!-- Alerts -->
        <?php if ($error): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-circle"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <!-- Forms -->
        <?php if ($step === 1): ?>
            <!-- Step 1: Phone Number Input -->
            <form method="POST">
                <input type="hidden" name="action" value="request_reset">
                <div class="form-group">
                    <label class="form-label">Phone Number</label>
                    <input type="tel" 
                           class="form-control" 
                           name="phone_number" 
                           placeholder="0712345678"
                           value="<?= htmlspecialchars($_POST['phone_number'] ?? '') ?>"
                           required>
                </div>
                <button type="submit" class="btn">
                    <i class="fas fa-paper-plane"></i>
                    Send Verification Code
                </button>
            </form>

        <?php elseif ($step === 2): ?>
            <!-- Step 2: OTP Verification -->
            <form method="POST">
                <input type="hidden" name="action" value="verify_otp">
                <div class="form-group">
                    <label class="form-label">Verification Code</label>
                    <input type="text" 
                           class="form-control otp-input" 
                           name="otp" 
                           placeholder="123456"
                           maxlength="6"
                           required>
                </div>
                <button type="submit" class="btn">
                    <i class="fas fa-check"></i>
                    Verify Code
                </button>
            </form>
            
            <div class="resend-link">
                <button onclick="window.location.reload()">Didn't receive code? Resend</button>
            </div>

        <?php elseif ($step === 3): ?>
            <!-- Step 3: New Password -->
            <form method="POST">
                <input type="hidden" name="action" value="reset_password">
                <div class="form-group">
                    <label class="form-label">New Password</label>
                    <input type="password" 
                           class="form-control" 
                           name="password" 
                           placeholder="Enter new password"
                           minlength="6"
                           oninput="checkPasswordStrength(this.value)"
                           required>
                    <div class="password-strength">
                        <div class="strength-bar">
                            <div class="strength-segment" id="strength-1"></div>
                            <div class="strength-segment" id="strength-2"></div>
                            <div class="strength-segment" id="strength-3"></div>
                            <div class="strength-segment" id="strength-4"></div>
                        </div>
                        <div class="strength-text" id="strength-text">Password strength</div>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Confirm Password</label>
                    <input type="password" 
                           class="form-control" 
                           name="confirm_password" 
                           placeholder="Confirm new password"
                           required>
                </div>
                <button type="submit" class="btn">
                    <i class="fas fa-save"></i>
                    Reset Password
                </button>
            </form>
        <?php endif; ?>

        <div class="back-link">
            <?php if ($step > 1): ?>
                <a href="forgot_password.php" style="margin-right: 20px;">
                    <i class="fas fa-refresh"></i>
                    Start Over
                </a>
            <?php endif; ?>
            <a href="login.php">
                <i class="fas fa-arrow-left"></i>
                Back to Login
            </a>
        </div>
    </div>

    <script>
        // Phone number formatting
        document.addEventListener('DOMContentLoaded', function() {
            const phoneInput = document.querySelector('input[type="tel"]');
            if (phoneInput) {
                phoneInput.addEventListener('input', function() {
                    let value = this.value.replace(/\D/g, '');
                    
                    if (value.startsWith('254')) {
                        value = value.substring(3);
                        this.value = '0' + value;
                    } else if (value.startsWith('0')) {
                        this.value = value;
                    } else {
                        this.value = '0' + value;
                    }
                });
            }

            // OTP input formatting
            const otpInput = document.querySelector('.otp-input');
            if (otpInput) {
                otpInput.addEventListener('input', function() {
                    this.value = this.value.replace(/\D/g, '');
                });
            }
        });

        // Password strength checker
        function checkPasswordStrength(password) {
            const segments = document.querySelectorAll('.strength-segment');
            const text = document.getElementById('strength-text');
            
            if (!segments.length) return;

            let strength = 0;
            let strengthText = '';
            
            if (password.length >= 6) strength++;
            if (password.match(/[a-z]/) && password.match(/[A-Z]/)) strength++;
            if (password.match(/\d/)) strength++;
            if (password.match(/[^a-zA-Z\d]/)) strength++;

            // Reset all segments
            segments.forEach(segment => {
                segment.style.background = 'var(--border-light)';
            });

            // Color segments based on strength
            const colors = ['#ef4444', '#f59e0b', '#3b82f6', '#10b981'];
            const texts = ['Weak', 'Fair', 'Good', 'Strong'];

            if (strength > 0) {
                for (let i = 0; i < strength; i++) {
                    segments[i].style.background = colors[strength - 1];
                }
                strengthText = texts[strength - 1];
            } else {
                strengthText = 'Too short';
            }

            if (text) text.textContent = strengthText;
        }

        // Auto-submit OTP when 6 digits entered
        document.addEventListener('DOMContentLoaded', function() {
            const otpInput = document.querySelector('.otp-input');
            if (otpInput) {
                otpInput.addEventListener('input', function() {
                    if (this.value.length === 6) {
                        // Auto-submit after a short delay
                        setTimeout(() => {
                            this.form.submit();
                        }, 500);
                    }
                });
            }
        });

        // Prevent multiple form submissions
        document.addEventListener('DOMContentLoaded', function() {
            const forms = document.querySelectorAll('form');
            forms.forEach(form => {
                form.addEventListener('submit', function() {
                    const submitBtn = form.querySelector('button[type="submit"]');
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        const originalContent = submitBtn.innerHTML;
                        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
                        
                        // Re-enable after 5 seconds (in case of error)
                        setTimeout(() => {
                            submitBtn.disabled = false;
                            submitBtn.innerHTML = originalContent;
                        }, 5000);
                    }
                });
            });
        });
    </script>
</body>
</html>
<?php ob_end_flush(); ?>