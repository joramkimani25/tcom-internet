<?php
// logout.php - Enhanced logout with session cleanup
session_start();

try {
    // Include required files
    require_once 'config/database.php';
    
    // Check if SessionManager exists and user_sessions table exists
    if (file_exists('includes/SessionManager.php')) {
        require_once 'includes/SessionManager.php';
        
        // Check if user_sessions table exists
        try {
            $stmt = $pdo->prepare("SHOW TABLES LIKE 'user_sessions'");
            $stmt->execute();
            $tableExists = $stmt->rowCount() > 0;
            
            if ($tableExists) {
                $sessionManager = new SessionManager($pdo);
                
                // If user is logged in, clean up their current session
                if (isset($_SESSION['customer_id'])) {
                    $customer_id = $_SESSION['customer_id'];
                    $current_session_id = session_id();
                    
                    // Remove the current session from database
                    try {
                        $sessionManager->revokeSession($customer_id, $current_session_id);
                    } catch (Exception $e) {
                        // Log error but continue with logout
                        error_log("Session cleanup error during logout: " . $e->getMessage());
                    }
                }
            }
        } catch (Exception $e) {
            // Session cleanup failed, but continue with logout
            error_log("SessionManager error during logout: " . $e->getMessage());
        }
    }
    
    // Store user ID before destroying session for potential logging
    $logged_out_customer = $_SESSION['customer_id'] ?? 'unknown';
    
    // Clear all session variables
    $_SESSION = array();
    
    // Destroy the PHP session
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    
    // Clear session cookie
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time()-3600, '/', '', false, true);
    }
    
    // Clear any other authentication cookies
    setcookie('remember_token', '', time()-3600, '/', '', false, true);
    setcookie('user_token', '', time()-3600, '/', '', false, true);
    
    // Log successful logout
    error_log("Customer $logged_out_customer logged out successfully");
    
} catch (Exception $e) {
    // Even if there are errors, ensure basic logout functionality
    error_log("Logout error: " . $e->getMessage());
    
    // Basic session cleanup
    $_SESSION = array();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    
    // Clear cookies
    if (isset($_COOKIE[session_name()])) {
        setcookie(session_name(), '', time()-3600, '/');
    }
}

// Redirect to login page with logout success message
header('Location: login.php?logout=success');
exit();
?>