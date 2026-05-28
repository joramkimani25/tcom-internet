<?php
/**
 * SessionManager Class
 * 
 * Handles real session tracking, device detection, and session management
 * for the TonyComm Customer Portal security system
 */

class SessionManager {
    private $pdo;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
    }
    
    /**
     * Create a new session record when user logs in
     */
    public function createSession($customerId) {
        $sessionId = session_id();
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $ipAddress = $this->getRealIpAddress();
        $deviceInfo = $this->parseUserAgent($userAgent);
        $location = $this->getLocationFromIP($ipAddress);
        
        try {
            // First, mark all other sessions as not current
            $stmt = $this->pdo->prepare("UPDATE user_sessions SET is_current = 0 WHERE customer_id = ?");
            $stmt->execute([$customerId]);
            
            // Create new session record
            $stmt = $this->pdo->prepare("
                INSERT INTO user_sessions 
                (session_id, customer_id, ip_address, user_agent, device_type, browser, platform, location, is_current) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)
                ON DUPLICATE KEY UPDATE
                last_activity = CURRENT_TIMESTAMP,
                is_current = 1,
                ip_address = VALUES(ip_address)
            ");
            
            $stmt->execute([
                $sessionId,
                $customerId,
                $ipAddress,
                $userAgent,
                $deviceInfo['device'],
                $deviceInfo['browser'],
                $deviceInfo['platform'],
                $location
            ]);
            
            return true;
        } catch (Exception $e) {
            error_log("SessionManager::createSession Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Update session activity (call on each page load)
     */
    public function updateActivity($customerId = null) {
        $sessionId = session_id();
        
        if (!$sessionId) return false;
        
        try {
            if ($customerId) {
                $stmt = $this->pdo->prepare("
                    UPDATE user_sessions 
                    SET last_activity = CURRENT_TIMESTAMP 
                    WHERE session_id = ? AND customer_id = ?
                ");
                $stmt->execute([$sessionId, $customerId]);
            } else {
                $stmt = $this->pdo->prepare("
                    UPDATE user_sessions 
                    SET last_activity = CURRENT_TIMESTAMP 
                    WHERE session_id = ?
                ");
                $stmt->execute([$sessionId]);
            }
            
            return true;
        } catch (Exception $e) {
            error_log("SessionManager::updateActivity Error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Get all active sessions for a customer
     */
    public function getActiveSessions($customerId) {
        try {
            $currentSessionId = session_id();
            
            $stmt = $this->pdo->prepare("
                SELECT 
                    session_id,
                    ip_address,
                    user_agent,
                    device_type,
                    browser,
                    platform,
                    location,
                    last_activity,
                    login_time,
                    CASE WHEN session_id = ? THEN 1 ELSE 0 END as is_current_session
                FROM user_sessions 
                WHERE customer_id = ? 
                AND last_activity > DATE_SUB(NOW(), INTERVAL 30 DAY)
                ORDER BY last_activity DESC
            ");
            
            $stmt->execute([$currentSessionId, $customerId]);
            $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Format sessions for display
            foreach ($sessions as &$session) {
                $session['formatted_last_activity'] = $this->formatLastActivity($session['last_activity']);
                $session['formatted_login_time'] = date('M j, Y g:i A', strtotime($session['login_time']));
                $session['device_icon'] = $this->getDeviceIcon($session['device_type']);
            }
            
            return $sessions;
        } catch (Exception $e) {
            error_log("SessionManager::getActiveSessions Error: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * Revoke a specific session
     */
    public function revokeSession($sessionId, $customerId) {
        $currentSessionId = session_id();
        
        // Don't allow revoking current session
        if ($sessionId === $currentSessionId) {
            return ['success' => false, 'message' => 'Cannot revoke current session'];
        }
        
        try {
            // Delete session from database
            $stmt = $this->pdo->prepare("DELETE FROM user_sessions WHERE session_id = ? AND customer_id = ?");
            $result = $stmt->execute([$sessionId, $customerId]);
            
            if ($stmt->rowCount() > 0) {
                // Try to delete physical session file
                $this->deleteSessionFile($sessionId);
                
                return ['success' => true, 'message' => 'Session revoked successfully'];
            } else {
                return ['success' => false, 'message' => 'Session not found or already expired'];
            }
        } catch (Exception $e) {
            error_log("SessionManager::revokeSession Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to revoke session'];
        }
    }
    
    /**
     * Revoke all other sessions except current
     */
    public function revokeAllOtherSessions($customerId) {
        $currentSessionId = session_id();
        
        try {
            // Get all other session IDs first
            $stmt = $this->pdo->prepare("
                SELECT session_id FROM user_sessions 
                WHERE customer_id = ? AND session_id != ?
            ");
            $stmt->execute([$customerId, $currentSessionId]);
            $otherSessions = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            // Delete all other sessions from database
            $stmt = $this->pdo->prepare("
                DELETE FROM user_sessions 
                WHERE customer_id = ? AND session_id != ?
            ");
            $stmt->execute([$customerId, $currentSessionId]);
            
            $revokedCount = $stmt->rowCount();
            
            // Delete physical session files
            foreach ($otherSessions as $sessionId) {
                $this->deleteSessionFile($sessionId);
            }
            
            return [
                'success' => true, 
                'message' => "Successfully revoked {$revokedCount} other sessions"
            ];
        } catch (Exception $e) {
            error_log("SessionManager::revokeAllOtherSessions Error: " . $e->getMessage());
            return ['success' => false, 'message' => 'Failed to revoke sessions'];
        }
    }
    
    /**
     * Clean up old sessions (run this periodically)
     */
    public function cleanupOldSessions($daysOld = 30) {
        try {
            // Get session IDs to delete
            $stmt = $this->pdo->prepare("
                SELECT session_id FROM user_sessions 
                WHERE last_activity < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            $stmt->execute([$daysOld]);
            $oldSessions = $stmt->fetchAll(PDO::FETCH_COLUMN);
            
            // Delete from database
            $stmt = $this->pdo->prepare("
                DELETE FROM user_sessions 
                WHERE last_activity < DATE_SUB(NOW(), INTERVAL ? DAY)
            ");
            $stmt->execute([$daysOld]);
            
            $cleanedCount = $stmt->rowCount();
            
            // Delete physical session files
            foreach ($oldSessions as $sessionId) {
                $this->deleteSessionFile($sessionId);
            }
            
            return $cleanedCount;
        } catch (Exception $e) {
            error_log("SessionManager::cleanupOldSessions Error: " . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * Parse user agent string to extract device information
     */
    private function parseUserAgent($userAgent) {
        $device = 'Desktop';
        $browser = 'Unknown Browser';
        $platform = 'Unknown OS';
        
        // Detect device type
        if (preg_match('/Mobile|Android|iPhone|iPod/', $userAgent)) {
            $device = 'Mobile';
        } elseif (preg_match('/iPad|Tablet/', $userAgent)) {
            $device = 'Tablet';
        }
        
        // More specific device detection
        if (strpos($userAgent, 'iPhone') !== false) $device = 'iPhone';
        elseif (strpos($userAgent, 'iPad') !== false) $device = 'iPad';
        elseif (strpos($userAgent, 'Android') !== false && strpos($userAgent, 'Mobile') !== false) $device = 'Android Phone';
        elseif (strpos($userAgent, 'Android') !== false) $device = 'Android Tablet';
        
        // Detect browser
        if (preg_match('/Chrome\/([0-9.]+)/', $userAgent, $matches)) {
            $browser = 'Chrome ' . $matches[1];
        } elseif (preg_match('/Firefox\/([0-9.]+)/', $userAgent, $matches)) {
            $browser = 'Firefox ' . $matches[1];
        } elseif (preg_match('/Safari\/[0-9.]+/', $userAgent) && !strpos($userAgent, 'Chrome')) {
            $browser = 'Safari';
        } elseif (preg_match('/Edge\/([0-9.]+)/', $userAgent, $matches)) {
            $browser = 'Edge ' . $matches[1];
        } elseif (strpos($userAgent, 'Opera') !== false || strpos($userAgent, 'OPR') !== false) {
            $browser = 'Opera';
        }
        
        // Detect platform
        if (strpos($userAgent, 'Windows NT 10') !== false) $platform = 'Windows 10';
        elseif (strpos($userAgent, 'Windows NT 6.3') !== false) $platform = 'Windows 8.1';
        elseif (strpos($userAgent, 'Windows NT 6.1') !== false) $platform = 'Windows 7';
        elseif (strpos($userAgent, 'Windows') !== false) $platform = 'Windows';
        elseif (strpos($userAgent, 'Mac OS X') !== false) $platform = 'macOS';
        elseif (strpos($userAgent, 'Linux') !== false) $platform = 'Linux';
        elseif (strpos($userAgent, 'Android') !== false) $platform = 'Android';
        elseif (strpos($userAgent, 'iOS') !== false || strpos($userAgent, 'iPhone') !== false || strpos($userAgent, 'iPad') !== false) $platform = 'iOS';
        
        return [
            'device' => $device,
            'browser' => $browser,
            'platform' => $platform
        ];
    }
    
    /**
     * Get real IP address (handles proxies)
     */
    private function getRealIpAddress() {
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = $_SERVER['HTTP_CLIENT_IP'];
        } elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        } else {
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'Unknown';
        }
        
        // Handle multiple IPs (take first one)
        if (strpos($ip, ',') !== false) {
            $ip = trim(explode(',', $ip)[0]);
        }
        
        return $ip;
    }
    
    /**
     * Get approximate location from IP address
     */
    private function getLocationFromIP($ipAddress) {
        // For privacy, we'll just return country/region level information
        // You can integrate with services like ipapi.co, ipinfo.io, or geoip2
        
        if ($ipAddress === 'Unknown' || $ipAddress === '127.0.0.1' || $ipAddress === '::1') {
            return 'Local/Unknown';
        }
        
        // Simple Kenya detection for local IPs
        // In production, you'd use a proper GeoIP service
        return 'Kenya'; // Default for now
    }
    
    /**
     * Format last activity time
     */
    private function formatLastActivity($timestamp) {
        $now = new DateTime();
        $activity = new DateTime($timestamp);
        $diff = $now->diff($activity);
        
        if ($diff->days > 0) {
            return $diff->days . ' day' . ($diff->days > 1 ? 's' : '') . ' ago';
        } elseif ($diff->h > 0) {
            return $diff->h . ' hour' . ($diff->h > 1 ? 's' : '') . ' ago';
        } elseif ($diff->i > 0) {
            return $diff->i . ' minute' . ($diff->i > 1 ? 's' : '') . ' ago';
        } else {
            return 'Active now';
        }
    }
    
    /**
     * Get appropriate icon for device type
     */
    private function getDeviceIcon($deviceType) {
        $deviceType = strtolower($deviceType);
        
        if (strpos($deviceType, 'mobile') !== false || strpos($deviceType, 'phone') !== false) {
            return 'fa-mobile-alt';
        } elseif (strpos($deviceType, 'tablet') !== false || strpos($deviceType, 'ipad') !== false) {
            return 'fa-tablet-alt';
        } else {
            return 'fa-laptop';
        }
    }
    
    /**
     * Delete physical session file
     */
    private function deleteSessionFile($sessionId) {
        $sessionPath = session_save_path();
        if (empty($sessionPath)) {
            $sessionPath = sys_get_temp_dir();
        }
        
        $sessionFile = $sessionPath . '/sess_' . $sessionId;
        
        if (file_exists($sessionFile)) {
            try {
                unlink($sessionFile);
                return true;
            } catch (Exception $e) {
                error_log("Failed to delete session file: " . $e->getMessage());
                return false;
            }
        }
        
        return true; // File doesn't exist, consider it "deleted"
    }
}