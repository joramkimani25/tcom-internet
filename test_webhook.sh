#!/bin/bash
cat > /tmp/real_test.json << 'EOF'
{"admin_ticket_id":3485,"message":"Test reply from admin dashboard","replied_by":"Admin John"}
EOF
curl -s -X POST http://localhost:3500/api/tickets/webhook/reply \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: tcom_mobile_bridge_2026_secure' \
  -d @/tmp/real_test.json
echo ""
echo "--- Check replies ---"
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT id, ticket_id, message, is_admin, created_at FROM ticket_replies WHERE ticket_id=2 ORDER BY id DESC LIMIT 5;"
