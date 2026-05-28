#!/bin/bash
# Get the latest OTP
OTP=$(mysql -u tcom -p'Tcom@2026!' tcom_app -N -e "SELECT code FROM otp_codes WHERE phone='+254742102447' ORDER BY id DESC LIMIT 1;")
echo "Using OTP: $OTP"

# First request fresh OTP
curl -s http://localhost:3500/api/auth/request-otp -X POST \
  -H 'Content-Type: application/json' \
  -d '{"phone":"0742102447"}' > /dev/null

sleep 1

# Get the new OTP
OTP=$(mysql -u tcom -p'Tcom@2026!' tcom_app -N -e "SELECT code FROM otp_codes WHERE phone='+254742102447' ORDER BY id DESC LIMIT 1;")
echo "Fresh OTP: $OTP"

# Verify
RESULT=$(curl -s http://localhost:3500/api/auth/verify-otp -X POST \
  -H 'Content-Type: application/json' \
  -d "{\"phone\":\"0742102447\",\"otp\":\"${OTP}\"}")
echo "Auth result: $RESULT" | head -c 200
echo ""

# Extract token
JWT=$(echo $RESULT | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('token',''))" 2>/dev/null)

if [ -z "$JWT" ]; then
  echo "No JWT, trying existing session"
  # Try getting a session token directly
  JWT=$(mysql -u tcom -p'Tcom@2026!' tcom_app -N -e "SELECT token FROM sessions ORDER BY id DESC LIMIT 1;" 2>/dev/null)
fi

echo "JWT length: ${#JWT}"

echo ""
echo "=== Test /plans/available ==="
curl -s http://localhost:3500/api/plans/available \
  -H "Authorization: Bearer $JWT" | python3 -m json.tool 2>/dev/null | head -50
