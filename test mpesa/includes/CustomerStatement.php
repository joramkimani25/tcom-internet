<?php
/**
 * Customer Statement Generator for TonyComm Group Ltd
 * Generates professional PDF statements with company letterhead and QR verification
 */

class CustomerStatement {
    private $pdo;
    private $customer;
    private $companyInfo;
    private $statementId;
    private $baseUrl;
    
    public function __construct($pdo) {
        $this->pdo = $pdo;
        $this->companyInfo = [
            'name' => 'TONYCOMM GROUP LTD',
            'address' => 'P.O Box 441-20100, NAKURU, KENYA',
            'website' => 'www.tonycommgroupltd.com',
            'email' => 'tonycommgroupltd@gmail.com',
            'phone' => '+254 110 345 166', // Add your phone number
            'logo_path' => 'logo.png'
        ];
    }
    
    /**
     * Set customer for statement generation
     */
    public function setCustomer($customerId) {
        $stmt = $this->pdo->prepare("SELECT * FROM customers WHERE id = ?");
        $stmt->execute([$customerId]);
        $this->customer = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$this->customer) {
            throw new Exception("Customer not found");
        }
        
        return $this;
    }
    
    /**
     * Get statement data for date range - Bank style with merged transactions
     */
    public function getStatementData($startDate, $endDate) {
        if (!$this->customer) {
            throw new Exception("Customer not set");
        }
        
        $customerId = $this->customer['id'];
        
        // Get opening balance (all transactions before start date)
        $openingStmt = $this->pdo->prepare("
            SELECT 
                COALESCE(SUM(i.total), 0) as total_invoiced,
                COALESCE(SUM(p.sum), 0) as total_paid
            FROM invoices i
            INNER JOIN services s ON i.services_id = s.id
            LEFT JOIN payments p ON p.customer_id = s.customer_id AND p.date < ?
            WHERE s.customer_id = ? AND i.invoice_date < ? AND i.deleted_at IS NULL
        ");
        $openingStmt->execute([$startDate, $customerId, $startDate]);
        $openingData = $openingStmt->fetch(PDO::FETCH_ASSOC);
        $openingBalance = ($openingData['total_invoiced'] ?? 0) - ($openingData['total_paid'] ?? 0);
        
        // Get all transactions in period and merge them
        $transactions = [];
        
        // Get invoices as debits
        $invoicesStmt = $this->pdo->prepare("
            SELECT 
                i.id,
                i.invoice_date as transaction_date,
                i.total as amount,
                'DEBIT' as type,
                'INVOICE' as transaction_type,
                CONCAT('Invoice #', i.id, ' - ', COALESCE(s.mikrotik_name, 'Service')) as description,
                s.mikrotik_name as service_name,
                pl.title as plan_name
            FROM invoices i
            INNER JOIN services s ON i.services_id = s.id
            LEFT JOIN plans pl ON s.plan_id = pl.id
            WHERE s.customer_id = ? 
            AND i.invoice_date BETWEEN ? AND ?
            AND i.deleted_at IS NULL
        ");
        $invoicesStmt->execute([$customerId, $startDate, $endDate]);
        $invoices = $invoicesStmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($invoices as $invoice) {
            $transactions[] = [
                'date' => $invoice['transaction_date'],
                'description' => $invoice['description'],
                'reference' => 'INV-' . $invoice['id'],
                'debit' => $invoice['amount'],
                'credit' => 0,
                'type' => 'INVOICE',
                'details' => $invoice['service_name']
            ];
        }
        
        // Get payments as credits
        $paymentsStmt = $this->pdo->prepare("
            SELECT 
                p.id,
                p.date as transaction_date,
                p.sum as amount,
                'CREDIT' as type,
                'PAYMENT' as transaction_type,
                CASE 
                    WHEN p.invoice_id IS NOT NULL THEN CONCAT('Payment for Invoice #', p.invoice_id)
                    ELSE 'General Payment'
                END as description,
                p.payment_type,
                p.trans_id
            FROM payments p
            WHERE p.customer_id = ?
            AND p.date BETWEEN ? AND ?
            ORDER BY p.date ASC
        ");
        $paymentsStmt->execute([$customerId, $startDate, $endDate]);
        $payments = $paymentsStmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($payments as $payment) {
            $transactions[] = [
                'date' => $payment['transaction_date'],
                'description' => $payment['description'],
                'reference' => $payment['trans_id'] ?: 'PAY-' . $payment['id'],
                'debit' => 0,
                'credit' => $payment['amount'],
                'type' => 'PAYMENT',
                'details' => $payment['payment_type'] ?: 'M-Pesa'
            ];
        }
        
        // Sort transactions by date
        usort($transactions, function($a, $b) {
            return strtotime($a['date']) - strtotime($b['date']);
        });
        
        // Calculate running balance
        $runningBalance = $openingBalance;
        foreach ($transactions as &$transaction) {
            $runningBalance += $transaction['debit'] - $transaction['credit'];
            $transaction['balance'] = $runningBalance;
        }
        
        // Calculate period totals
        $totalDebits = array_sum(array_column($transactions, 'debit'));
        $totalCredits = array_sum(array_column($transactions, 'credit'));
        $closingBalance = $openingBalance + $totalDebits - $totalCredits;
        
        return [
            'transactions' => $transactions,
            'opening_balance' => $openingBalance,
            'closing_balance' => $closingBalance,
            'totals' => [
                'debits' => $totalDebits,
                'credits' => $totalCredits,
                'net_movement' => $totalDebits - $totalCredits
            ],
            'period' => [
                'start' => $startDate,
                'end' => $endDate
            ]
        ];
    }
    
    /**
     * Generate QR code data for verification
     */
    private function generateQRData($statementId) {
        $data = [
            'company' => 'TONYCOMM GROUP LTD',
            'statement_id' => $statementId,
            'customer_id' => $this->customer['id'],
            'generated_at' => date('Y-m-d H:i:s'),
            'verify_url' => 'https://portal.tonycommgroupltd.com/verify-statement.php?id=' . $statementId
        ];
        
        return json_encode($data);
    }
    
    /**
     * Generate QR code image using QR Server API
     */
    private function generateQRCode($data, $size = 150) {
        $encodedData = urlencode($data);
        // Using QR Server which is more reliable than Google Charts
        $qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size={$size}x{$size}&data={$encodedData}";
        return $qrUrl;
    }
    
    /**
     * Generate HTML statement
     */
    public function generateHTML($startDate, $endDate) {
        $data = $this->getStatementData($startDate, $endDate);
        $this->statementId = 'STMT-' . $this->customer['id'] . '-' . date('Ymd') . '-' . substr(md5(time()), 0, 6);
        $this->baseUrl = 'https://portal.tonycommgroupltd.com';
        $qrData = $this->generateQRData($this->statementId);
        $qrCodeUrl = $this->generateQRCode($qrData);
        
        ob_start();
        ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Customer Statement - <?php echo htmlspecialchars($this->customer['name']); ?></title>
    <style>
        body { 
            font-family: Arial, sans-serif; 
            margin: 0; 
            padding: 20px; 
            color: #333; 
            line-height: 1.4;
        }
        .statement-container { 
            max-width: 800px; 
            margin: 0 auto; 
            background: white;
        }
        .letterhead { 
            border-bottom: 3px solid #4f46e5; 
            margin-bottom: 30px; 
            padding-bottom: 20px; 
        }
        .company-info { 
            display: flex; 
            justify-content: space-between; 
            align-items: flex-start; 
        }
        .company-details h1 { 
            color: #4f46e5; 
            font-size: 24px; 
            margin: 0 0 10px 0; 
            font-weight: bold; 
        }
        .company-details p { 
            margin: 2px 0; 
            color: #666; 
        }
        .logo { 
            max-width: 120px; 
            height: auto; 
        }
        .statement-header { 
            background: #f8f9ff; 
            padding: 20px; 
            margin: 20px 0; 
            border-radius: 8px; 
        }
        .statement-title { 
            font-size: 28px; 
            color: #4f46e5; 
            margin: 0 0 15px 0; 
            text-align: center; 
        }
        .statement-info { 
            display: flex; 
            justify-content: space-between; 
        }
        .customer-info, .period-info { 
            flex: 1; 
        }
        .section-title { 
            color: #4f46e5; 
            font-size: 18px; 
            border-bottom: 2px solid #e5e7eb; 
            padding-bottom: 5px; 
            margin: 30px 0 15px 0; 
        }
        table { 
            width: 100%; 
            border-collapse: collapse; 
            margin: 10px 0; 
        }
        th, td { 
            text-align: left; 
            padding: 12px; 
            border-bottom: 1px solid #e5e7eb; 
        }
        th { 
            background: #4f46e5; 
            color: white; 
            font-weight: bold; 
        }
        .amount { 
            text-align: right; 
            font-weight: bold; 
        }
        .total-row { 
            background: #f8f9ff; 
            font-weight: bold; 
        }
        .section-title {
            color: #004080;
            margin-top: 30px;
            margin-bottom: 15px;
            border-bottom: 2px solid #004080;
            padding-bottom: 8px;
            font-size: 18px;
        }
        .balance-section {
            margin-bottom: 25px;
            padding: 15px;
            background-color: #f0f8ff;
            border: 2px solid #004080;
            border-radius: 8px;
        }
        .balance-row td {
            padding: 12px;
            font-size: 16px;
            background-color: #e3f2fd;
        }
        /* Transaction type styling */
        .debit-row {
            background-color: #fff5f5;
        }
        .credit-row {
            background-color: #f0fff4;
        }
        .debit {
            color: #d32f2f;
            font-weight: bold;
        }
        .credit {
            color: #2e7d32;
            font-weight: bold;
        }
        .balance {
            color: #1565c0;
            font-weight: bold;
            background-color: #e8f4fd;
        }
        /* Alternating row colors for better readability */
        tbody tr:nth-child(even) {
            background-color: #fafafa;
        }
        /* Enhanced QR code section */
        .qr-section {
            text-align: center;
            margin-top: 30px;
            padding: 20px;
            border: 2px solid #004080;
            border-radius: 10px;
            background-color: #f0f8ff;
        }
        .verification-section { 
            margin-top: 40px; 
            padding: 20px; 
            background: #f8f9ff; 
            border-radius: 8px; 
            text-align: center; 
        }
        .qr-code { 
            margin: 10px 0; 
        }
        .footer { 
            margin-top: 40px; 
            text-align: center; 
            color: #666; 
            font-size: 12px; 
            border-top: 1px solid #e5e7eb; 
            padding-top: 20px; 
        }
        @media print {
            body { margin: 0; padding: 15px; }
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="statement-container">
        <!-- Company Letterhead -->
        <div class="letterhead">
            <div class="company-info">
                <div class="company-details">
                    <h1><?php echo $this->companyInfo['name']; ?></h1>
                    <p><?php echo $this->companyInfo['address']; ?></p>
                    <p>Email: <?php echo $this->companyInfo['email']; ?></p>
                    <p>Website: <?php echo $this->companyInfo['website']; ?></p>
                    <?php if (!empty($this->companyInfo['phone'])): ?>
                    <p>Phone: <?php echo $this->companyInfo['phone']; ?></p>
                    <?php endif; ?>
                </div>
                <div class="logo-section">
                    <?php if (file_exists($this->companyInfo['logo_path'])): ?>
                    <img src="<?php echo $this->companyInfo['logo_path']; ?>" alt="Company Logo" class="logo">
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Statement Header -->
        <div class="statement-header">
            <h2 class="statement-title">CUSTOMER STATEMENT</h2>
            <div class="statement-info">
                <div class="customer-info">
                    <h3>Customer Details</h3>
                    <p><strong>Name:</strong> <?php echo htmlspecialchars($this->customer['name']); ?></p>
                    <p><strong>Phone:</strong> <?php echo htmlspecialchars($this->customer['phone_number']); ?></p>
                    <p><strong>Customer ID:</strong> <?php echo $this->customer['id']; ?></p>
                    <?php if (!empty($this->customer['address'])): ?>
                    <p><strong>Address:</strong> <?php echo htmlspecialchars($this->customer['address']); ?></p>
                    <?php endif; ?>
                </div>
                <div class="period-info">
                    <h3>Statement Period</h3>
                    <p><strong>From:</strong> <?php echo date('d M Y', strtotime($data['period']['start'])); ?></p>
                    <p><strong>To:</strong> <?php echo date('d M Y', strtotime($data['period']['end'])); ?></p>
                    <p><strong>Generated:</strong> <?php echo date('d M Y H:i'); ?></p>
                    <p><strong>Statement ID:</strong> <?php echo $this->statementId; ?></p>
                </div>
            </div>
        </div>

        <!-- Opening Balance -->
        <div class="balance-section">
            <h3 class="section-title">Opening Balance</h3>
            <table>
                <tr class="balance-row">
                    <td><strong>Balance Brought Forward</strong></td>
                    <td class="amount"><strong>KES <?php echo number_format($data['opening_balance'], 2); ?></strong></td>
                </tr>
            </table>
        </div>

        <!-- Transaction History - Bank Style -->
        <h3 class="section-title">Transaction History</h3>
        <?php if (!empty($data['transactions'])): ?>
        <table>
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Description</th>
                    <th>Reference</th>
                    <th class="amount">Debit (KES)</th>
                    <th class="amount">Credit (KES)</th>
                    <th class="amount">Balance (KES)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($data['transactions'] as $transaction): ?>
                <tr class="<?php echo strtolower($transaction['type']); ?>-row">
                    <td><?php echo date('d M Y', strtotime($transaction['date'])); ?></td>
                    <td>
                        <?php echo htmlspecialchars($transaction['description']); ?>
                        <?php if (!empty($transaction['details'])): ?>
                            <br><small style="color: #666;"><?php echo htmlspecialchars($transaction['details']); ?></small>
                        <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($transaction['reference']); ?></td>
                    <td class="amount debit">
                        <?php echo $transaction['debit'] > 0 ? number_format($transaction['debit'], 2) : '-'; ?>
                    </td>
                    <td class="amount credit">
                        <?php echo $transaction['credit'] > 0 ? number_format($transaction['credit'], 2) : '-'; ?>
                    </td>
                    <td class="amount balance">
                        <strong><?php echo number_format($transaction['balance'], 2); ?></strong>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php else: ?>
        <div style="text-align: center; padding: 40px; color: #666;">
            <p><strong>No transactions found for this period.</strong></p>
        </div>
        <?php endif; ?>

        <!-- Summary Section -->
        <h3 class="section-title">Period Summary</h3>
        <table>
            <tr>
                <td><strong>Opening Balance</strong></td>
                <td class="amount"><strong>KES <?php echo number_format($data['opening_balance'], 2); ?></strong></td>
            </tr>
            <tr class="debit-row">
                <td><strong>Total Debits (Invoices)</strong></td>
                <td class="amount debit"><strong>KES <?php echo number_format($data['totals']['debits'], 2); ?></strong></td>
            </tr>
            <tr class="credit-row">
                <td><strong>Total Credits (Payments)</strong></td>
                <td class="amount credit"><strong>KES <?php echo number_format($data['totals']['credits'], 2); ?></strong></td>
            </tr>
            <tr class="total-row">
                <td><strong>Closing Balance</strong></td>
                <td class="amount balance"><strong>KES <?php echo number_format($data['closing_balance'], 2); ?></strong></td>
            </tr>
        </table>

        <!-- Statement Verification Section -->
        <div class="qr-section">
            <h3 style="color: #004080; margin-bottom: 15px;">📋 Electronic Statement Verification</h3>
            
            <table style="width: 100%; border: none;">
                <tr>
                    <td style="width: 60%; vertical-align: top; border: none; padding: 0;">
                        <div style="background: white; padding: 15px; border-radius: 6px; border: 1px solid #ddd;">
                            <p style="margin: 8px 0;"><strong>Statement ID:</strong> <code style="background: #f5f5f5; padding: 2px 6px; border-radius: 3px;"><?php echo $this->statementId; ?></code></p>
                            <p style="margin: 8px 0;"><strong>Generated:</strong> <?php echo date('d M Y H:i:s'); ?></p>
                            <p style="margin: 8px 0;"><strong>Valid Until:</strong> <?php echo date('d M Y', strtotime('+1 year')); ?></p>
                            <p style="margin: 8px 0; font-size: 12px; color: #666;">
                                <strong>🔒 Verification:</strong> Visit <strong><?php echo $this->baseUrl ?? 'portal.tonycommgroupltd.com'; ?>/verify-statement.php</strong>
                            </p>
                        </div>
                    </td>
                    <td style="width: 40%; text-align: center; vertical-align: middle; border: none; padding: 0 0 0 20px;">
                        <!-- QR Code -->
                        <div style="background: white; padding: 15px; border: 2px solid #004080; border-radius: 8px; display: inline-block;">
                            <img src="<?php echo $qrCodeUrl; ?>" 
                                 alt="Statement Verification QR Code" 
                                 style="width: 120px; height: 120px; display: block;">
                            <p style="font-size: 11px; margin: 8px 0 0 0; color: #666;">Scan to Verify</p>
                        </div>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Footer -->
        <div class="footer">
            <p>This is a computer-generated statement and does not require a signature.</p>
            <p>For any queries regarding this statement, please contact us at <?php echo $this->companyInfo['email']; ?></p>
            <p>&copy; <?php echo date('Y'); ?> <?php echo $this->companyInfo['name']; ?>. All rights reserved.</p>
        </div>
    </div>
</body>
</html>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Convert HTML to PDF and force download
     */
    public function downloadPDF($startDate, $endDate, $filename = null) {
        if (!$filename) {
            $filename = 'Statement_' . $this->customer['name'] . '_' . date('Y-m-d') . '.pdf';
        }
        
        // Clean filename
        $filename = preg_replace('/[^A-Za-z0-9_\-\.]/', '', $filename);
        
        $html = $this->generateHTML($startDate, $endDate);
        
        // For now, we'll output HTML that can be saved as PDF by browser
        // Later we can integrate a proper PDF library like TCPDF or mPDF
        
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: inline; filename="' . $filename . '"');
        
        echo $html;
        exit;
    }
}
?>