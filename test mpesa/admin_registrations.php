<?php
// admin_registrations.php - Admin interface for managing new customer registrations
require_once 'config/database.php';
session_start();

// Simple admin authentication - you should enhance this
$admin_logged_in = isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true;

if (!$admin_logged_in) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_password'])) {
        // Change this password for security!
        if ($_POST['admin_password'] === 'tonycomm2024') {
            $_SESSION['admin_logged_in'] = true;
            $admin_logged_in = true;
        } else {
            $login_error = "Invalid password";
        }
    }
    
    if (!$admin_logged_in) {
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <title>Admin Login - TonyComm</title>
            <style>
                body { font-family: Arial, sans-serif; background: #f0f0f0; display: flex; justify-content: center; align-items: center; height: 100vh; margin: 0; }
                .login-form { background: white; padding: 2rem; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); }
                input[type="password"] { width: 100%; padding: 0.75rem; margin: 0.5rem 0; border: 1px solid #ddd; border-radius: 4px; }
                button { width: 100%; padding: 0.75rem; background: #667eea; color: white; border: none; border-radius: 4px; cursor: pointer; }
                .error { color: red; margin-bottom: 1rem; }
            </style>
        </head>
        <body>
            <form method="POST" class="login-form">
                <h2>Admin Login</h2>
                <?php if (isset($login_error)): ?>
                    <div class="error"><?php echo $login_error; ?></div>
                <?php endif; ?>
                <input type="password" name="admin_password" placeholder="Enter admin password" required>
                <button type="submit">Login</button>
            </form>
        </body>
        </html>
        <?php
        exit();
    }
}

// Handle admin actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $customerId = $_POST['customer_id'] ?? null;
    
    switch ($action) {
        case 'mark_surveyed':
            $stmt = $pdo->prepare("UPDATE customers SET status = 'surveyed' WHERE id = ?");
            $stmt->execute([$customerId]);
            break;
            
        case 'mark_installed':
            $stmt = $pdo->prepare("UPDATE customers SET status = 'active' WHERE id = ?");
            $stmt->execute([$customerId]);
            
            // Update referral status if this customer was referred
            $stmt = $pdo->prepare("UPDATE referrals SET status = 'installed', installation_date = NOW() WHERE referred_id = ? AND status = 'registered'");
            $stmt->execute([$customerId]);
            break;
            
        case 'pay_referral':
            $referralId = $_POST['referral_id'];
            $stmt = $pdo->prepare("UPDATE referrals SET status = 'paid', payment_date = NOW() WHERE id = ?");
            $stmt->execute([$referralId]);
            break;
    }
    
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}

// Get pending registrations
$stmt = $pdo->query("
    SELECT c.*, 
           CASE WHEN c.status = 'registered' THEN 'New Registration'
                WHEN c.status = 'surveyed' THEN 'Survey Complete'
                ELSE c.status
           END as status_label
    FROM customers c 
    WHERE c.status IN ('registered', 'surveyed') 
    ORDER BY c.created_at DESC
");
$pending_customers = $stmt->fetchAll();

// Get pending referral payments
$stmt = $pdo->query("
    SELECT r.*, 
           c1.name as referrer_name, c1.phone_number as referrer_phone,
           c2.name as referred_name, c2.phone_number as referred_phone
    FROM referrals r
    JOIN customers c1 ON r.referrer_id = c1.id
    JOIN customers c2 ON r.referred_id = c2.id
    WHERE r.status = 'installed'
    ORDER BY r.installation_date DESC
");
$pending_referrals = $stmt->fetchAll();

// Get statistics
$stats = [];
$stmt = $pdo->query("SELECT COUNT(*) as count FROM customers WHERE status = 'registered'");
$stats['new_registrations'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) as count FROM customers WHERE status = 'surveyed'");
$stats['pending_installations'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT COUNT(*) as count FROM referrals WHERE status = 'installed'");
$stats['pending_referral_payments'] = $stmt->fetchColumn();

$stmt = $pdo->query("SELECT SUM(referral_amount) as total FROM referrals WHERE status = 'installed'");
$stats['pending_referral_amount'] = $stmt->fetchColumn() ?: 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin - Customer Registrations | TonyComm</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f8fafc; color: #334155; }
        
        .admin-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .admin-title { font-size: 1.5rem; font-weight: 600; }
        
        .logout-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
        }
        
        .admin-container { max-width: 1200px; margin: 0 auto; padding: 2rem; }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1rem;
            margin-bottom: 2rem;
        }
        
        .stat-card {
            background: white;
            padding: 1.5rem;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        
        .stat-number { font-size: 2rem; font-weight: bold; color: #667eea; }
        .stat-label { color: #64748b; margin-top: 0.5rem; }
        
        .section {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-bottom: 2rem;
            overflow: hidden;
        }
        
        .section-header {
            background: #f8fafc;
            padding: 1rem 1.5rem;
            border-bottom: 1px solid #e2e8f0;
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .table-container { overflow-x: auto; }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid #e2e8f0;
        }
        
        th { background: #f8fafc; font-weight: 600; color: #475569; }
        
        .status-badge {
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .status-registered { background: #fef3c7; color: #92400e; }
        .status-surveyed { background: #dbeafe; color: #1e40af; }
        .status-active { background: #d1fae5; color: #065f46; }
        
        .action-btn {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.85rem;
            margin: 0 0.25rem;
        }
        
        .btn-primary { background: #667eea; color: white; }
        .btn-success { background: #10b981; color: white; }
        .btn-warning { background: #f59e0b; color: white; }
        
        .action-btn:hover { opacity: 0.8; }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            color: #64748b;
        }
        
        .contact-info { font-size: 0.9rem; color: #64748b; }
        
        @media (max-width: 768px) {
            .admin-container { padding: 1rem; }
            .stats-grid { grid-template-columns: 1fr; }
            table { font-size: 0.9rem; }
            th, td { padding: 0.75rem 0.5rem; }
        }
    </style>
</head>
<body>
    <div class="admin-header">
        <div class="admin-title">
            <i class="fas fa-users-cog"></i> TonyComm Admin - Customer Management
        </div>
        <a href="?logout=1" class="logout-btn">
            <i class="fas fa-sign-out-alt"></i> Logout
        </a>
    </div>
    
    <div class="admin-container">
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['new_registrations']; ?></div>
                <div class="stat-label">New Registrations</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['pending_installations']; ?></div>
                <div class="stat-label">Pending Installations</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['pending_referral_payments']; ?></div>
                <div class="stat-label">Pending Referral Payments</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">KSh <?php echo number_format($stats['pending_referral_amount']); ?></div>
                <div class="stat-label">Total Referral Amount Due</div>
            </div>
        </div>
        
        <!-- Pending Customer Registrations -->
        <div class="section">
            <div class="section-header">
                <i class="fas fa-user-plus"></i> Pending Customer Registrations
            </div>
            <div class="table-container">
                <?php if (empty($pending_customers)): ?>
                    <div class="empty-state">
                        <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                        <p>No pending registrations at the moment.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Customer</th>
                                <th>Contact</th>
                                <th>Location</th>
                                <th>Preferred Plan</th>
                                <th>Status</th>
                                <th>Registered</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_customers as $customer): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($customer['full_name'] ?: $customer['name']); ?></strong>
                                        <?php if ($customer['referral_code']): ?>
                                            <br><small style="color: #10b981;"><i class="fas fa-ticket-alt"></i> Ref: <?php echo htmlspecialchars($customer['referral_code']); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="contact-info">
                                        <i class="fas fa-phone"></i> <?php echo htmlspecialchars($customer['phone_number']); ?>
                                        <?php if ($customer['email']): ?>
                                            <br><i class="fas fa-envelope"></i> <?php echo htmlspecialchars($customer['email']); ?>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($customer['location'] ?: $customer['address'] ?: 'Not specified'); ?></td>
                                    <td><?php echo htmlspecialchars($customer['preferred_plan'] ?: 'Not specified'); ?></td>
                                    <td>
                                        <span class="status-badge status-<?php echo $customer['status']; ?>">
                                            <?php echo htmlspecialchars($customer['status_label']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo date('M j, Y', strtotime($customer['created_at'])); ?></td>
                                    <td>
                                        <?php if ($customer['status'] === 'registered'): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="action" value="mark_surveyed">
                                                <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                                                <button type="submit" class="action-btn btn-primary">Mark Surveyed</button>
                                            </form>
                                        <?php endif; ?>
                                        
                                        <?php if ($customer['status'] === 'surveyed'): ?>
                                            <form method="POST" style="display: inline;">
                                                <input type="hidden" name="action" value="mark_installed">
                                                <input type="hidden" name="customer_id" value="<?php echo $customer['id']; ?>">
                                                <button type="submit" class="action-btn btn-success">Mark Installed</button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Pending Referral Payments -->
        <div class="section">
            <div class="section-header">
                <i class="fas fa-gift"></i> Pending Referral Payments
            </div>
            <div class="table-container">
                <?php if (empty($pending_referrals)): ?>
                    <div class="empty-state">
                        <i class="fas fa-hand-holding-usd" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                        <p>No pending referral payments at the moment.</p>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Referrer</th>
                                <th>Referred Customer</th>
                                <th>Installation Date</th>
                                <th>Amount</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pending_referrals as $referral): ?>
                                <tr>
                                    <td>
                                        <strong><?php echo htmlspecialchars($referral['referrer_name']); ?></strong>
                                        <br><small class="contact-info"><?php echo htmlspecialchars($referral['referrer_phone']); ?></small>
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($referral['referred_name']); ?></strong>
                                        <br><small class="contact-info"><?php echo htmlspecialchars($referral['referred_phone']); ?></small>
                                    </td>
                                    <td><?php echo date('M j, Y', strtotime($referral['installation_date'])); ?></td>
                                    <td><strong>KSh <?php echo number_format($referral['referral_amount']); ?></strong></td>
                                    <td>
                                        <form method="POST" style="display: inline;">
                                            <input type="hidden" name="action" value="pay_referral">
                                            <input type="hidden" name="referral_id" value="<?php echo $referral['id']; ?>">
                                            <button type="submit" class="action-btn btn-success" 
                                                    onclick="return confirm('Confirm that KSh <?php echo number_format($referral['referral_amount']); ?> has been paid to <?php echo htmlspecialchars($referral['referrer_name']); ?>?')">
                                                Mark as Paid
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>

<?php
// Handle logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: ' . $_SERVER['PHP_SELF']);
    exit();
}
?>