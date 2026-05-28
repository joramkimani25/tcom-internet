#!/bin/bash
cat > /tmp/status_test.json << 'EOF'
{"admin_ticket_id":3485,"new_status":"resolved","changed_by":"Admin John"}
EOF
curl -s -X POST http://localhost:3500/api/tickets/webhook/status \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: tcom_mobile_bridge_2026_secure' \
  -d @/tmp/status_test.json
echo ""
echo "--- Check ticket status ---"
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT id, subject, status FROM support_tickets WHERE id=2;"
echo "--- Check latest replies ---"
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT id, sender, sender_name, content FROM ticket_replies WHERE ticket_id=2 ORDER BY id DESC LIMIT 3;"
