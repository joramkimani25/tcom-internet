<?php
// generate_statement_html_0742102447.php
// This generates an HTML statement with the same design as customer_statement.php
// For customer: Comfort Wairimu (0742102447)

$statementId = 'STMT-7057-20260107-XYZ789';
$baseUrl = 'https://portal.tonycommgroupltd.com';
$qrData = json_encode([
    'company' => 'TONYCOMM GROUP LTD',
    'statement_id' => $statementId,
    'customer_id' => 7057,
    'generated_at' => date('Y-m-d H:i:s'),
    'verify_url' => $baseUrl . '/verify-statement.php?id=' . $statementId
]);
$qrCodeUrl = "https://api.qrserver.com/v1/create-qr-code/?size=150x150&data=" . urlencode($qrData);

// Transaction data for 2025 (excluding 2024 general payments)
$transactions = [
    ['date' => '2025-06-25', 'description' => 'Invoice #22821 - comfortnjeri', 'reference' => 'INV-22821', 'debit' => 3500.00, 'credit' => 0, 'balance' => -3500.00, 'type' => 'INVOICE', 'details' => ''],
    ['date' => '2025-06-25', 'description' => 'Payment for Invoice #22821', 'reference' => 'TFP9BDKZS7', 'debit' => 0, 'credit' => 3500.00, 'balance' => 0.00, 'type' => 'PAYMENT', 'details' => 'M-Pesa'],
    ['date' => '2025-07-22', 'description' => 'Invoice #24922 - comfortnjeri', 'reference' => 'INV-24922', 'debit' => 1500.00, 'credit' => 0, 'balance' => -1500.00, 'type' => 'INVOICE', 'details' => ''],
    ['date' => '2025-07-25', 'description' => 'Payment for Invoice #24922', 'reference' => 'TGP1F55GHX', 'debit' => 0, 'credit' => 1500.00, 'balance' => 0.00, 'type' => 'PAYMENT', 'details' => 'M-Pesa'],
    ['date' => '2025-08-22', 'description' => 'Invoice #27291 - comfortnjeri', 'reference' => 'INV-27291', 'debit' => 1500.00, 'credit' => 0, 'balance' => -1500.00, 'type' => 'INVOICE', 'details' => ''],
    ['date' => '2025-08-25', 'description' => 'Payment for Invoice #27291', 'reference' => 'THP1XJZ8XN', 'debit' => 0, 'credit' => 1500.00, 'balance' => 0.00, 'type' => 'PAYMENT', 'details' => 'M-Pesa'],
    ['date' => '2025-09-22', 'description' => 'Invoice #29834 - comfortnjeri', 'reference' => 'INV-29834', 'debit' => 1500.00, 'credit' => 0, 'balance' => -1500.00, 'type' => 'INVOICE', 'details' => ''],
    ['date' => '2025-09-25', 'description' => 'Payment for Invoice #29834', 'reference' => 'TIP2G5N87R', 'debit' => 0, 'credit' => 1500.00, 'balance' => 0.00, 'type' => 'PAYMENT', 'details' => 'M-Pesa'],
    ['date' => '2025-10-22', 'description' => 'Invoice #32421 - comfortnjeri', 'reference' => 'INV-32421', 'debit' => 1500.00, 'credit' => 0, 'balance' => -1500.00, 'type' => 'INVOICE', 'details' => ''],
    ['date' => '2025-10-25', 'description' => 'Payment for Invoice #32421', 'reference' => 'TJP2G8FCZ0', 'debit' => 0, 'credit' => 1500.00, 'balance' => 0.00, 'type' => 'PAYMENT', 'details' => 'M-Pesa'],
    ['date' => '2025-11-22', 'description' => 'Invoice #35150 - comfortnjeri', 'reference' => 'INV-35150', 'debit' => 1500.00, 'credit' => 0, 'balance' => -1500.00, 'type' => 'INVOICE', 'details' => ''],
    ['date' => '2025-11-25', 'description' => 'Payment for Invoice #35150', 'reference' => 'TKP2GB5FX4', 'debit' => 0, 'credit' => 1500.00, 'balance' => 0.00, 'type' => 'PAYMENT', 'details' => 'M-Pesa'],
    ['date' => '2025-12-23', 'description' => 'Invoice #37956 - comfortnjeri', 'reference' => 'INV-37956', 'debit' => 1500.00, 'credit' => 0, 'balance' => -1500.00, 'type' => 'INVOICE', 'details' => ''],
    ['date' => '2025-12-27', 'description' => 'Payment for Invoice #37956', 'reference' => 'TLR2G269KT', 'debit' => 0, 'credit' => 1500.00, 'balance' => 0.00, 'type' => 'PAYMENT', 'details' => 'M-Pesa'],
];

$totalDebits = 12500.00;
$totalCredits = 12500.00;
$openingBalance = 0.00;
$closingBalance = 0.00;
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Customer Statement - Comfort Wairimu</title>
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
        tbody tr:nth-child(even) {
            background-color: #fafafa;
        }
        .total-row {
            background: #f8f9ff;
            font-weight: bold;
        }
        .qr-section {
            text-align: center;
            margin-top: 30px;
            padding: 20px;
            border: 2px solid #004080;
            border-radius: 10px;
            background-color: #f0f8ff;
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
                    <h1>TONYCOMM GROUP LTD</h1>
                    <p>P.O Box 441-20100, NAKURU, KENYA</p>
                    <p>Email: tonycommgroupltd@gmail.com</p>
                    <p>Website: www.tonycommgroupltd.com</p>
                    <p>Phone: +254 110 345 166</p>
                </div>
                <div class="logo-section">
                    <?php if (file_exists('logo.png')): ?>
                    <img src="logo.png" alt="Company Logo" class="logo">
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
                    <p><strong>Name:</strong> Comfort Wairimu</p>
                    <p><strong>Phone:</strong> 0742102447</p>
                    <p><strong>Customer ID:</strong> 7057</p>
                    <p><strong>Address:</strong> Kenyatta Avenue Nakuru-20100</p>
                </div>
                <div class="period-info">
                    <h3>Statement Period</h3>
                    <p><strong>From:</strong> 25 Jun 2025</p>
                    <p><strong>To:</strong> 27 Dec 2025</p>
                    <p><strong>Generated:</strong> <?php echo date('d M Y H:i'); ?></p>
                    <p><strong>Statement ID:</strong> <?php echo $statementId; ?></p>
                </div>
            </div>
        </div>

        <!-- Opening Balance -->
        <div class="balance-section">
            <h3 class="section-title">Opening Balance</h3>
            <table>
                <tr class="balance-row">
                    <td><strong>Balance Brought Forward</strong></td>
                    <td class="amount"><strong>KES <?php echo number_format($openingBalance, 2); ?></strong></td>
                </tr>
            </table>
        </div>

        <!-- Transaction History -->
        <h3 class="section-title">Transaction History</h3>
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
                <?php foreach ($transactions as $transaction): ?>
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

        <!-- Summary Section -->
        <h3 class="section-title">Period Summary</h3>
        <table>
            <tr>
                <td><strong>Opening Balance</strong></td>
                <td class="amount"><strong>KES <?php echo number_format($openingBalance, 2); ?></strong></td>
            </tr>
            <tr class="debit-row">
                <td><strong>Total Debits (Invoices)</strong></td>
                <td class="amount debit"><strong>KES <?php echo number_format($totalDebits, 2); ?></strong></td>
            </tr>
            <tr class="credit-row">
                <td><strong>Total Credits (Payments)</strong></td>
                <td class="amount credit"><strong>KES <?php echo number_format($totalCredits, 2); ?></strong></td>
            </tr>
            <tr class="total-row">
                <td><strong>Closing Balance</strong></td>
                <td class="amount balance"><strong>KES <?php echo number_format($closingBalance, 2); ?></strong></td>
            </tr>
        </table>

        <!-- Statement Verification Section with QR Code -->
        <div class="qr-section">
            <h3 style="color: #004080; margin-bottom: 15px;">📋 Electronic Statement Verification</h3>
            
            <table style="width: 100%; border: none;">
                <tr>
                    <td style="width: 60%; vertical-align: top; border: none; padding: 0;">
                        <div style="background: white; padding: 15px; border-radius: 6px; border: 1px solid #ddd;">
                            <p style="margin: 8px 0;"><strong>Statement ID:</strong> <code style="background: #f5f5f5; padding: 2px 6px; border-radius: 3px;"><?php echo $statementId; ?></code></p>
                            <p style="margin: 8px 0;"><strong>Generated:</strong> <?php echo date('d M Y H:i:s'); ?></p>
                            <p style="margin: 8px 0;"><strong>Valid Until:</strong> <?php echo date('d M Y', strtotime('+1 year')); ?></p>
                            <p style="margin: 8px 0; font-size: 12px; color: #666;">
                                <strong>🔒 Verification:</strong> Visit <strong><?php echo $baseUrl; ?>/verify-statement.php</strong>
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
            <p>For any queries regarding this statement, please contact us at tonycommgroupltd@gmail.com</p>
            <p>&copy; <?php echo date('Y'); ?> TONYCOMM GROUP LTD. All rights reserved.</p>
        </div>
    </div>
</body>
</html>

