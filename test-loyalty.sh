#!/bin/bash
# Test loyalty endpoints

# Login first
TOKEN=$(curl -s -X POST http://localhost:3500/api/auth/login \
  -H "Content-Type: application/json" \
  -d '{"phone":"0712848481","password":"123456"}' | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('accessToken',''))")

echo "Token: ${TOKEN:0:30}..."

if [ -z "$TOKEN" ]; then
  echo "LOGIN FAILED"
  exit 1
fi

echo ""
echo "=== 1. Check for new tokens (POST /api/loyalty/check) ==="
curl -s http://localhost:3500/api/loyalty/check \
  -X POST \
  -H "Content-Type: application/json" \
  -H "Authorization: Bearer $TOKEN" | python3 -m json.tool

echo ""
echo "=== 2. Get balance (GET /api/loyalty/balance) ==="
curl -s http://localhost:3500/api/loyalty/balance \
  -H "Authorization: Bearer $TOKEN" | python3 -m json.tool

echo ""
echo "=== 3. Get history (GET /api/loyalty/history) ==="
curl -s http://localhost:3500/api/loyalty/history \
  -H "Authorization: Bearer $TOKEN" | python3 -m json.tool
