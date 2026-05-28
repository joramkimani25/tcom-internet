#!/bin/bash
# Login first
TOKEN=$(curl -s -X POST http://localhost:3500/api/auth/login -H "Content-Type: application/json" -d '{"phone":"0712848481","password":"1234"}' | python3 -c "import json,sys; print(json.load(sys.stdin).get('accessToken',''))")
echo "TOKEN: $TOKEN"
# Get data usage
curl -s -H "Authorization: Bearer $TOKEN" "http://localhost:3500/api/customer/data-usage?days=30" | python3 -m json.tool
