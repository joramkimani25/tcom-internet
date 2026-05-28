<?php
// api/speedtest.php - Real Internet Speed Test API
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST');
header('Access-Control-Allow-Headers: Content-Type');

// Prevent caching for accurate results
header('Cache-Control: no-cache, no-store, must-revalidate');
header('Pragma: no-cache');
header('Expires: 0');

require_once '../config/database.php';
require_once '../includes/auth.php';

// Check if user is authenticated
if (!isset($_SESSION['customer_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';

switch ($action) {
    case 'ping':
        handlePing();
        break;
    case 'download':
        handleDownload();
        break;
    case 'upload':
        handleUpload();
        break;
    case 'save':
        saveSpeedTestResult();
        break;
    case 'history':
        getSpeedTestHistory();
        break;
    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
}

function handlePing() {
    $start = microtime(true);
    
    // Return timestamp for ping calculation
    echo json_encode([
        'timestamp' => $start * 1000, // Convert to milliseconds
        'server_time' => time()
    ]);
}

function handleDownload() {
    $size = isset($_GET['size']) ? (int)$_GET['size'] : 2; // Size in MB
    $size = max(1, min($size, 50)); // Limit between 1MB and 50MB
    
    // Optimize for speed testing
    $chunkSize = 64 * 1024; // 64KB chunks for better streaming
    $totalBytes = $size * 1024 * 1024;
    $chunks = $totalBytes / $chunkSize;
    
    // Set headers for optimal speed testing
    header('Content-Length: ' . $totalBytes);
    header('Content-Type: application/octet-stream');
    header('Accept-Ranges: bytes');
    header('Connection: keep-alive');
    
    // Disable compression for accurate measurement
    if (function_exists('apache_setenv')) {
        apache_setenv('no-gzip', '1');
    }
    ini_set('zlib.output_compression', 'Off');
    
    // Pre-generate a chunk pattern for speed (avoid random generation overhead)
    $pattern = str_repeat('0123456789ABCDEF', $chunkSize / 16);
    if (strlen($pattern) !== $chunkSize) {
        $pattern = str_pad($pattern, $chunkSize, '0');
    }
    
    // Send data in optimized chunks
    for ($i = 0; $i < $chunks; $i++) {
        echo $pattern;
        
        // Flush every few chunks to maintain steady stream
        if ($i % 4 === 0) {
            if (ob_get_level()) ob_flush();
            flush();
        }
        
        // Check if client disconnected
        if (connection_aborted()) {
            break;
        }
    }
    
    // Final flush
    if (ob_get_level()) ob_flush();
    flush();
}

function handleUpload() {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }
    
    // Record precise start time
    $start = microtime(true);
    $totalBytes = 0;
    $chunkCount = 0;
    
    // Optimize PHP settings for upload testing
    ini_set('memory_limit', '256M');
    
    // Read from php://input in larger chunks for better performance
    $input = fopen('php://input', 'r');
    if ($input) {
        while (!feof($input)) {
            $chunk = fread($input, 65536); // 64KB chunks
            $chunkLength = strlen($chunk);
            
            if ($chunkLength > 0) {
                $totalBytes += $chunkLength;
                $chunkCount++;
            }
        }
        fclose($input);
    }
    
    $duration = microtime(true) - $start;
    
    // Ensure minimum duration to avoid divide by zero
    if ($duration < 0.001) {
        $duration = 0.001;
    }
    
    $mbps = ($totalBytes * 8) / ($duration * 1000000); // Convert to Mbps
    
    echo json_encode([
        'success' => true,
        'bytes_received' => $totalBytes,
        'duration' => round($duration, 4),
        'mbps' => round($mbps, 2),
        'chunks_processed' => $chunkCount
    ]);
}

function saveSpeedTestResult() {
    global $pdo;
    
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['error' => 'Method not allowed']);
        return;
    }
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid JSON data']);
        return;
    }
    
    $customerId = $_SESSION['customer_id'];
    $downloadSpeed = floatval($input['download_mbps'] ?? 0);
    $uploadSpeed = floatval($input['upload_mbps'] ?? 0);
    $ping = floatval($input['ping_ms'] ?? 0);
    $jitter = floatval($input['jitter_ms'] ?? 0);
    
    try {
        // Create speed_tests table if it doesn't exist
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS speed_tests (
                id INT AUTO_INCREMENT PRIMARY KEY,
                customer_id INT NOT NULL,
                download_mbps DECIMAL(10,2) NOT NULL,
                upload_mbps DECIMAL(10,2) NOT NULL,
                ping_ms DECIMAL(10,2) NOT NULL,
                jitter_ms DECIMAL(10,2) DEFAULT 0,
                test_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                user_agent TEXT,
                ip_address VARCHAR(45),
                FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
                INDEX idx_customer_date (customer_id, test_date)
            ) ENGINE=InnoDB
        ");
        
        $stmt = $pdo->prepare("
            INSERT INTO speed_tests 
            (customer_id, download_mbps, upload_mbps, ping_ms, jitter_ms, user_agent, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
        
        $stmt->execute([
            $customerId,
            $downloadSpeed,
            $uploadSpeed,
            $ping,
            $jitter,
            $userAgent,
            $ipAddress
        ]);
        
        echo json_encode([
            'success' => true,
            'test_id' => $pdo->lastInsertId(),
            'message' => 'Speed test results saved successfully'
        ]);
        
    } catch (PDOException $e) {
        error_log("Speed test save error: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Failed to save speed test results']);
    }
}

function getSpeedTestHistory() {
    global $pdo;
    
    $customerId = $_SESSION['customer_id'];
    $limit = min(50, max(1, intval($_GET['limit'] ?? 10))); // Default 10, max 50
    
    try {
        $stmt = $pdo->prepare("
            SELECT id, download_mbps, upload_mbps, ping_ms, jitter_ms, test_date
            FROM speed_tests 
            WHERE customer_id = ?
            ORDER BY test_date DESC 
            LIMIT ?
        ");
        
        $stmt->execute([$customerId, $limit]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Get average speeds for comparison
        $avgStmt = $pdo->prepare("
            SELECT 
                AVG(download_mbps) as avg_download,
                AVG(upload_mbps) as avg_upload,
                AVG(ping_ms) as avg_ping,
                COUNT(*) as total_tests
            FROM speed_tests 
            WHERE customer_id = ?
        ");
        $avgStmt->execute([$customerId]);
        $averages = $avgStmt->fetch(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'tests' => $results,
            'averages' => $averages,
            'total_count' => count($results)
        ]);
        
    } catch (PDOException $e) {
        error_log("Speed test history error: " . $e->getMessage());
        http_response_code(500);
        echo json_encode(['error' => 'Failed to retrieve speed test history']);
    }
}
?>