<?php
// billing.php - Billing and Payments
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/database.php';
require_once 'includes/auth.php';
requireAuth();

$customer = getCustomerData();

// Get invoices with proper joins
$stmt = $pdo->prepare("
    SELECT i.*, 
           COALESCE(SUM(p.sum), 0) as paid_amount,
           (i.total - COALESCE(SUM(p.sum), 0)) as balance_due,
           s.mikrotik_name as service_name,
           pl.title as plan_name
    FROM invoices i 
    INNER JOIN services s ON i.services_id = s.id
    LEFT JOIN plans pl ON s.plan_id = pl.id
    LEFT JOIN payments p ON i.id = p.invoice_id 
    WHERE s.customer_id = ? AND i.deleted_at IS NULL
    GROUP BY i.id 
    ORDER BY i.invoice_date DESC
");
$stmt->execute([$_SESSION['customer_id']]);
$invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get payments history with invoice details
$stmt = $pdo->prepare("
    SELECT p.*, 
           i.id as invoice_number,
           i.total as invoice_total,
           p.payment_type,
           p.trans_id as transaction_reference
    FROM payments p 
    LEFT JOIN invoices i ON p.invoice_id = i.id 
    WHERE p.customer_id = ? 
    ORDER BY p.date DESC 
    LIMIT 10
");
$stmt->execute([$_SESSION['customer_id']]);
$payments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Calculate totals
$totalDue = 0;
$totalPaid = 0;
$totalOverdue = 0;

foreach ($invoices as $invoice) {
    $balance = $invoice['total'] - $invoice['paid_amount'];
    if ($balance > 0) {
        $totalDue += $balance;
        
        // Check if overdue
        if ($invoice['due_date'] && strtotime($invoice['due_date']) < time()) {
            $totalOverdue += $balance;
        }
    }
    $totalPaid += $invoice['paid_amount'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <meta name="color-scheme" content="light only">
    <meta name="supported-color-schemes" content="light">
    <title>Billing - Customer Portal</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="css/app.css" rel="stylesheet">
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
        .app, .main-content, .card, .stat-card {
            color-scheme: light only !important;
        }
    </style>
</head>
<body>
    <div class="app">
        <?php include 'includes/header.php'; ?>
        <?php include 'includes/sidebar.php'; ?>

        <main class="main-content">
            <div class="page-header">
                <h1 class="headline-small">Billing & Payments</h1>
                <p class="body-medium text-on-surface-variant">Manage your invoices and payments</p>
            </div>

            <!-- Billing Overview -->
            <div class="stats-grid">
                <div class="stat-card card--interactive" onclick="showPendingInvoices()">
                    <div class="stat-card__icon stat-card__icon--warning">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="stat-card__value"><?php echo formatMoney($totalDue); ?></div>
                    <div class="stat-card__label">Total Due</div>
                </div>
                
                <div class="stat-card card--interactive" onclick="showPaymentHistory()">
                    <div class="stat-card__icon stat-card__icon--success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-card__value"><?php echo formatMoney($totalPaid); ?></div>
                    <div class="stat-card__label">Total Paid</div>
                </div>
                
                <div class="stat-card card--interactive" onclick="makePayment()">
                    <div class="stat-card__icon stat-card__icon--primary">
                        <i class="fas fa-credit-card"></i>
                    </div>
                    <div class="stat-card__value">Pay</div>
                    <div class="stat-card__label">Make Payment</div>
                </div>
                
                <?php if ($totalOverdue > 0): ?>
                <div class="stat-card card--interactive">
                    <div class="stat-card__icon stat-card__icon--error">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-card__value"><?php echo formatMoney($totalOverdue); ?></div>
                    <div class="stat-card__label">Overdue</div>
                </div>
                <?php endif; ?>
                
                <div class="stat-card">
                    <div class="stat-card__icon stat-card__icon--accent">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <div class="stat-card__value"><?php echo count($invoices); ?></div>
                    <div class="stat-card__label">Invoices</div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="card">
                <div class="card__header">
                    <h2 class="card__title">
                        <div class="icon-container" style="width: 24px; height: 24px; margin-right: 8px; font-size: 0.875rem;">
                            <i class="fas fa-bolt"></i>
                        </div>
                        Quick Actions
                    </h2>
                </div>
                <div class="card-body">
                    <div class="quick-actions-grid">
                        <button class="action-btn" onclick="makePayment()">
                            <div class="action-icon">
                                <i class="fas fa-mobile-alt"></i>
                            </div>
                            <div class="action-text">
                                <div class="action-title">Pay with M-Pesa</div>
                                <div class="action-description">Instant payment</div>
                            </div>
                        </button>
                        
                        <button class="action-btn" onclick="downloadStatement()">
                            <div class="action-icon">
                                <i class="fas fa-file-invoice-dollar"></i>
                            </div>
                            <div class="action-text">
                                <div class="action-title">Download Statement</div>
                                <div class="action-description">PDF with letterhead</div>
                            </div>
                        </button>
                        
                        <button class="action-btn" onclick="viewPaymentHistory()">
                            <div class="action-icon">
                                <i class="fas fa-history"></i>
                            </div>
                            <div class="action-text">
                                <div class="action-title">Payment History</div>
                                <div class="action-description">View all payments</div>
                            </div>
                        </button>
                        
                        <button class="action-btn" onclick="setupAutoPay()">
                            <div class="action-icon">
                                <i class="fas fa-cog"></i>
                            </div>
                            <div class="action-text">
                                <div class="action-title">Auto Pay</div>
                                <div class="action-description">Setup automatic payments</div>
                            </div>
                        </button>
                    </div>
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
                        <div class="invoices-list">
                            <?php foreach (array_slice($invoices, 0, 5) as $invoice): 
                                $isPaid = $invoice['paid_amount'] >= $invoice['total'];
                                $isOverdue = !$isPaid && $invoice['due_date'] && strtotime($invoice['due_date']) < time();
                                $balance = $invoice['total'] - $invoice['paid_amount'];
                                
                                // Handle JSON status field
                                $status = $invoice['status'];
                                if (is_string($status) && json_decode($status)) {
                                    $statusData = json_decode($status, true);
                                    $displayStatus = is_array($statusData) ? ($statusData['status'] ?? 'pending') : 'pending';
                                } else {
                                    $displayStatus = $status ?? 'pending';
                                }
                            ?>
                                <div class="invoice-item">
                                    <div class="invoice-content" onclick="viewInvoice(<?php echo $invoice['id']; ?>)">
                                        <div class="invoice-icon">
                                            <i class="fas fa-file-invoice<?php echo $isPaid ? '-dollar' : ''; ?>"></i>
                                        </div>
                                        <div class="invoice-details">
                                            <div class="invoice-header">
                                                <div class="invoice-title">
                                                    Invoice #<?php echo $invoice['id']; ?>
                                                    <?php if ($invoice['service_name']): ?>
                                                        <br><small><?php echo htmlspecialchars($invoice['service_name']); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="invoice-amount">
                                                    <?php echo formatMoney($invoice['total']); ?>
                                                    <?php if ($balance > 0): ?>
                                                        <br><small class="balance-due">Due: <?php echo formatMoney($balance); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="invoice-meta">
                                                <div class="invoice-date">
                                                    <?php if ($invoice['due_date']): ?>
                                                        Due: <?php echo date('M j, Y', strtotime($invoice['due_date'])); ?>
                                                    <?php else: ?>
                                                        Created: <?php echo $invoice['invoice_date'] ? date('M j, Y', strtotime($invoice['invoice_date'])) : 'N/A'; ?>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="invoice-status status-<?php echo $isPaid ? 'paid' : ($isOverdue ? 'overdue' : 'pending'); ?>">
                                                    <?php echo $isPaid ? 'Paid' : ($isOverdue ? 'Overdue' : 'Pending'); ?>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <?php if (!$isPaid && $balance > 0): ?>
                                    <div class="invoice-actions">
                                        <button class="btn-pay" onclick="payInvoice(<?php echo $invoice['id']; ?>, <?php echo number_format($balance, 2, '.', ''); ?>)">
                                            <i class="fas fa-mobile-alt"></i>
                                            Pay
                                        </button>
                                    </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-receipt empty-state__icon"></i>
                            <p class="body-large">No invoices found</p>
                            <p class="body-small text-on-surface-variant">Your invoices will appear here once generated</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payment History -->
            <div class="card">
                <div class="card__header">
                    <h2 class="card__title">
                        <div class="icon-container" style="width: 24px; height: 24px; margin-right: 8px; font-size: 0.875rem;">
                            <i class="fas fa-history"></i>
                        </div>
                        Recent Payments
                    </h2>
                </div>
                <div class="card-body">
                    <?php if (count($payments) > 0): ?>
                        <div class="payments-list">
                            <?php foreach ($payments as $payment): ?>
                                <div class="payment-item">
                                    <div class="payment-icon">
                                        <i class="fas fa-check-circle text-success"></i>
                                    </div>
                                    <div class="payment-details">
                                        <div class="payment-header">
                                            <div class="payment-title">
                                                Payment #<?php echo $payment['id']; ?>
                                                <?php if ($payment['invoice_id']): ?>
                                                    <span class="payment-invoice">for Invoice #<?php echo $payment['invoice_id']; ?></span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="payment-amount"><?php echo formatMoney($payment['sum']); ?></div>
                                        </div>
                                        <div class="payment-meta">
                                            <div class="payment-date">
                                                <?php echo date('M j, Y', strtotime($payment['date'])); ?>
                                            </div>
                                            <div class="payment-method">
                                                <?php echo $payment['payment_type'] ?: 'M-Pesa'; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-history empty-state__icon"></i>
                            <p class="body-large">No payment history</p>
                            <p class="body-small text-on-surface-variant">Your payment history will appear here</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>

        <?php include 'includes/footer.php'; ?>
    </div>

    <style>
    .quick-actions-grid {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: var(--space-md);
    }

    .action-btn {
        display: flex;
        align-items: center;
        gap: var(--space-md);
        padding: var(--space-md);
        background: var(--surface);
        border: 1px solid var(--outline-variant);
        border-radius: var(--radius-lg);
        text-align: left;
        transition: var(--transition-fast);
        cursor: pointer;
        width: 100%;
    }

    .action-btn:active {
        background: var(--primary-container);
        transform: scale(0.98);
    }

    .action-icon {
        width: 48px;
        height: 48px;
        background: var(--primary-container);
        border-radius: var(--radius-md);
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--primary);
        font-size: 1.2rem;
        flex-shrink: 0;
    }

    .action-text {
        flex: 1;
    }

    .action-title {
        font-weight: 600;
        color: var(--on-surface);
        margin-bottom: var(--space-xs);
    }

    .action-description {
        font-size: var(--body-small);
        color: var(--on-surface-variant);
    }

    .invoices-list,
    .payments-list {
        display: flex;
        flex-direction: column;
        gap: var(--space-md);
    }

    .invoice-item,
    .payment-item {
        display: flex;
        align-items: center;
        gap: var(--space-md);
        padding: var(--space-md);
        border: 1px solid var(--outline-variant);
        border-radius: var(--radius-lg);
        transition: var(--transition-fast);
        cursor: pointer;
    }

    .invoice-item:active,
    .payment-item:active {
        background: var(--surface-variant);
        transform: scale(0.98);
    }

    .invoice-icon,
    .payment-icon {
        width: 40px;
        height: 40px;
        background: var(--surface-variant);
        border-radius: var(--radius-md);
        display: flex;
        align-items: center;
        justify-content: center;
        color: var(--primary);
        font-size: 1.1rem;
        flex-shrink: 0;
    }

    .invoice-details,
    .payment-details {
        flex: 1;
    }

    .invoice-header,
    .payment-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        margin-bottom: var(--space-xs);
    }

    .invoice-title,
    .payment-title {
        font-weight: 600;
        color: var(--on-surface);
    }

    .payment-invoice {
        font-size: var(--body-small);
        color: var(--on-surface-variant);
        font-weight: normal;
    }

    .invoice-amount,
    .payment-amount {
        font-weight: 700;
        color: var(--on-surface);
    }

    .invoice-meta,
    .payment-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .invoice-date,
    .payment-date {
        font-size: var(--body-small);
        color: var(--on-surface-variant);
    }

    .payment-method {
        font-size: var(--body-small);
        color: var(--on-surface-variant);
        text-transform: uppercase;
        font-weight: 600;
    }

    .invoice-status,
    .payment-status {
        padding: 4px 8px;
        border-radius: var(--radius-full);
        font-size: var(--label-small);
        font-weight: 600;
    }

    .status-paid {
        background: var(--success-container);
        color: var(--success);
    }

    .status-pending {
        background: var(--warning-container);
        color: var(--warning);
    }

    .status-overdue {
        background: var(--error-container);
        color: var(--error);
    }

    @media (max-width: 768px) {
        .quick-actions-grid {
            grid-template-columns: 1fr;
        }
        
        .invoice-header,
        .payment-header {
            flex-direction: column;
            gap: var(--space-xs);
        }
        
        .invoice-meta,
        .payment-meta {
            flex-direction: column;
            align-items: flex-start;
            gap: var(--space-xs);
        }
    }
    
    /* Enhanced Invoice Item Styles */
    .invoice-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: var(--space-md);
        border: 1px solid var(--outline-variant);
        border-radius: var(--radius-lg);
        transition: var(--transition-fast);
    }
    
    .invoice-content {
        display: flex;
        align-items: center;
        gap: var(--space-md);
        flex: 1;
        cursor: pointer;
    }
    
    .invoice-content:active {
        transform: scale(0.98);
    }
    
    .invoice-actions {
        margin-left: var(--space-md);
    }
    
    .btn-pay {
        background: var(--primary);
        color: var(--on-primary);
        border: none;
        padding: var(--space-2) var(--space-4);
        border-radius: var(--radius-md);
        font-size: var(--text-sm);
        font-weight: var(--font-medium);
        display: flex;
        align-items: center;
        gap: var(--space-1);
        cursor: pointer;
        transition: var(--transition-fast);
    }
    
    .btn-pay:hover {
        background: var(--primary-dark);
        transform: translateY(-1px);
    }
    
    .btn-pay:active {
        transform: translateY(0);
    }
    
    .btn-pay i {
        font-size: 0.9rem;
    }
    
    .balance-due {
        color: var(--error) !important;
        font-weight: var(--font-medium);
        font-size: 0.8rem;
    }
    
    .invoice-title small {
        color: var(--on-surface-variant);
        font-weight: var(--font-normal);
        font-size: 0.8rem;
    }
    
    .payment-invoice {
        color: var(--on-surface-variant);
        font-size: 0.85rem;
        font-weight: normal;
    }
    
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: var(--space-md);
        margin-bottom: var(--space-xl);
    }
    
    @media (max-width: 768px) {
        .stats-grid {
            grid-template-columns: repeat(2, 1fr);
        }
    }
    </style>

    <script>
    function makePayment() {
        // Redirect to M-Pesa payment page
        window.location.href = 'payment.php';
    }
    
    function payInvoice(invoiceId, amount) {
        // Redirect to M-Pesa payment page with invoice details
        window.location.href = `payment.php?invoice_id=${invoiceId}&amount=${amount}`;
    }

    function downloadStatement() {
        // Redirect to statement generation page
        window.location.href = 'customer_statement.php';
    }

    function viewPaymentHistory() {
        // Scroll to payment history section
        document.querySelector('.payments-list').scrollIntoView({ 
            behavior: 'smooth' 
        });
    }

    function viewAllInvoices() {
        // In a real app, this would show all invoices
        alert('Showing all invoices');
    }

    function viewInvoice(invoiceId) {
        window.location.href = `invoice-details.php?id=${invoiceId}`;
    }

    function showPendingInvoices() {
        const pendingInvoices = document.querySelectorAll('.invoice-item:not(.status-paid)');
        if (pendingInvoices.length > 0) {
            pendingInvoices[0].scrollIntoView({ behavior: 'smooth' });
        }
    }

    function showPaymentHistory() {
        document.querySelector('.payments-list').scrollIntoView({ 
            behavior: 'smooth' 
        });
    }
    // auto pay to be implimented later 
    function setupAutoPay() {
        alert('Auto-pay will be available soon');
    }
    </script>
</body>
</html>