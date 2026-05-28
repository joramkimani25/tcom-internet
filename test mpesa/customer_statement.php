<?php
// customer_statement.php - Customer Statement Generator and Viewer
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/database.php';
require_once 'includes/auth.php';
require_once 'includes/CustomerStatement.php';

requireAuth();

$customer = getCustomerData();
$message = '';
$messageType = '';

// Handle statement generation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $startDate = $_POST['start_date'] ?? '';
    $endDate = $_POST['end_date'] ?? '';
    
    if ($action === 'generate_statement') {
        if (empty($startDate) || empty($endDate)) {
            $message = 'Please select both start and end dates.';
            $messageType = 'error';
        } else {
            try {
                $statement = new CustomerStatement($pdo);
                $statement->setCustomer($_SESSION['customer_id']);
                
                // Generate and download PDF
                $statement->downloadPDF($startDate, $endDate);
                exit;
            } catch (Exception $e) {
                $message = 'Error generating statement: ' . $e->getMessage();
                $messageType = 'error';
            }
        }
    }
}

// Set default date range (last 3 months)
$defaultEndDate = date('Y-m-d');
$defaultStartDate = date('Y-m-d', strtotime('-3 months'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <meta name="color-scheme" content="light only">
    <meta name="supported-color-schemes" content="light">
    <title>Customer Statement - TonyComm WiFi</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="css/app.css" rel="stylesheet">
    
    <style>
        .statement-container {
            max-width: 600px;
            margin: 0 auto;
            padding: var(--space-lg);
        }
        
        .statement-card {
            background: var(--surface);
            border-radius: var(--radius-xl);
            padding: var(--space-xl);
            box-shadow: var(--card-shadow);
            margin-bottom: var(--space-lg);
        }
        
        .statement-header {
            text-align: center;
            margin-bottom: var(--space-xl);
            padding-bottom: var(--space-lg);
            border-bottom: 2px solid var(--outline-variant);
        }
        
        .statement-icon {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            border-radius: var(--radius-full);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto var(--space-md);
            color: var(--on-primary);
            font-size: 2rem;
        }
        
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: var(--space-md);
            margin-bottom: var(--space-lg);
        }
        
        .date-input {
            width: 100%;
            padding: var(--space-3);
            border: 2px solid var(--outline);
            border-radius: var(--radius-lg);
            font-size: var(--text-base);
            background: var(--surface);
            color: var(--on-surface);
        }
        
        .date-input:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.1);
        }
        
        .btn-generate {
            width: 100%;
            padding: var(--space-4);
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: var(--on-primary);
            border: none;
            border-radius: var(--radius-lg);
            font-size: var(--text-lg);
            font-weight: var(--font-semibold);
            cursor: pointer;
            transition: var(--transition-fast);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: var(--space-2);
        }
        
        .btn-generate:hover {
            transform: translateY(-2px);
            box-shadow: var(--elevation-3);
        }
        
        .features-list {
            background: var(--surface-variant);
            border-radius: var(--radius-lg);
            padding: var(--space-lg);
            margin-top: var(--space-xl);
        }
        
        .features-list h3 {
            color: var(--primary);
            margin-bottom: var(--space-md);
            display: flex;
            align-items: center;
            gap: var(--space-2);
        }
        
        .features-list ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .features-list li {
            padding: var(--space-2) 0;
            display: flex;
            align-items: center;
            gap: var(--space-2);
            color: var(--on-surface-variant);
        }
        
        .features-list li i {
            color: var(--success);
            width: 20px;
        }
        
        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="statement-container">
        <a href="billing.php" class="back-link" style="display: inline-flex; align-items: center; color: var(--on-surface-variant); text-decoration: none; margin-bottom: var(--space-lg); font-size: var(--text-sm); padding: var(--space-2) var(--space-3); border-radius: var(--radius); transition: var(--transition-fast);">
            <i class="fas fa-arrow-left" style="margin-right: var(--space-2);"></i>
            Back to Billing
        </a>
        
        <div class="statement-card">
            <div class="statement-header">
                <div class="statement-icon">
                    <i class="fas fa-file-invoice-dollar"></i>
                </div>
                <h1 style="color: var(--on-surface); margin-bottom: var(--space-2);">Download Statement</h1>
                <p style="color: var(--on-surface-variant);">Generate a professional PDF statement for your records</p>
            </div>
            
            <?php if ($message): ?>
                <div class="alert alert-<?php echo $messageType; ?>" style="padding: var(--space-4); margin-bottom: var(--space-lg); border-radius: var(--radius-lg); display: flex; align-items: center; gap: var(--space-2);">
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>
            
            <form method="POST">
                <input type="hidden" name="action" value="generate_statement">
                
                <div class="form-group">
                    <label style="display: block; margin-bottom: var(--space-2); font-weight: var(--font-medium); color: var(--on-surface);">
                        <i class="fas fa-user" style="margin-right: var(--space-1);"></i>
                        Customer Details
                    </label>
                    <div style="background: var(--surface-variant); padding: var(--space-3); border-radius: var(--radius-lg); margin-bottom: var(--space-lg);">
                        <p><strong>Name:</strong> <?php echo htmlspecialchars($customer['name']); ?></p>
                        <p><strong>Phone:</strong> <?php echo htmlspecialchars($customer['phone_number']); ?></p>
                        <p><strong>Customer ID:</strong> <?php echo $customer['id']; ?></p>
                    </div>
                </div>
                
                <div class="form-group">
                    <label style="display: block; margin-bottom: var(--space-2); font-weight: var(--font-medium); color: var(--on-surface);">
                        <i class="fas fa-calendar-alt" style="margin-right: var(--space-1);"></i>
                        Statement Period
                    </label>
                    <div class="form-row">
                        <div>
                            <label style="display: block; margin-bottom: var(--space-1); font-size: var(--text-sm); color: var(--on-surface-variant);">From Date</label>
                            <input 
                                type="date" 
                                name="start_date" 
                                class="date-input"
                                value="<?php echo htmlspecialchars($_POST['start_date'] ?? $defaultStartDate); ?>"
                                max="<?php echo date('Y-m-d'); ?>"
                                required
                            >
                        </div>
                        <div>
                            <label style="display: block; margin-bottom: var(--space-1); font-size: var(--text-sm); color: var(--on-surface-variant);">To Date</label>
                            <input 
                                type="date" 
                                name="end_date" 
                                class="date-input"
                                value="<?php echo htmlspecialchars($_POST['end_date'] ?? $defaultEndDate); ?>"
                                max="<?php echo date('Y-m-d'); ?>"
                                required
                            >
                        </div>
                    </div>
                </div>
                
                <button type="submit" class="btn-generate">
                    <i class="fas fa-download"></i>
                    Generate & Download Statement
                </button>
            </form>
            
            <div class="features-list">
                <h3>
                    <i class="fas fa-shield-alt"></i>
                    Statement Features
                </h3>
                <ul>
                    <li>
                        <i class="fas fa-check"></i>
                        Professional company letterhead with logo
                    </li>
                    <li>
                        <i class="fas fa-check"></i>
                        Complete invoice and payment history
                    </li>
                    <li>
                        <i class="fas fa-check"></i>
                        Summary with outstanding balances
                    </li>
                    <li>
                        <i class="fas fa-check"></i>
                        QR code for electronic verification
                    </li>
                    <li>
                        <i class="fas fa-check"></i>
                        PDF format suitable for printing or digital storage
                    </li>
                    <li>
                        <i class="fas fa-check"></i>
                        Unique statement ID for reference
                    </li>
                </ul>
            </div>
        </div>
    </div>
    
    <?php include 'includes/footer.php'; ?>
    
    <script>
        // Validate date range
        document.querySelector('form').addEventListener('submit', function(e) {
            const startDate = new Date(document.querySelector('input[name="start_date"]').value);
            const endDate = new Date(document.querySelector('input[name="end_date"]').value);
            
            if (startDate > endDate) {
                e.preventDefault();
                alert('Start date must be before end date.');
                return false;
            }
            
            // Show loading state
            const btn = document.querySelector('.btn-generate');
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating...';
            btn.disabled = true;
        });
        
        // Set reasonable defaults for date inputs
        window.addEventListener('load', function() {
            const startInput = document.querySelector('input[name="start_date"]');
            const endInput = document.querySelector('input[name="end_date"]');
            
            // Update end date when start date changes
            startInput.addEventListener('change', function() {
                if (this.value) {
                    endInput.min = this.value;
                }
            });
        });
    </script>
</body>
</html>