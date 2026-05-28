<?php
// Database Structure Checker
// Run this to see your current database structure

require_once 'config/database.php';

echo "=== DATABASE STRUCTURE ANALYSIS ===\n\n";

try {
    // Show all tables
    echo "📋 TABLES in tonycommgroupltd_db:\n";
    echo "================================\n";
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);
    
    foreach ($tables as $table) {
        echo "• $table\n";
    }
    
    echo "\n";
    
    // Show customers table structure
    if (in_array('customers', $tables)) {
        echo "👤 CUSTOMERS table structure:\n";
        echo "=============================\n";
        $stmt = $pdo->query("DESCRIBE customers");
        $columns = $stmt->fetchAll();
        
        foreach ($columns as $column) {
            $null = $column['Null'] == 'YES' ? 'NULL' : 'NOT NULL';
            $default = $column['Default'] ? "DEFAULT '{$column['Default']}'" : '';
            echo sprintf("• %-25s %-15s %s %s\n", 
                $column['Field'], 
                $column['Type'], 
                $null, 
                $default
            );
        }
    } else {
        echo "❌ customers table not found!\n";
    }
    
    echo "\n";
    
    // Check if OTP-related tables exist
    echo "🔍 CHECKING OTP-related tables:\n";
    echo "===============================\n";
    
    $otpTables = ['otp_logs', 'sms_settings'];
    foreach ($otpTables as $table) {
        if (in_array($table, $tables)) {
            echo "✅ $table exists\n";
        } else {
            echo "❌ $table missing\n";
        }
    }
    
    echo "\n";
    
    // Sample customer data
    echo "📊 SAMPLE customer data:\n";
    echo "========================\n";
    $stmt = $pdo->query("SELECT id, name, phone_number, 
                         CASE WHEN password IS NULL OR password = '' THEN 'NO PASSWORD' ELSE 'HAS PASSWORD' END as password_status
                         FROM customers LIMIT 5");
    $samples = $stmt->fetchAll();
    
    foreach ($samples as $customer) {
        echo sprintf("ID: %-3s | %-20s | %-15s | %s\n", 
            $customer['id'], 
            substr($customer['name'] ?? 'No Name', 0, 20), 
            $customer['phone_number'], 
            $customer['password_status']
        );
    }
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}

echo "\n=== END ANALYSIS ===\n";
?>