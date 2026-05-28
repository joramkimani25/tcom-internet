<?php
// add_customer.php - One-time script to add yourself as a customer
require_once 'config/database.php';

// REPLACE THESE VALUES WITH YOUR ACTUAL INFORMATION
$customerData = [
    'name' => 'Your Full Name',           // Replace with your name
    'phone_number' => '0712345678',       // Replace with your phone number
    'address' => 'Your Address Here',     // Replace with your address
    'city' => 'Your City',               // Replace with your city
    'dob' => '1990-01-15'                // Replace with your date of birth (YYYY-MM-DD)
];

echo "<h2>Adding Customer to Database</h2>";

try {
    // Check if phone number already exists
    $checkStmt = $pdo->prepare("SELECT id FROM customers WHERE phone_number = ?");
    $checkStmt->execute([$customerData['phone_number']]);
    
    if ($checkStmt->fetch()) {
        echo "<p style='color: orange;'>⚠️ Customer with phone number {$customerData['phone_number']} already exists!</p>";
    } else {
        // Insert new customer
        $stmt = $pdo->prepare("
            INSERT INTO customers (name, phone_number, address, city, dob, created_at, updated_at) 
            VALUES (?, ?, ?, ?, ?, NOW(), NOW())
        ");
        
        $result = $stmt->execute([
            $customerData['name'],
            $customerData['phone_number'],
            $customerData['address'],
            $customerData['city'],
            $customerData['dob']
        ]);
        
        if ($result) {
            $customerId = $pdo->lastInsertId();
            echo "<p style='color: green;'>✅ Customer added successfully!</p>";
            echo "<p><strong>Customer ID:</strong> $customerId</p>";
            echo "<p><strong>Name:</strong> {$customerData['name']}</p>";
            echo "<p><strong>Phone:</strong> {$customerData['phone_number']}</p>";
            echo "<p><strong>Address:</strong> {$customerData['address']}</p>";
            echo "<p><strong>City:</strong> {$customerData['city']}</p>";
            echo "<p><strong>Date of Birth:</strong> {$customerData['dob']}</p>";
            
            echo "<h3>Next Steps:</h3>";
            echo "<ol>";
            echo "<li>Go to <a href='login.php'>login page</a></li>";
            echo "<li>Click 'First Time' tab</li>";
            echo "<li>Enter your phone number: {$customerData['phone_number']}</li>";
            echo "<li>You'll receive OTP via SMS</li>";
            echo "<li>Enter OTP to verify</li>";
            echo "<li>Set your password in profile page</li>";
            echo "</ol>";
            
            echo "<p style='color: red; margin-top: 20px;'><strong>IMPORTANT:</strong> Delete this file after use for security!</p>";
        } else {
            echo "<p style='color: red;'>❌ Failed to add customer</p>";
        }
    }
    
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error: " . htmlspecialchars($e->getMessage()) . "</p>";
}

echo "<br><a href='login.php'>← Go to Login Page</a>";
?>

<style>
body {
    font-family: Arial, sans-serif;
    max-width: 600px;
    margin: 50px auto;
    padding: 20px;
    line-height: 1.6;
}
h2 {
    color: #333;
    border-bottom: 2px solid #4f46e5;
    padding-bottom: 10px;
}
p {
    margin: 10px 0;
}
ol {
    background: #f8f9fa;
    padding: 15px 30px;
    border-radius: 8px;
}
a {
    color: #4f46e5;
    text-decoration: none;
}
a:hover {
    text-decoration: underline;
}
</style>