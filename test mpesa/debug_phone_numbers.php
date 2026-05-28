<?php
// debug_phone_numbers.php - Debug utility to check phone number formats in database
require_once 'config/database.php';

echo "<h2>Phone Number Formats in Database</h2>";

try {
    $stmt = $pdo->prepare("SELECT id, name, phone_number FROM customers ORDER BY id LIMIT 10");
    $stmt->execute();
    $customers = $stmt->fetchAll();
    
    echo "<table border='1' style='border-collapse: collapse; width: 100%;'>";
    echo "<tr><th>ID</th><th>Name</th><th>Phone Number (Stored)</th><th>Normalized Format</th></tr>";
    
    require_once 'includes/sms_service.php';
    $smsService = new SMSService();
    
    foreach ($customers as $customer) {
        $stored = $customer['phone_number'];
        $validation = $smsService->validatePhoneNumber($stored);
        $normalized = $validation['valid'] ? $validation['formatted'] : 'Invalid';
        
        echo "<tr>";
        echo "<td>" . htmlspecialchars($customer['id']) . "</td>";
        echo "<td>" . htmlspecialchars($customer['name']) . "</td>";
        echo "<td><strong>" . htmlspecialchars($stored) . "</strong></td>";
        echo "<td>" . htmlspecialchars($normalized) . "</td>";
        echo "</tr>";
    }
    
    echo "</table>";
    
    echo "<h3>Test Phone Number Formats</h3>";
    echo "<p>Try entering these formats on the login page:</p>";
    echo "<ul>";
    foreach ($customers as $customer) {
        $phone = $customer['phone_number'];
        echo "<li><strong>" . htmlspecialchars($customer['name']) . ":</strong> ";
        echo "Try: " . htmlspecialchars($phone);
        
        // Show alternative formats
        if (preg_match('/^\+254/', $phone)) {
            echo " or " . '0' . substr($phone, 4);
        } elseif (preg_match('/^254/', $phone)) {
            echo " or +$phone or 0" . substr($phone, 3);
        } elseif (preg_match('/^0/', $phone)) {
            echo " or +254" . substr($phone, 1) . " or 254" . substr($phone, 1);
        }
        echo "</li>";
    }
    echo "</ul>";
    
} catch (Exception $e) {
    echo "<p style='color: red;'>Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<br><a href='login.php'>← Back to Login</a>";
?>