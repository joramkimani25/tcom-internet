<?php
// includes/auth.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'SessionManager.php';

function requireAuth() {
    if (!isset($_SESSION['customer_id'])) {
        header('Location: login.php');
        exit();
    }
    
    // Enhanced security checks
    global $pdo;
    if (isset($pdo)) {
        $sessionManager = new SessionManager($pdo);
        
        // Validate session exists in database
        if (!validateSessionSecurity($_SESSION['customer_id'])) {
            // Session invalid, force logout
            session_destroy();
            header('Location: login.php?error=session_invalid');
            exit();
        }
        
        // Update session activity on each page load
        $sessionManager->updateActivity($_SESSION['customer_id']);
    }
}

/**
 * Validate session security (IP consistency, session exists, etc.)
 */
function validateSessionSecurity($customerId) {
    global $pdo;
    
    try {
        $sessionId = session_id();
        $currentIP = getRealIpAddress();
        
        // Check if session exists in database
        $stmt = $pdo->prepare("
            SELECT ip_address, last_activity 
            FROM user_sessions 
            WHERE session_id = ? AND customer_id = ?
        ");
        $stmt->execute([$sessionId, $customerId]);
        $sessionData = $stmt->fetch();
        
        if (!$sessionData) {
            // Session doesn't exist in database
            return false;
        }
        
        // Check if IP has changed (optional - can be disabled for mobile users)
        // Uncomment the lines below to enable strict IP checking
        /*
        if ($sessionData['ip_address'] !== $currentIP) {
            // IP changed - potential session hijacking
            return false;
        }
        */
        
        // Check if session is too old (additional security layer)
        $lastActivity = new DateTime($sessionData['last_activity']);
        $now = new DateTime();
        $timeDiff = $now->diff($lastActivity);
        
        if ($timeDiff->days > 1) {
            // Session older than 1 day - force re-authentication
            return false;
        }
        
        return true;
    } catch (Exception $e) {
        error_log("Session validation error: " . $e->getMessage());
        return false;
    }
}

/**
 * Get real IP address (handles proxies and load balancers)
 */
function getRealIpAddress() {
    if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
    } elseif (!empty($_SERVER['HTTP_X_FORWARDED'])) {
        $ip = $_SERVER['HTTP_X_FORWARDED'];
    } elseif (!empty($_SERVER['HTTP_X_CLUSTER_CLIENT_IP'])) {
        $ip = $_SERVER['HTTP_X_CLUSTER_CLIENT_IP'];
    } elseif (!empty($_SERVER['HTTP_FORWARDED_FOR'])) {
        $ip = $_SERVER['HTTP_FORWARDED_FOR'];
    } elseif (!empty($_SERVER['HTTP_FORWARDED'])) {
        $ip = $_SERVER['HTTP_FORWARDED'];
    } else {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
    }
    
    // Handle multiple IPs (take first one)
    if (strpos($ip, ',') !== false) {
        $ip = trim(explode(',', $ip)[0]);
    }
    
    return $ip;
}

function getCustomerData() {
    global $pdo;
    $stmt = $pdo->prepare("SELECT * FROM customers WHERE id = ?");
    $stmt->execute([$_SESSION['customer_id']]);
    return $stmt->fetch();
}

function isFirstTimeUser($customerId) {
    global $pdo;
    $stmt = $pdo->prepare("SELECT first_login_completed, phone_verified FROM customers WHERE id = ?");
    $stmt->execute([$customerId]);
    $customer = $stmt->fetch();
    
    return $customer && (!$customer['first_login_completed'] || !$customer['phone_verified']);
}

function markFirstLoginCompleted($customerId) {
    global $pdo;
    $stmt = $pdo->prepare("UPDATE customers SET first_login_completed = 1, updated_at = NOW() WHERE id = ?");
    return $stmt->execute([$customerId]);
}

function getCustomerServices() {
    global $pdo;
    $stmt = $pdo->prepare("
        SELECT s.*, p.title as plan_name, p.price as plan_price, r.title as router_name,
               s.is_premium, s.is_paused, s.total_pause_days
        FROM services s 
        LEFT JOIN plans p ON s.plan_id = p.id 
        LEFT JOIN routers r ON s.router_id = r.id 
        WHERE s.customer_id = ? AND s.deleted_at IS NULL
        ORDER BY s.created_at DESC
    ");
    $stmt->execute([$_SESSION['customer_id']]);
    return $stmt->fetchAll();
}

function formatMoney($amount) {
    return 'KSh ' . number_format($amount, 2);
}

/**
 * Create session record after successful login
 */
function createLoginSession($customerId) {
    global $pdo;
    if (isset($pdo)) {
        $sessionManager = new SessionManager($pdo);
        return $sessionManager->createSession($customerId);
    }
    return false;
}

/**
 * Get session manager instance
 */
function getSessionManager() {
    global $pdo;
    if (isset($pdo)) {
        return new SessionManager($pdo);
    }
    return null;
}
?>