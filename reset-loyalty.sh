#!/bin/bash
echo "=== Clearing old pre-March tokens and redemptions ==="

# Show what we're deleting
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT * FROM loyalty_tokens;"
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT * FROM token_redemptions;"

# Delete all old tokens and redemptions (fresh start)
mysql -u tcom -p'Tcom@2026!' tcom_app -e "DELETE FROM token_redemptions;"
mysql -u tcom -p'Tcom@2026!' tcom_app -e "DELETE FROM loyalty_tokens;"

echo ""
echo "=== Cleared. Restarting API ==="
pm2 restart 8
sleep 2

echo ""
echo "=== Verify: tables empty ==="
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT COUNT(*) as tokens FROM loyalty_tokens; SELECT COUNT(*) as redemptions FROM token_redemptions;"

echo ""
echo "=== Test: check for tokens (should find 0 since no March payments yet for test user) ==="
TOKEN=$(curl -s -X POST http://localhost:3500/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"phone":"0712848481","password":"123456"}' | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('accessToken',''))")

curl -s http://localhost:3500/api/loyalty/check \
  -X POST \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" | python3 -m json.tool

echo ""
curl -s http://localhost:3500/api/loyalty/balance \
  -H "Authorization: Bearer $TOKEN" | python3 -m json.tool
