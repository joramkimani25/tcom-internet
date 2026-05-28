#!/bin/bash
# Check what phone format is in the DB
echo "=== OTP records ==="
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT phone, code, expires_at FROM otp_codes ORDER BY id DESC LIMIT 5;"

echo ""
echo "=== App users ==="
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT id, phone, name, customer_id FROM app_users LIMIT 5;"
