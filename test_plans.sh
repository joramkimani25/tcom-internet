#!/bin/bash
# Get auth token first
TOKEN=$(curl -s http://localhost:3500/api/auth/request-otp -X POST \
  -H 'Content-Type: application/json' \
  -d '{"phone":"0742102447"}' | python3 -c "import sys,json; print(json.load(sys.stdin).get('message',''))")
echo "OTP request: $TOKEN"

# Check OTP from DB
OTP=$(mysql -u tcom -p'Tcom@2026!' tcom_app -N -e "SELECT code FROM otp_codes WHERE phone='0742102447' ORDER BY id DESC LIMIT 1;")
echo "OTP code: $OTP"

# Verify OTP to get JWT
RESULT=$(curl -s http://localhost:3500/api/auth/verify-otp -X POST \
  -H 'Content-Type: application/json' \
  -d "{\"phone\":\"0742102447\",\"otp\":\"$OTP\"}")
echo "Verify result: $RESULT"

# Extract token
JWT=$(echo $RESULT | python3 -c "import sys,json; print(json.load(sys.stdin).get('token',''))")
echo ""
echo "JWT: $JWT"
echo ""

# Test plans endpoint
echo "=== Available Plans ==="
curl -s http://localhost:3500/api/plans/available \
  -H "Authorization: Bearer $JWT" | python3 -m json.tool | head -40
