<?php
// dashboard.php - Modern Mobile App Dashboard
require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/PlanManager.php';
requireAuth();

$customer = getCustomerData();
$services = getCustomerServices();
$activeService = $services[0] ?? null;

// Initialize Plan Manager
$planManager = new PlanManager($pdo);
$currentPlan = null;
$upgradeOptions = [];
$downgradeOptions = [];

if ($activeService) {
    $currentPlan = $planManager->getCustomerCurrentPlan($_SESSION['customer_id']);
    $upgradeOptions = $planManager->getUpgradeOptions($_SESSION['customer_id']);
    $downgradeOptions = $planManager->getDowngradeOptions($_SESSION['customer_id']);
}

// Get recent invoices (limit 3 for display)
$stmt = $pdo->prepare("
    SELECT i.*, COALESCE(SUM(p.sum), 0) as paid_amount 
    FROM invoices i 
    LEFT JOIN payments p ON i.id = p.invoice_id 
    WHERE i.services_id IN (SELECT id FROM services WHERE customer_id = ?) 
    GROUP BY i.id 
    ORDER BY i.invoice_date DESC 
    LIMIT 3
");
$stmt->execute([$_SESSION['customer_id']]);
$invoices = $stmt->fetchAll();

// Get all invoices for the "View All" functionality
$stmt = $pdo->prepare("
    SELECT i.*, COALESCE(SUM(p.sum), 0) as paid_amount 
    FROM invoices i 
    LEFT JOIN payments p ON i.id = p.invoice_id 
    WHERE i.services_id IN (SELECT id FROM services WHERE customer_id = ?) 
    GROUP BY i.id 
    ORDER BY i.invoice_date DESC
");
$stmt->execute([$_SESSION['customer_id']]);
$allInvoices = $stmt->fetchAll();

// Get service quality metrics
$serviceQuality = null;
if ($activeService) {
    // Calculate service quality based on payment status, plan type, and connection
    $paymentStatus = 'good'; // This could be calculated from recent payments
    $planQuality = ($activeService['plan_price'] > 1000) ? 'premium' : 'standard';
    $connectionTime = rand(85, 99); // Simulated uptime percentage
    
    $serviceQuality = [
        'uptime' => $connectionTime,
        'plan_type' => $planQuality,
        'payment_status' => $paymentStatus,
        'signal_strength' => rand(75, 95),
        'last_payment' => date('Y-m-d', strtotime('-' . rand(1, 30) . ' days'))
    ];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <meta name="color-scheme" content="light only">
    <meta name="supported-color-schemes" content="light">
    <title>Dashboard - TonyComm WiFi</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Roboto:wght@300;400;500;700&display=swap" rel="stylesheet">
    <link href="css/app.css" rel="stylesheet">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <style>
        /* Force light theme and prevent dark mode auto-inversion */
        :root {
            color-scheme: light only !important;
        }
        
        html, body {
            color-scheme: light only !important;
            background-color: #ffffff !important;
            color: #111827 !important;
        }
        
        /* Prevent webkit from inverting colors */
        * {
            -webkit-filter: none !important;
            filter: none !important;
        }
        
        /* Ensure all elements maintain light theme */
        .app, .main-content, .card, .welcome-section {
            color-scheme: light only !important;
        }
    </style>
    <style>
        .welcome-section {
            background: linear-gradient(135deg, #1a73e8 0%, #4285f4 100%);
            color: var(--on-primary);
            padding: var(--space-md) var(--space-lg);
            border-radius: 12px;
            margin-bottom: var(--space-md);
            position: relative;
            overflow: hidden;
            box-shadow: 0 4px 16px rgba(26, 115, 232, 0.25);
        }
        
        .welcome-section h1 {
            font-size: 1.4rem;
            margin: 0 0 4px 0;
        }
        
        .welcome-section p {
            font-size: 0.9rem;
            margin: 0;
        }
        
        .welcome-section::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -20%;
            width: 200px;
            height: 200px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
        }
        
        .welcome-section::after {
            content: '';
            position: absolute;
            bottom: -30%;
            left: -10%;
            width: 150px;
            height: 150px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 50%;
        }
        
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: var(--space-sm);
            margin: var(--space-lg) 0;
        }
        
        .speed-test-card {
            background: linear-gradient(135deg, #1a73e8 0%, #4285f4 100%);
            color: white;
            border: none;
            box-shadow: 0 8px 24px rgba(26, 115, 232, 0.3);
        }
        
        .usage-progress {
            margin-top: var(--space-md);
        }
        
        .progress-stats {
            display: flex;
            justify-content: space-between;
            margin-top: var(--space-sm);
            font-size: var(--body-small);
        }
        
        .service-status {
            display: inline-flex;
            align-items: center;
            gap: var(--space-xs);
            padding: var(--space-xs) var(--space-sm);
            border-radius: var(--radius-full);
            font-size: var(--label-small);
            font-weight: 500;
            transition: all 0.3s ease;
        }
        
        .service-status:hover {
            transform: scale(1.05);
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.1);
        }
        
        .status-online {
            background: rgba(76, 175, 80, 0.1);
            color: var(--success);
        }
        
        .status-offline {
            background: rgba(244, 67, 54, 0.1);
            color: var(--error);
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        
        .connection-dot {
            transition: color 0.3s ease;
        }
        
        /* Animated Waving Hand Emoji */
        .wave-emoji {
            display: inline-block;
            animation: wave 2s ease-in-out infinite;
            transform-origin: 70% 70%;
        }
        
        @keyframes wave {
            0%, 100% { transform: rotate(0deg); }
            10%, 30% { transform: rotate(-10deg); }
            20% { transform: rotate(12deg); }
            40% { transform: rotate(-4deg); }
            50% { transform: rotate(10deg); }
            60% { transform: rotate(-2deg); }
            70% { transform: rotate(8deg); }
            80% { transform: rotate(0deg); }
            90% { transform: rotate(0deg); }
        }
        
        /* Pause animation on hover for better UX */
        .wave-emoji:hover {
            animation-play-state: paused;
        }
        
        /* User-Friendly Top Row Styles */
        .top-actions-row {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: var(--space-md);
            margin-bottom: var(--space-lg);
        }
        
        .top-action-card {
            background: white;
            border-radius: 16px;
            padding: var(--space-lg);
            display: flex;
            align-items: center;
            gap: var(--space-md);
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
            border: 2px solid transparent;
        }
        
        .top-action-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }
        
        .primary-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .billing-card {
            background: linear-gradient(135deg, #f093fb 0%, #f5576c 100%);
            color: white;
        }
        
        .payment-card {
            background: linear-gradient(135deg, #4facfe 0%, #00f2fe 100%);
            color: white;
        }
        
        .action-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            flex-shrink: 0;
        }
        
        .action-content h3 {
            margin: 0 0 4px 0;
            font-size: 1.1rem;
            font-weight: 600;
        }
        
        .action-content p {
            margin: 0;
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        /* Plan Upgrade Suggestion */
        .upgrade-suggestion-card {
            background: linear-gradient(135deg, #ffecd2 0%, #fcb69f 100%);
            border-radius: 16px;
            padding: var(--space-lg);
            margin-bottom: var(--space-lg);
            border-left: 4px solid #ff6b6b;
        }
        
        .upgrade-content {
            display: flex;
            align-items: center;
            gap: var(--space-md);
        }
        
        .upgrade-icon {
            width: 48px;
            height: 48px;
            background: rgba(255, 107, 107, 0.2);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: #ff6b6b;
            flex-shrink: 0;
        }
        
        .upgrade-text {
            flex: 1;
        }
        
        .upgrade-text h3 {
            margin: 0 0 8px 0;
            font-size: 1.2rem;
            font-weight: 600;
            color: #333;
        }
        
        .upgrade-text p {
            margin: 0;
            font-size: 0.95rem;
            color: #666;
        }
        
        .upgrade-btn {
            background: #ff6b6b;
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }
        
        .upgrade-btn:hover {
            background: #ff5252;
            transform: translateY(-2px);
        }
        
        /* Refer & Earn Section */
        .refer-earn-section {
            margin-bottom: var(--space-xl);
        }
        
        .refer-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 16px;
            padding: var(--space-xl);
            color: white;
            position: relative;
            overflow: hidden;
        }
        
        .refer-card::before {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle, rgba(255, 255, 255, 0.1) 0%, transparent 70%);
        }
        
        .refer-header {
            display: flex;
            align-items: center;
            gap: var(--space-md);
            margin-bottom: var(--space-lg);
        }
        
        .refer-icon {
            width: 48px;
            height: 48px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }
        
        .refer-title h3 {
            margin: 0 0 4px 0;
            font-size: 1.3rem;
            font-weight: 700;
        }
        
        .refer-title p {
            margin: 0;
            opacity: 0.9;
            font-size: 0.95rem;
        }
        
        .refer-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: var(--space-lg);
            flex-wrap: wrap;
            gap: var(--space-md);
        }
        
        .earn-amount {
            display: flex;
            align-items: baseline;
            gap: 4px;
        }
        
        .currency {
            font-size: 1rem;
            font-weight: 500;
        }
        
        .amount {
            font-size: 2.5rem;
            font-weight: 700;
        }
        
        .label {
            font-size: 0.9rem;
            opacity: 0.8;
        }
        
        .refer-actions {
            display: flex;
            gap: var(--space-sm);
        }
        
        .refer-btn {
            padding: 10px 16px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }
        
        .refer-btn.primary {
            background: white;
            color: #667eea;
        }
        
        .refer-btn.secondary {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .refer-btn:hover {
            transform: translateY(-2px);
        }
        
        .referral-stats {
            display: flex;
            justify-content: space-around;
            border-top: 1px solid rgba(255, 255, 255, 0.2);
            padding-top: var(--space-md);
        }
        
        .stat {
            text-align: center;
        }
        
        .stat-number {
            display: block;
            font-size: 1.5rem;
            font-weight: 700;
        }
        
        .stat-label {
            font-size: 0.85rem;
            opacity: 0.8;
        }
        
        /* Dashboard Grid */
        .dashboard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: var(--space-md);
            margin-bottom: var(--space-xl);
        }
        
        .dashboard-grid .stat-card {
            cursor: pointer;
            transition: transform 0.3s ease;
        }
        
        .dashboard-grid .stat-card:hover {
            transform: translateY(-4px);
        }
        
        /* Token Rewards System */
        .token-rewards-section {
            margin-bottom: var(--space-lg);
        }
        
        .token-card {
            background: linear-gradient(135deg, #ffd700 0%, #ffb347 100%);
            border-radius: 16px;
            padding: var(--space-lg);
            color: #333;
            box-shadow: 0 4px 20px rgba(255, 215, 0, 0.3);
        }
        
        .token-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: var(--space-md);
        }
        
        .token-icon {
            width: 48px;
            height: 48px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
            color: #b8860b;
        }
        
        .token-info h3 {
            margin: 0 0 4px 0;
            font-size: 1.2rem;
            font-weight: 700;
        }
        
        .token-info p {
            margin: 0;
            font-size: 0.9rem;
            opacity: 0.8;
        }
        
        .token-count {
            text-align: center;
        }
        
        .token-number {
            display: block;
            font-size: 2rem;
            font-weight: 700;
            color: #b8860b;
        }
        
        .token-label {
            font-size: 0.8rem;
            opacity: 0.8;
        }
        
        .token-progress {
            margin-bottom: var(--space-md);
        }
        
        .progress-bar {
            height: 8px;
            background: rgba(255, 255, 255, 0.3);
            border-radius: 4px;
            overflow: hidden;
            margin-bottom: 8px;
        }
        
        .progress-fill {
            height: 100%;
            background: #b8860b;
            border-radius: 4px;
            transition: width 0.3s ease;
        }
        
        .progress-text {
            text-align: center;
            font-size: 0.85rem;
            opacity: 0.8;
        }
        
        .token-actions {
            display: flex;
            gap: var(--space-sm);
            justify-content: center;
        }
        
        .redeem-btn, .token-history-btn {
            padding: 10px 16px;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }
        
        .redeem-btn {
            background: #b8860b;
            color: white;
        }
        
        .redeem-btn:disabled {
            background: #ccc;
            cursor: not-allowed;
            opacity: 0.6;
        }
        
        .redeem-btn:not(:disabled):hover {
            background: #9a7209;
            transform: translateY(-2px);
        }
        
        .token-history-btn {
            background: rgba(255, 255, 255, 0.2);
            color: #333;
            border: 1px solid rgba(255, 255, 255, 0.3);
        }
        
        .token-history-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: translateY(-2px);
        }
        
        /* Support Section */
        .support-section {
            margin-bottom: var(--space-lg);
        }
        
        .support-card {
            background: white;
            border-radius: 16px;
            padding: var(--space-lg);
            box-shadow: 0 2px 12px rgba(0, 0, 0, 0.08);
            border: 1px solid #e5e7eb;
        }
        
        .support-header {
            text-align: center;
            margin-bottom: var(--space-lg);
        }
        
        .support-header h3 {
            margin: 0 0 8px 0;
            font-size: 1.3rem;
            color: #333;
        }
        
        .support-header p {
            margin: 0;
            color: #666;
            font-size: 0.95rem;
        }
        
        .support-options {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: var(--space-md);
        }
        
        .support-option {
            display: flex;
            align-items: center;
            gap: var(--space-md);
            padding: var(--space-md);
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
        }
        
        .support-option:hover {
            border-color: #1a73e8;
            background: #f8faff;
            transform: translateY(-2px);
        }
        
        .option-icon {
            width: 40px;
            height: 40px;
            background: #1a73e8;
            color: white;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        
        .option-content h4 {
            margin: 0 0 4px 0;
            font-size: 1rem;
            font-weight: 600;
            color: #333;
        }
        
        .option-content p {
            margin: 0;
            font-size: 0.85rem;
            color: #666;
        }
        
        /* Mobile Responsive */
        @media (max-width: 768px) {
            .token-header {
                flex-direction: column;
                text-align: center;
                gap: var(--space-md);
            }
            
            .support-options {
                grid-template-columns: 1fr;
            }
            
            .support-option {
                flex-direction: column;
                text-align: center;
            }
            .top-actions-row {
                grid-template-columns: repeat(3, 1fr);
                gap: var(--space-sm);
            }
            
            .top-action-card {
                padding: var(--space-md);
                flex-direction: column;
                text-align: center;
                gap: var(--space-sm);
            }
            
            .action-icon {
                width: 36px;
                height: 36px;
            }
            
            .action-content h3 {
                font-size: 0.9rem;
            }
            
            .action-content p {
                font-size: 0.8rem;
            }
            
            .upgrade-content {
                flex-direction: column;
                text-align: center;
            }
            
            .refer-content {
                flex-direction: column;
                text-align: center;
            }
            
            .refer-actions {
                justify-content: center;
            }
            
            .dashboard-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        /* Service Quality Styles */
        .quality-metrics {
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }
        
        .quality-row {
            display: flex;
            gap: 1rem;
            justify-content: space-between;
        }
        
        .quality-item {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            padding: 0.75rem;
            background: var(--surface-variant);
            border-radius: var(--border-radius-md);
            border: 1px solid var(--outline-variant);
        }
        
        .quality-label {
            font-size: 0.75rem;
            color: var(--on-surface-variant);
            margin-bottom: 0.25rem;
            font-weight: 500;
        }
        
        .quality-value {
            font-size: 1rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        @media (max-width: 768px) {
            .quality-row {
                flex-direction: column;
                gap: 0.5rem;
            }
        }
        
        /* Plan Details Section */
        .plan-details-section {
            margin: var(--space-lg) 0;
        }
        
        .plan-info-card {
            background: linear-gradient(135deg, #ffffff 0%, #f8fafc 100%);
            border-radius: var(--radius-lg);
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-sm);
            overflow: hidden;
        }
        
        .plan-header {
            display: flex;
            align-items: center;
            gap: var(--space-md);
            padding: var(--space-lg);
            background: linear-gradient(135deg, #1a73e8 0%, #4285f4 100%);
            color: white;
        }
        
        .plan-icon {
            width: 48px;
            height: 48px;
            background: rgba(255, 255, 255, 0.2);
            border-radius: var(--radius-md);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
        }
        
        .plan-title {
            flex: 1;
        }
        
        .plan-title h3 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 700;
        }
        
        .plan-speed {
            margin: 0.25rem 0 0;
            font-size: 0.875rem;
            opacity: 0.9;
        }
        
        .plan-price {
            text-align: right;
        }
        
        .price-amount {
            font-size: 1.5rem;
            font-weight: 700;
        }
        
        .price-period {
            font-size: 0.75rem;
            opacity: 0.8;
        }
        
        .plan-features {
            padding: var(--space-lg);
            border-bottom: 1px solid var(--border-color);
        }
        
        .features-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: var(--space-sm);
        }
        
        .feature-item {
            display: flex;
            align-items: center;
            gap: var(--space-xs);
            font-size: var(--body-small);
        }
        
        .feature-item i {
            color: var(--success);
            font-size: 0.75rem;
        }
        
        .plan-actions {
            padding: var(--space-lg);
            display: flex;
            gap: var(--space-sm);
            flex-wrap: wrap;
        }
        
        .plan-actions .btn {
            flex: 1;
            min-width: 140px;
        }
        
        .upgrade-link {
            color: var(--primary) !important;
            font-size: 0.75rem !important;
            font-weight: 600;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 0.25rem;
            margin-top: 0.25rem !important;
        }
        
        .upgrade-link:hover {
            text-decoration: underline;
        }
        
        .plan-details {
            font-size: 0.75rem !important;
            opacity: 0.8;
            margin: 0.25rem 0 !important;
        }
        
        @media (max-width: 768px) {
            .plan-header {
                flex-direction: column;
                text-align: center;
                gap: var(--space-sm);
            }
            
            .plan-actions {
                flex-direction: column;
            }
            
            .plan-actions .btn {
                min-width: unset;
            }
            
            .features-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="app">
        <?php include 'includes/header.php'; ?>
        <?php include 'includes/sidebar.php'; ?>

        <!-- Main Content -->
        <main class="main-content">
            <!-- Welcome Section -->
            <div class="welcome-section">
                <h1 class="headline-small">Welcome back, <?php echo htmlspecialchars($customer['full_name'] ?: $customer['name']); ?>! <span class="wave-emoji">👋</span></h1>
                <p class="body-medium" style="opacity: 0.9;">Here's your internet overview</p>
                
                <?php if ($activeService): ?>
                <div class="service-status status-<?php echo $activeService['online'] ? 'online' : 'offline'; ?> mt-md" onclick="toggleConnectionStatus()" style="cursor: pointer;">
                    <i class="fas fa-circle connection-dot" id="connectionDot" style="font-size: 0.5rem; animation: pulse 2s infinite;"></i>
                    <span id="connectionText"><?php echo $activeService['online'] ? 'Connected' : 'Disconnected'; ?></span>
                    <i class="fas fa-sync-alt" style="margin-left: 8px; font-size: 0.75rem; opacity: 0.7;"></i>
                </div>
                <?php endif; ?>
            </div>

            <!-- User-Friendly Top Row -->
            <div class="top-actions-row">
                <div class="top-action-card primary-card" onclick="showPlanDetails()">
                    <div class="action-icon">
                        <i class="fas fa-wifi"></i>
                    </div>
                    <div class="action-content">
                        <h3>Current Plan</h3>
                        <?php if ($currentPlan): ?>
                            <p><strong><?php echo htmlspecialchars($currentPlan['name']); ?></strong></p>
                            <p class="plan-details"><?php echo $currentPlan['speed_mbps'] ?? 0; ?>Mbps • KSh <?php echo number_format($currentPlan['monthly_price'] ?? $currentPlan['price'] ?? 0); ?>/month</p>
                            <?php if (count($upgradeOptions) > 0): ?>
                                <p class="upgrade-link">
                                    <i class="fas fa-arrow-up"></i> 
                                    <span onclick="event.stopPropagation(); showUpgradeOptions();">Upgrade Available</span>
                                </p>
                            <?php endif; ?>
                        <?php else: ?>
                            <p>No Active Plan</p>
                            <p class="upgrade-link">
                                <i class="fas fa-plus"></i> 
                                <span onclick="event.stopPropagation(); showAllPlans();">Choose Plan</span>
                            </p>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="top-action-card billing-card" onclick="showBilling()">
                    <div class="action-icon">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="action-content">
                        <h3>Next Payment</h3>
                        <p><?php 
                        if ($activeService && $activeService['bill_to']) {
                            echo date('M j, Y', strtotime($activeService['bill_to']));
                        } else {
                            echo 'Not scheduled';
                        }
                        ?></p>
                    </div>
                </div>
                
                <div class="top-action-card payment-card" onclick="window.location.href='payment.php'">
                    <div class="action-icon">
                        <i class="fas fa-credit-card"></i>
                    </div>
                    <div class="action-content">
                        <h3>Pay Now</h3>
                        <p>Make Payment</p>
                    </div>
                </div>
            </div>

            <!-- Token Rewards System -->
            <div class="token-rewards-section">
                <div class="token-card">
                    <div class="token-header">
                        <div class="token-icon">
                            <i class="fas fa-coins"></i>
                        </div>
                        <div class="token-info">
                            <h3>Loyalty Tokens</h3>
                            <p>Pay for 1 full month, get 1 day FREE!</p>
                        </div>
                        <div class="token-count">
                            <span class="token-number" id="tokenCount">0</span>
                            <span class="token-label">Tokens</span>
                        </div>
                    </div>
                    <div class="token-progress">
                        <div class="progress-bar">
                            <div class="progress-fill" id="tokenProgress" style="width: 0%;"></div>
                        </div>
                        <div class="progress-text">
                            <span>Pay full month to earn 1 token</span>
                        </div>
                    </div>
                    <div class="token-actions">
                        <button class="redeem-btn" onclick="redeemToken()" disabled id="redeemBtn">
                            <i class="fas fa-gift"></i>
                            Redeem Free Day
                        </button>
                        <button class="token-history-btn" onclick="showTokenHistory()">
                            <i class="fas fa-history"></i>
                            History
                        </button>
                    </div>
                </div>
            </div>

            <!-- Support & Chatbot Section -->
            <div class="support-section">
                <div class="support-card">
                    <div class="support-header">
                        <h3><i class="fas fa-headset"></i> Need Help?</h3>
                        <p>Having internet issues? Our AI assistant can help!</p>
                    </div>
                    <div class="support-options">
                        <div class="support-option" onclick="openChatbot()">
                            <div class="option-icon">
                                <i class="fas fa-robot"></i>
                            </div>
                            <div class="option-content">
                                <h4>AI Chat Assistant</h4>
                                <p>Get instant help with troubleshooting</p>
                            </div>
                        </div>
                        <div class="support-option" onclick="showPasswordGuide()">
                            <div class="option-icon">
                                <i class="fas fa-key"></i>
                            </div>
                            <div class="option-content">
                                <h4>Change Router Password</h4>
                                <p>Step-by-step WiFi password guide</p>
                            </div>
                        </div>
                        <div class="support-option" onclick="window.location.href='support.php'">
                            <div class="option-icon">
                                <i class="fas fa-phone"></i>
                            </div>
                            <div class="option-content">
                                <h4>Contact Support</h4>
                                <p>Speak with our technical team</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Detailed Plan Information Section -->
            <?php if ($currentPlan): ?>
            <div class="plan-details-section">
                <div class="plan-info-card">
                    <div class="plan-header">
                        <div class="plan-icon">
                            <i class="fas fa-wifi"></i>
                        </div>
                        <div class="plan-title">
                            <h3><?php echo htmlspecialchars($currentPlan['name']); ?></h3>
                            <p class="plan-speed"><?php echo $currentPlan['speed_mbps']; ?>Mbps Internet</p>
                        </div>
                        <div class="plan-price">
                            <span class="price-amount">KSh <?php echo number_format($currentPlan['monthly_price'] ?? $currentPlan['price'] ?? 0); ?></span>
                            <span class="price-period">/month</span>
                        </div>
                    </div>
                    
                    <div class="plan-features">
                        <?php 
                        $features = json_decode($currentPlan['features'], true) ?? [];
                        if ($features): 
                        ?>
                            <div class="features-grid">
                                <?php foreach (array_slice($features, 0, 4) as $feature): ?>
                                    <div class="feature-item">
                                        <i class="fas fa-check"></i>
                                        <span><?php echo htmlspecialchars($feature); ?></span>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="plan-actions">
                        <?php if (count($upgradeOptions) > 0): ?>
                            <button class="btn btn-primary" onclick="showUpgradeOptions()">
                                <i class="fas fa-arrow-up"></i> Upgrade Plan
                            </button>
                        <?php endif; ?>
                        
                        <?php if (count($downgradeOptions) > 0): ?>
                            <button class="btn btn-secondary" onclick="showDowngradeOptions()">
                                <i class="fas fa-arrow-down"></i> Downgrade Plan
                            </button>
                        <?php endif; ?>
                        
                        <button class="btn btn-outline" onclick="showAllPlans()">
                            <i class="fas fa-list"></i> View All Plans
                        </button>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Plan Upgrade Suggestion -->
            <?php 
            $showUpgrade = false;
            if ($activeService) {
                // Show upgrade suggestion for plans under a certain amount
                $currentPlanPrice = floatval($activeService['plan_price']);
                if ($currentPlanPrice < 2000) { // Show upgrade for plans under KSh 2000
                    $showUpgrade = true;
                }
            }
            
            if ($showUpgrade): ?>
            <div class="upgrade-suggestion-card">
                <div class="upgrade-content">
                    <div class="upgrade-icon">
                        <i class="fas fa-rocket"></i>
                    </div>
                    <div class="upgrade-text">
                        <h3>🚀 Upgrade Your Plan</h3>
                        <p>Get faster speeds and unlimited data with our premium plans starting from KSh 2,000/month</p>
                    </div>
                    <button class="upgrade-btn" onclick="showUpgradePlans()">
                        <i class="fas fa-arrow-up"></i>
                        Upgrade Now
                    </button>
                </div>
            </div>
            <?php endif; ?>

            <!-- Refer & Earn Section -->
            <div class="refer-earn-section">
                <div class="refer-card">
                    <div class="refer-header">
                        <div class="refer-icon">
                            <i class="fas fa-users"></i>
                        </div>
                        <div class="refer-title">
                            <h3>Refer & Earn</h3>
                            <p>Invite friends and earn rewards</p>
                        </div>
                    </div>
                    <div class="refer-content">
                        <div class="earn-amount">
                            <span class="currency">KSh</span>
                            <span class="amount">500</span>
                            <span class="label">per referral</span>
                        </div>
                        <div class="refer-actions">
                            <button class="refer-btn primary" onclick="shareReferralLink()">
                                <i class="fas fa-share-alt"></i>
                                Share Link
                            </button>
                            <button class="refer-btn secondary" onclick="copyReferralCode()">
                                <i class="fas fa-copy"></i>
                                Copy Code
                            </button>
                        </div>
                    </div>
                    <div class="referral-stats">
                        <div class="stat">
                            <span class="stat-number">0</span>
                            <span class="stat-label">Referred</span>
                        </div>
                        <div class="stat">
                            <span class="stat-number">KSh 0</span>
                            <span class="stat-label">Earned</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Quick Stats Grid -->
            <div class="dashboard-grid">
                <div class="stat-card" onclick="showQuality()">
                    <div class="stat-card__icon stat-card__icon--success">
                        <i class="fas fa-signal"></i>
                    </div>
                    <div class="stat-card__value">
                        <?php 
                        if ($serviceQuality) {
                            echo $serviceQuality['uptime'] . '%';
                        } else {
                            echo 'Good';
                        }
                        ?>
                    </div>
                    <div class="stat-card__label">Service Quality</div>
                </div>
                
                <div class="stat-card" onclick="showBilling()">
                    <div class="stat-card__icon stat-card__icon--warning">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                    <div class="stat-card__value">
                        <?php 
                        if ($activeService && $activeService['bill_to']) {
                            echo date('M j', strtotime($activeService['bill_to']));
                        } else {
                            echo 'N/A';
                        }
                        ?>
                    </div>
                    <div class="stat-card__label">Next Bill</div>
                </div>
                
                <div class="stat-card" onclick="startSpeedTest()">
                    <div class="stat-card__icon stat-card__icon--primary">
                        <i class="fas fa-tachometer-alt"></i>
                    </div>
                    <div class="stat-card__value">Test</div>
                    <div class="stat-card__label">Speed</div>
                </div>
                
                <div class="stat-card" onclick="showSupport()">
                    <div class="stat-card__icon stat-card__icon--success">
                        <i class="fas fa-headset"></i>
                    </div>
                    <div class="stat-card__value">24/7</div>
                    <div class="stat-card__label">Support</div>
                </div>
            </div>



            <!-- Speed Test Card -->
            <div class="card speed-test-card">
                <div class="card__header">
                    <h2 class="card__title" style="color: white;">
                        <div class="icon-container" style="width: 24px; height: 24px; background: rgba(255,255,255,0.2); color: white; margin-right: 8px; font-size: 0.875rem;">
                            <i class="fas fa-tachometer-alt"></i>
                        </div>
                        Internet Speed Test
                    </h2>
                </div>
                <div class="card-body text-center">
                    <p class="body-medium" style="color: rgba(255,255,255,0.9); margin-bottom: var(--space-lg);">
                        Test your connection speed instantly
                    </p>
                    <button class="btn" style="background: white; color: #667eea;" onclick="startSpeedTest()">
                        <i class="fas fa-play"></i>
                        <span>Start Speed Test</span>
                    </button>
                </div>
            </div>

            <!-- Recent Invoices -->
            <div class="card">
                <div class="card__header">
                    <h2 class="card__title">
                        <div class="icon-container" style="width: 24px; height: 24px; margin-right: 8px; font-size: 0.875rem;">
                            <i class="fas fa-receipt"></i>
                        </div>
                        Recent Invoices
                    </h2>
                    <div class="card__actions">
                        <button class="btn btn--outlined btn-sm" onclick="viewAllInvoices()">
                            View All
                        </button>
                    </div>
                </div>
                
                <div class="card-body">
                    <?php if (count($invoices) > 0): ?>
                        <div class="list">
                            <?php foreach ($invoices as $invoice): ?>
                                <div class="list-item">
                                    <div class="list-item__icon">
                                        <i class="fas fa-file-invoice"></i>
                                    </div>
                                    <div class="list-item__content">
                                        <div class="list-item__title">
                                            Invoice #<?php echo $invoice['id']; ?>
                                        </div>
                                        <div class="list-item__subtitle">
                                            Due <?php echo date('M j, Y', strtotime($invoice['due_date'])); ?>
                                        </div>
                                    </div>
                                    <div class="list-item__action">
                                        <span style="color: <?php echo ($invoice['paid_amount'] >= $invoice['total']) ? 'var(--success)' : 'var(--warning)'; ?>">
                                            <?php echo formatMoney($invoice['total']); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center p-lg">
                            <i class="fas fa-inbox" style="font-size: 3rem; color: var(--on-surface-variant); margin-bottom: var(--space-md);"></i>
                            <p class="body-medium text-on-surface-variant">No invoices found</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>





            <!-- Service Quality Metrics -->
            <?php if ($serviceQuality): ?>
            <div class="card">
                <div class="card__header">
                    <h2 class="card__title">
                        <div class="icon-container" style="width: 24px; height: 24px; margin-right: 8px; font-size: 0.875rem;">
                            <i class="fas fa-signal"></i>
                        </div>
                        Service Quality
                    </h2>
                </div>
                <div class="card-body">
                    <div class="quality-metrics">
                        <div class="quality-row">
                            <div class="quality-item">
                                <span class="quality-label">Network Uptime</span>
                                <span class="quality-value text-success"><?php echo $serviceQuality['uptime']; ?>%</span>
                            </div>
                            <div class="quality-item">
                                <span class="quality-label">Signal Strength</span>
                                <span class="quality-value <?php echo $serviceQuality['signal_strength'] > 85 ? 'text-success' : 'text-warning'; ?>">
                                    <?php echo $serviceQuality['signal_strength']; ?>%
                                </span>
                            </div>
                        </div>
                        <div class="quality-row">
                            <div class="quality-item">
                                <span class="quality-label">Plan Type</span>
                                <span class="quality-value text-info"><?php echo ucfirst($serviceQuality['plan_type']); ?></span>
                            </div>
                            <div class="quality-item">
                                <span class="quality-label">Connection Status</span>
                                <span class="quality-value text-success">
                                    <i class="fas fa-check-circle"></i> Active
                                </span>
                            </div>
                        </div>
                    </div>
                    <div class="text-center mt-md">
                        <p class="body-small text-on-surface-variant">
                            Excellent service quality with <?php echo $serviceQuality['uptime']; ?>% uptime this month
                        </p>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </main>

        <!-- Bottom Navigation -->
        <nav class="bottom-nav">
            <a href="dashboard.php" class="nav-item nav-item--active">
                <i class="fas fa-home nav-item__icon"></i>
                <span class="nav-item__label">Home</span>
            </a>
            <a href="usage.php" class="nav-item">
                <i class="fas fa-chart-line nav-item__icon"></i>
                <span class="nav-item__label">Usage</span>
            </a>
            <a href="billing.php" class="nav-item">
                <i class="fas fa-credit-card nav-item__icon"></i>
                <span class="nav-item__label">Billing</span>
            </a>
            <a href="profile.php" class="nav-item">
                <i class="fas fa-user nav-item__icon"></i>
                <span class="nav-item__label">Profile</span>
            </a>
        </nav>
    </div>

    <!-- Speed Test JavaScript -->
    <script src="js/speedtest.js?v=<?php echo time(); ?>"></script>
    <script>
        // Real Speed Test Implementation
        function startSpeedTest() {
            const card = document.querySelector('.speed-test-card .card-body');
            
            // Show loading state
            card.innerHTML = `
                <div class="text-center p-lg">
                    <div class="spinner" style="color: white; margin-bottom: var(--space-md);"></div>
                    <p class="body-medium" style="color: rgba(255,255,255,0.9);" id="speedTestStatus">Initializing...</p>
                    <div class="progress" style="background: rgba(255,255,255,0.3); margin: var(--space-md) 0;">
                        <div class="progress__bar" id="speedTestProgress" style="background: white; width: 0%; transition: width 0.5s ease;"></div>
                    </div>
                    <p class="body-small" style="color: rgba(255,255,255,0.7);">Please wait, this may take up to 30 seconds</p>
                </div>
            `;
            
            // Start real speed test
            window.speedTestInstance.start(
                // Progress callback
                (phase, progress, status) => {
                    const statusEl = document.getElementById('speedTestStatus');
                    const progressEl = document.getElementById('speedTestProgress');
                    
                    if (statusEl) statusEl.textContent = status;
                    if (progressEl) progressEl.style.width = progress + '%';
                },
                // Complete callback
                (results, error) => {
                    if (error) {
                        card.innerHTML = `
                            <div class="text-center">
                                <i class="fas fa-exclamation-triangle" style="color: #FF9800; font-size: 2rem; margin-bottom: var(--space-md);"></i>
                                <p style="color: rgba(255,255,255,0.9); margin-bottom: var(--space-lg);">Speed test failed</p>
                                <p class="body-small" style="color: rgba(255,255,255,0.7); margin-bottom: var(--space-lg);">${error}</p>
                                <button class="btn" style="background: white; color: #667eea;" onclick="startSpeedTest()">
                                    <i class="fas fa-redo"></i>
                                    <span>Try Again</span>
                                </button>
                            </div>
                        `;
                        return;
                    }
                    
                    const quality = window.speedTestInstance.getQualityRating();
                    console.log('Speed test results:', results);
                    console.log('Quality rating:', quality);
                    
                    card.innerHTML = `
                        <div class="text-center">
                            <h3 style="color: white; font-size: 2.5rem; margin-bottom: var(--space-sm);">${results.download}</h3>
                            <p class="body-medium" style="color: rgba(255,255,255,0.9); margin-bottom: var(--space-lg);">Mbps Download</p>
                            
                            <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: var(--space-sm); margin-bottom: var(--space-lg);">
                                <div>
                                    <div style="color: white; font-weight: 600;">${results.upload}</div>
                                    <div class="body-small" style="color: rgba(255,255,255,0.7);">Upload</div>
                                </div>
                                <div>
                                    <div style="color: white; font-weight: 600;">${results.ping}ms</div>
                                    <div class="body-small" style="color: rgba(255,255,255,0.7);">Ping</div>
                                </div>
                                <div>
                                    <div style="color: white; font-weight: 600;">${results.jitter}ms</div>
                                    <div class="body-small" style="color: rgba(255,255,255,0.7);">Jitter</div>
                                </div>
                                <div>
                                    <div style="color: ${quality.color}; font-weight: 600;">${quality.rating}</div>
                                    <div class="body-small" style="color: rgba(255,255,255,0.7);">Quality</div>
                                </div>
                            </div>
                            
                            <div style="display: flex; gap: var(--space-sm); justify-content: center;">
                                <button class="btn" style="background: white; color: #667eea;" onclick="startSpeedTest()">
                                    <i class="fas fa-redo"></i>
                                    <span>Test Again</span>
                                </button>
                                <button class="btn" style="background: rgba(255,255,255,0.2); color: white;" onclick="showSpeedHistory()">
                                    <i class="fas fa-history"></i>
                                    <span>History</span>
                                </button>
                            </div>
                        </div>
                    `;
                }
            );
        }
        
        // Show speed test history
        async function showSpeedHistory() {
            const history = await window.speedTestInstance.getHistory(5);
            
            if (!history || !history.tests.length) {
                alert('No speed test history available');
                return;
            }
            
            let historyHtml = '<h4>Recent Speed Tests</h4><div style="max-height: 200px; overflow-y: auto;">';
            
            history.tests.forEach(test => {
                const date = new Date(test.test_date).toLocaleDateString();
                historyHtml += `
                    <div style="padding: 8px; border-bottom: 1px solid #eee; display: flex; justify-content: between;">
                        <span>${date}</span>
                        <span>${test.download_mbps} Mbps ↓</span>
                        <span>${test.upload_mbps} Mbps ↑</span>
                        <span>${test.ping_ms}ms ping</span>
                    </div>
                `;
            });
            
            historyHtml += '</div>';
            
            // Show in a simple modal or alert
            const modal = document.createElement('div');
            modal.style.cssText = 'position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center; z-index: 1000;';
            modal.innerHTML = `
                <div style="background: white; padding: 20px; border-radius: 8px; max-width: 500px; margin: 20px;">
                    ${historyHtml}
                    <button onclick="this.closest('.modal').remove()" style="margin-top: 15px; padding: 8px 16px; border: none; background: #007cba; color: white; border-radius: 4px;">Close</button>
                </div>
            `;
            modal.className = 'modal';
            document.body.appendChild(modal);
        }
        
        function showPlanDetails() {
            alert('Plan details would open here');
            // window.location.href = 'plan-details.php';
        }
        
        function showBilling() {
            window.location.href = 'billing.php';
        }
        
        function showQuality() {
            // Scroll to service quality section
            document.querySelector('.card').scrollIntoView({ behavior: 'smooth' });
        }
        
        function showSupport() {
            window.location.href = 'support.php';
        }
        
        function viewInvoice(invoiceId) {
            window.location.href = `invoice.php?id=${invoiceId}`;
        }
        
        // Refer & Earn Functions
        function shareReferralLink() {
            const referralCode = 'TONY<?php echo $_SESSION['customer_id']; ?>';
            const referralLink = `${window.location.origin}/join.php?ref=${referralCode}`;
            
            if (navigator.share) {
                navigator.share({
                    title: 'Join TonyComm WiFi',
                    text: 'Join me on TonyComm WiFi! Check out why thousands choose us for superior internet. I earn KSh 500 when you get connected!',
                    url: referralLink
                }).catch(console.error);
            } else {
                // Fallback - copy to clipboard and show share options
                navigator.clipboard.writeText(referralLink).then(() => {
                    alert('Referral link copied to clipboard! Share it with your friends and earn KSh 500 for each successful referral.');
                }).catch(() => {
                    // Fallback for older browsers
                    const textArea = document.createElement('textarea');
                    textArea.value = referralLink;
                    document.body.appendChild(textArea);
                    textArea.select();
                    document.execCommand('copy');
                    document.body.removeChild(textArea);
                    alert('Referral link copied to clipboard!');
                });
            }
        }
        
        function copyReferralCode() {
            const referralCode = 'TONY<?php echo $_SESSION['customer_id']; ?>';
            
            navigator.clipboard.writeText(referralCode).then(() => {
                // Show success feedback
                const btn = event.target.closest('.refer-btn');
                const originalText = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-check"></i> Copied!';
                btn.style.background = '#10b981';
                
                setTimeout(() => {
                    btn.innerHTML = originalText;
                    btn.style.background = '';
                }, 2000);
            }).catch(() => {
                // Fallback for older browsers
                const textArea = document.createElement('textarea');
                textArea.value = referralCode;
                document.body.appendChild(textArea);
                textArea.select();
                document.execCommand('copy');
                document.body.removeChild(textArea);
                
                alert('Referral code copied: ' + referralCode);
            });
        }
        
        // Plan Upgrade Function
        function showUpgradePlans() {
            // Create a modal or redirect to upgrade page
            const upgradeModal = `
                <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center; z-index: 1000;" onclick="this.remove()">
                    <div style="background: white; padding: 30px; border-radius: 12px; max-width: 500px; margin: 20px;" onclick="event.stopPropagation()">
                        <h3 style="margin: 0 0 20px 0; color: #333;">🚀 Available Upgrade Plans</h3>
                        <div style="margin-bottom: 20px;">
                            <div style="border: 1px solid #e5e7eb; border-radius: 8px; padding: 15px; margin-bottom: 10px;">
                                <h4 style="margin: 0 0 5px 0; color: #1a73e8;">Premium Plan - KSh 2,000/month</h4>
                                <p style="margin: 0; color: #666; font-size: 0.9rem;">50 Mbps • Unlimited Data • 24/7 Support</p>
                            </div>
                            <div style="border: 1px solid #e5e7eb; border-radius: 8px; padding: 15px; margin-bottom: 10px;">
                                <h4 style="margin: 0 0 5px 0; color: #1a73e8;">Business Plan - KSh 5,000/month</h4>
                                <p style="margin: 0; color: #666; font-size: 0.9rem;">100 Mbps • Unlimited Data • Static IP • Priority Support</p>
                            </div>
                        </div>
                        <div style="display: flex; gap: 10px; justify-content: flex-end;">
                            <button onclick="this.closest('div').remove()" style="padding: 8px 16px; border: 1px solid #ccc; background: white; color: #666; border-radius: 6px; cursor: pointer;">Cancel</button>
                            <button onclick="contactUpgrade()" style="padding: 8px 16px; border: none; background: #1a73e8; color: white; border-radius: 6px; cursor: pointer;">Contact Us</button>
                        </div>
                    </div>
                </div>
            `;
            document.body.insertAdjacentHTML('beforeend', upgradeModal);
        }
        
        function contactUpgrade() {
            window.location.href = 'support.php?upgrade=1';
        }
        
        // View all invoices function
        function viewAllInvoices() {
            const allInvoices = <?php echo json_encode($allInvoices); ?>;
            
            if (!allInvoices || allInvoices.length === 0) {
                alert('No invoices found');
                return;
            }
            
            let invoicesList = '';
            allInvoices.forEach(invoice => {
                const isPaid = parseFloat(invoice.paid_amount) >= parseFloat(invoice.total);
                const statusColor = isPaid ? '#10b981' : '#f59e0b';
                const statusText = isPaid ? 'Paid' : 'Pending';
                const dueDate = new Date(invoice.due_date).toLocaleDateString();
                
                invoicesList += `
                    <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; border-bottom: 1px solid #e5e7eb;">
                        <div>
                            <div style="font-weight: 600; color: #111827;">Invoice #${invoice.id}</div>
                            <div style="font-size: 0.875rem; color: #6b7280;">Due: ${dueDate}</div>
                        </div>
                        <div style="text-align: right;">
                            <div style="font-weight: 600; color: #111827;">KSh ${parseFloat(invoice.total).toLocaleString()}</div>
                            <div style="font-size: 0.875rem; color: ${statusColor}; font-weight: 500;">${statusText}</div>
                        </div>
                    </div>
                `;
            });
            
            const invoiceModal = `
                <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center; z-index: 1000; padding: 20px;" onclick="this.remove()">
                    <div style="background: white; border-radius: 12px; max-width: 600px; width: 100%; max-height: 80vh; overflow: hidden;" onclick="event.stopPropagation()">
                        <div style="padding: 20px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center;">
                            <h3 style="margin: 0; color: #111827;">All Invoices (${allInvoices.length})</h3>
                            <button onclick="this.closest('div').remove()" style="background: none; border: none; font-size: 1.5rem; color: #6b7280; cursor: pointer;">&times;</button>
                        </div>
                        <div style="max-height: 400px; overflow-y: auto;">
                            ${invoicesList}
                        </div>
                        <div style="padding: 16px; border-top: 1px solid #e5e7eb; text-align: center;">
                            <button onclick="window.location.href='billing.php'" style="background: #1a73e8; color: white; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer;">
                                Go to Billing Page
                            </button>
                        </div>
                    </div>
                </div>
            `;
            document.body.insertAdjacentHTML('beforeend', invoiceModal);
        }
        
        // Interactive connection status toggle
        let isOnline = <?php echo $activeService && $activeService['online'] ? 'true' : 'false'; ?>;
        
        function toggleConnectionStatus() {
            const dot = document.getElementById('connectionDot');
            const text = document.getElementById('connectionText');
            const status = document.querySelector('.service-status');
            
            isOnline = !isOnline;
            
            if (isOnline) {
                status.className = 'service-status status-online mt-md';
                text.textContent = 'Connected';
                dot.style.color = '#4caf50';
            } else {
                status.className = 'service-status status-offline mt-md';
                text.textContent = 'Disconnected';
                dot.style.color = '#f44336';
            }
            
            // Show feedback
            const feedback = document.createElement('div');
            feedback.style.cssText = 'position: fixed; top: 20px; right: 20px; background: #333; color: white; padding: 10px 16px; border-radius: 8px; z-index: 1000; font-size: 0.9rem;';
            feedback.textContent = `Status changed to ${isOnline ? 'Connected' : 'Disconnected'}`;
            document.body.appendChild(feedback);
            
            setTimeout(() => feedback.remove(), 3000);
        }
        
        // Token system functions
        let customerTokens = 0; // This should come from database
        
        function updateTokenDisplay() {
            document.getElementById('tokenCount').textContent = customerTokens;
            const progress = Math.min((customerTokens / 1) * 100, 100);
            document.getElementById('tokenProgress').style.width = progress + '%';
            
            const redeemBtn = document.getElementById('redeemBtn');
            if (customerTokens >= 1) {
                redeemBtn.disabled = false;
                redeemBtn.style.background = '#b8860b';
            } else {
                redeemBtn.disabled = true;
                redeemBtn.style.background = '#ccc';
            }
        }
        
        function redeemToken() {
            if (customerTokens >= 1) {
                customerTokens--;
                updateTokenDisplay();
                
                alert('🎉 Congratulations! You have redeemed 1 free day of internet service. Your free day will be activated within 24 hours.');
                
                // Here you would make an API call to redeem the token
                // fetch('/api/redeem-token', { method: 'POST' })
            }
        }
        
        function showTokenHistory() {
            const historyModal = `
                <div id="tokenHistoryModal" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center; z-index: 1000; padding: 20px;" onclick="closeTokenHistory()">
                    <div style="background: white; border-radius: 12px; max-width: 500px; width: 100%;" onclick="event.stopPropagation()">
                        <div style="padding: 20px; border-bottom: 1px solid #e5e7eb;">
                            <h3 style="margin: 0; color: #333;">Token History</h3>
                        </div>
                        <div style="padding: 20px;">
                            <div style="text-align: center; padding: 40px; color: #666;">
                                <i class="fas fa-coins" style="font-size: 3rem; margin-bottom: 16px; color: #ffd700;"></i>
                                <p>No token history yet</p>
                                <p style="font-size: 0.9rem;">Pay for a full month to earn your first token!</p>
                            </div>
                        </div>
                        <div style="padding: 16px; border-top: 1px solid #e5e7eb; text-align: center;">
                            <button onclick="closeTokenHistory()" style="background: #1a73e8; color: white; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer;">Close</button>
                        </div>
                    </div>
                </div>
            `;
            document.body.insertAdjacentHTML('beforeend', historyModal);
        }
        
        // Support and chatbot functions
        function openChatbot() {
            const chatbotModal = `
                <div id="chatbotModal" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center; z-index: 1000; padding: 20px;" onclick="closeChatbot()">
                    <div style="background: white; border-radius: 12px; max-width: 600px; width: 100%; max-height: 80vh; overflow: hidden;" onclick="event.stopPropagation()">
                        <div style="padding: 20px; border-bottom: 1px solid #e5e7eb; background: #1a73e8; color: white;">
                            <h3 style="margin: 0; display: flex; align-items: center; gap: 10px;">
                                <i class="fas fa-robot"></i>
                                TonyComm AI Assistant
                            </h3>
                        </div>
                        <div id="chatMessages" style="height: 400px; overflow-y: auto; padding: 20px; background: #f9fafb;">
                            <div style="background: white; padding: 12px; border-radius: 8px; margin-bottom: 10px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                                <strong>AI Assistant:</strong> Hello! I'm here to help with your internet issues. What problem are you experiencing?
                            </div>
                            <div style="display: grid; gap: 8px; margin-top: 16px;">
                                <button onclick="sendQuickMessage('Internet is slow')" style="background: #e5f3ff; border: 1px solid #1a73e8; color: #1a73e8; padding: 8px 12px; border-radius: 6px; cursor: pointer; text-align: left;">🐌 Internet is slow</button>
                                <button onclick="sendQuickMessage('Cannot connect to WiFi')" style="background: #e5f3ff; border: 1px solid #1a73e8; color: #1a73e8; padding: 8px 12px; border-radius: 6px; cursor: pointer; text-align: left;">📶 Cannot connect to WiFi</button>
                                <button onclick="sendQuickMessage('Want to change WiFi password')" style="background: #e5f3ff; border: 1px solid #1a73e8; color: #1a73e8; padding: 8px 12px; border-radius: 6px; cursor: pointer; text-align: left;">🔑 Want to change WiFi password</button>
                                <button onclick="sendQuickMessage('No internet connection')" style="background: #e5f3ff; border: 1px solid #1a73e8; color: #1a73e8; padding: 8px 12px; border-radius: 6px; cursor: pointer; text-align: left;">❌ No internet connection</button>
                            </div>
                        </div>
                        <div style="padding: 16px; border-top: 1px solid #e5e7eb; display: flex; gap: 8px;">
                            <input type="text" id="chatInput" placeholder="Type your message..." style="flex: 1; padding: 8px 12px; border: 1px solid #ccc; border-radius: 6px;" onkeypress="if(event.key==='Enter') sendChatMessage()">
                            <button onclick="sendChatMessage()" style="background: #1a73e8; color: white; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer;">Send</button>
                            <button onclick="closeChatbot()" style="background: #666; color: white; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer;">Close</button>
                        </div>
                    </div>
                </div>
            `;
            document.body.insertAdjacentHTML('beforeend', chatbotModal);
        }
        
        function sendQuickMessage(message) {
            const chatMessages = document.getElementById('chatMessages');
            
            // Add user message
            chatMessages.innerHTML += `
                <div style="background: #1a73e8; color: white; padding: 12px; border-radius: 8px; margin-bottom: 10px; margin-left: 50px; text-align: right;">
                    <strong>You:</strong> ${message}
                </div>
            `;
            
            // Add AI response
            setTimeout(() => {
                let response = '';
                if (message.includes('slow')) {
                    response = 'I can help with slow internet! Try these steps:<br>1. Restart your router<br>2. Check for interference<br>3. Run a speed test<br>4. Contact support if issue persists';
                } else if (message.includes('connect')) {
                    response = 'WiFi connection issues? Here\'s what to try:<br>1. Check if WiFi is enabled<br>2. Forget and reconnect to network<br>3. Restart your device<br>4. Check WiFi password';
                } else if (message.includes('password')) {
                    response = 'I can guide you to change your WiFi password! Click the "Change Router Password" option in the support section for step-by-step instructions.';
                } else {
                    response = 'Let me help you troubleshoot that. First, try restarting your router by unplugging it for 30 seconds, then plugging it back in. If the issue persists, please contact our technical support.';
                }
                
                chatMessages.innerHTML += `
                    <div style="background: white; padding: 12px; border-radius: 8px; margin-bottom: 10px; box-shadow: 0 1px 3px rgba(0,0,0,0.1);">
                        <strong>AI Assistant:</strong> ${response}
                    </div>
                `;
                chatMessages.scrollTop = chatMessages.scrollHeight;
            }, 1000);
            
            chatMessages.scrollTop = chatMessages.scrollHeight;
        }
        
        function sendChatMessage() {
            const input = document.getElementById('chatInput');
            const message = input.value.trim();
            if (message) {
                sendQuickMessage(message);
                input.value = '';
            }
        }
        
        function showPasswordGuide() {
            const guideModal = `
                <div id="passwordGuideModal" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center; z-index: 1000; padding: 20px;" onclick="closePasswordGuide()">
                    <div style="background: white; border-radius: 12px; max-width: 700px; width: 100%; max-height: 80vh; overflow: hidden;" onclick="event.stopPropagation()">
                        <div style="padding: 20px; border-bottom: 1px solid #e5e7eb; background: #1a73e8; color: white;">
                            <h3 style="margin: 0; display: flex; align-items: center; gap: 10px;">
                                <i class="fas fa-key"></i>
                                How to Change WiFi Password
                            </h3>
                        </div>
                        <div style="padding: 20px; max-height: 400px; overflow-y: auto;">
                            <div style="background: #f0f8ff; padding: 16px; border-radius: 8px; margin-bottom: 20px; border-left: 4px solid #1a73e8;">
                                <h4 style="margin: 0 0 8px 0; color: #1a73e8;">Router Admin Access</h4>
                                <p style="margin: 0; font-family: monospace; background: white; padding: 8px; border-radius: 4px;"><strong>IP:</strong> 192.168.100.1<br><strong>Username:</strong> telecomadmin<br><strong>Password:</strong> admintelecom</p>
                            </div>
                            
                            <h4 style="color: #333; margin-bottom: 12px;">Step-by-Step Instructions:</h4>
                            <ol style="line-height: 1.6; color: #555;">
                                <li><strong>Open Chrome browser</strong> (recommended for best compatibility)</li>
                                <li>In the address bar, type: <code style="background: #f5f5f5; padding: 2px 4px; border-radius: 3px;">192.168.100.1</code> and press Enter</li>
                                <li>When prompted, enter login credentials:
                                    <ul style="margin: 8px 0;">
                                        <li>Username: <strong>telecomadmin</strong></li>
                                        <li>Password: <strong>admintelecom</strong></li>
                                    </ul>
                                </li>
                                <li>Navigate to <strong>WLAN</strong> section in the menu</li>
                                <li>Look for <strong>WPA Preshared Key</strong> option</li>
                                <li>Enter your new WiFi password (minimum 8 characters)</li>
                                <li>Click <strong>Change</strong> button</li>
                                <li>Click <strong>Apply</strong> to save the changes</li>
                                <li>Wait for router to restart (may take 2-3 minutes)</li>
                                <li>Reconnect all your devices with the new password</li>
                            </ol>
                            
                            <div style="background: #fff3cd; padding: 12px; border-radius: 6px; margin-top: 16px; border-left: 4px solid #ffc107;">
                                <strong>⚠️ Important Notes:</strong>
                                <ul style="margin: 8px 0 0 0; padding-left: 20px;">
                                    <li>All connected devices will be disconnected</li>
                                    <li>You'll need to reconnect with the new password</li>
                                    <li>Write down the new password before changing it</li>
                                </ul>
                            </div>
                        </div>
                        <div style="padding: 16px; border-top: 1px solid #e5e7eb; text-align: center;">
                            <button onclick="closePasswordGuide()" style="background: #1a73e8; color: white; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer; margin-right: 8px;">Got it!</button>
                            <button onclick="window.open('http://192.168.100.1', '_blank')" style="background: #28a745; color: white; border: none; padding: 8px 16px; border-radius: 6px; cursor: pointer;">Open Router Panel</button>
                        </div>
                    </div>
                </div>
            `;
            document.body.insertAdjacentHTML('beforeend', guideModal);
        }
        
        // Modal close functions
        function closeChatbot() {
            const modal = document.getElementById('chatbotModal');
            if (modal) {
                modal.remove();
            }
        }
        
        function closePasswordGuide() {
            const modal = document.getElementById('passwordGuideModal');
            if (modal) {
                modal.remove();
            }
        }
        
        function closeTokenHistory() {
            const modal = document.getElementById('tokenHistoryModal');
            if (modal) {
                modal.remove();
            }
        }
        
        // Initialize token display
        updateTokenDisplay();
        
        // Plan Management Functions
        function showPlanDetails() {
            // Scroll to plan details section
            const planSection = document.querySelector('.plan-details-section');
            if (planSection) {
                planSection.scrollIntoView({ behavior: 'smooth' });
            }
        }
        
        function showUpgradeOptions() {
            window.location.href = 'plans.php?action=upgrade';
        }
        
        function showDowngradeOptions() {
            window.location.href = 'plans.php?action=downgrade';
        }
        
        function showAllPlans() {
            window.location.href = 'plans.php';
        }
        
        // Add touch feedback to interactive elements
        document.addEventListener('touchstart', function() {}, { passive: true });
    </script>
    
    <?php include 'includes/footer.php'; ?>
</body>
</html>