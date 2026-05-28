# M-Pesa STK Push Integration Setup Guide

This guide will help you set up M-Pesa STK Push integration for your TonyComm portal. This integration works with your existing billing system that handles callbacks and payment processing.

## Files Created

The following files have been created for the M-Pesa integration:

### Configuration
- `config/mpesa.php` - M-Pesa configuration settings
- `mpesa_integration.sql` - Database tables and structure

### Core Files
- `includes/mpesa_service.php` - M-Pesa service class with STK Push functionality
- `mpesa_payment.php` - Payment page with user interface

**Note**: No callback handlers needed since your existing billing system handles M-Pesa callbacks.

## Setup Steps

### 1. Database Setup

Run the SQL script to create the required tables:

```sql
-- Execute this in your database
source mpesa_integration.sql;
-- OR copy and paste the contents of mpesa_integration.sql into your database
```

### 2. Get M-Pesa Credentials

#### For Sandbox Testing:
1. Visit [Safaricom Developer Portal](https://developer.safaricom.co.ke/)
2. Sign up/login to your account
3. Create a new app
4. Get your Consumer Key and Consumer Secret
5. Use the sandbox test credentials provided

#### For Production:
1. Apply for M-Pesa API access through Safaricom
2. Complete the integration testing process
3. Get production credentials

### 3. Configure Credentials

Update `config/mpesa.php` with your actual credentials:

```php
// Replace these values in config/mpesa.php
'consumer_key' => 'YOUR_ACTUAL_CONSUMER_KEY',
'consumer_secret' => 'YOUR_ACTUAL_CONSUMER_SECRET',
'business_short_code' => 'YOUR_BUSINESS_SHORTCODE', // Use 174379 for sandbox
'passkey' => 'YOUR_PASSKEY', // Use the sandbox passkey for testing
```

### 4. Set Up Callback URLs

#### For Local Development:
1. Install ngrok: `npm install -g ngrok`
2. Run: `ngrok http 80` (or your local port)
3. Update the callback URLs in `config/mpesa.php`:

```php
'callback_url' => 'https://your-ngrok-url.ngrok.io/api/mpesa_callback.php',
'result_url' => 'https://your-ngrok-url.ngrok.io/api/mpesa_result.php',
'queue_timeout_url' => 'https://your-ngrok-url.ngrok.io/api/mpesa_timeout.php',
```

#### For Production:
Update with your actual domain:
```php
'callback_url' => 'https://portal.tonycommgroupltd.com/api/mpesa_callback.php',
```

### 5. Test the Integration

#### Sandbox Testing:
1. Use phone number: `254708374149` (sandbox test number)
2. Use any amount (minimum 1 KES)
3. When prompted on phone, enter PIN: `1234`

#### Test Process:
1. Visit `mpesa_payment.php`
2. Enter test phone number: `254708374149`
3. Enter amount: `100`
4. Click "Send STK Push"
5. Check your phone for M-Pesa prompt
6. Enter PIN `1234` to complete payment

### 6. Go Live

When ready for production:

1. Update `config/mpesa.php`:
```php
'environment' => 'live',
```

2. Uncomment the live URLs:
```php
'base_url' => 'https://api.safaricom.co.ke',
'auth_url' => 'https://api.safaricom.co.ke/oauth/v1/generate?grant_type=client_credentials',
// ... etc
```

3. Update with your production credentials
4. Test thoroughly with small amounts first

## Usage

### Initiating Payment

Users can access the M-Pesa payment page through:
- Sidebar navigation: "M-Pesa Payment"
- Direct URL: `mpesa_payment.php`

### Checking Transaction Status

1. From the payment page after initiating STK Push
2. Using the "Check Payment Status" button
3. Database query: `SELECT * FROM mpesa_transactions WHERE phone_number = ?`

### Integration with Existing System

To integrate with your billing system:

1. **Update Payment Records:**
```php
// In api/mpesa_callback.php, after successful payment
if ($resultCode == 0) {
    // Add code to update invoice payments
    $stmt = $pdo->prepare("
        UPDATE invoices 
        SET payment_status = 'paid', paid_amount = paid_amount + ? 
        WHERE id = ? AND customer_id = ?
    ");
    $stmt->execute([$amount, $invoiceId, $customerId]);
}
```

2. **Link to Services:**
```php
// Add customer_id to mpesa_transactions table
ALTER TABLE mpesa_transactions ADD COLUMN customer_id INT(11);
ALTER TABLE mpesa_transactions ADD FOREIGN KEY (customer_id) REFERENCES customers(id);
```

## Monitoring and Logs

### Transaction Monitoring:
```sql
-- Recent transactions
SELECT * FROM mpesa_transactions ORDER BY created_at DESC LIMIT 10;

-- Today's revenue
SELECT SUM(amount) as today_revenue 
FROM mpesa_transactions 
WHERE DATE(created_at) = CURDATE() AND status = 'completed';

-- Failed transactions
SELECT * FROM mpesa_transactions 
WHERE status = 'failed' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR);
```

### Log Files:
- `api/mpesa_callback.log` - All callback requests
- `api/mpesa_result.log` - Result endpoint logs  
- `api/mpesa_timeout.log` - Timeout endpoint logs
- Server error logs for debugging

## Security Considerations

1. **HTTPS Required:** All callback URLs must use HTTPS
2. **Validate Callbacks:** Always verify callback authenticity
3. **Secure Credentials:** Never expose credentials in client-side code
4. **Database Security:** Use prepared statements (already implemented)
5. **Rate Limiting:** Consider implementing rate limiting for payment requests

## Troubleshooting

### Common Issues:

1. **Invalid Credentials Error:**
   - Check consumer key/secret in `config/mpesa.php`
   - Ensure credentials are for correct environment (sandbox/live)

2. **Callback Not Received:**
   - Verify callback URLs are accessible
   - Check ngrok is running (for local development)
   - Ensure HTTPS is enabled

3. **STK Push Not Received:**
   - Verify phone number format (254XXXXXXXXX)
   - Check if phone number is M-Pesa registered
   - For sandbox, use test number: `254708374149`

4. **Transaction Timeout:**
   - Normal timeout is 30-60 seconds
   - User should complete within this timeframe
   - Implement retry mechanism if needed

## Support

For M-Pesa API issues:
- Safaricom Developer Support: developer.support@safaricom.co.ke
- Documentation: https://developer.safaricom.co.ke/

For integration help:
- Check server error logs
- Review callback logs
- Test with sandbox credentials first

## Next Steps

1. **Set up your sandbox credentials**
2. **Run the database migration**  
3. **Test with sandbox phone number**
4. **Configure callback URLs**
5. **Integrate with your billing system**
6. **Apply for production credentials**
7. **Go live with proper testing**