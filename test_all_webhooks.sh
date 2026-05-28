#!/bin/bash
cat > /tmp/status_test.json << 'EOF'
{"admin_ticket_id":3485,"status":"resolved"}
EOF
echo "--- Test status webhook ---"
curl -s -X POST http://localhost:3500/api/tickets/webhook/status \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: tcom_mobile_bridge_2026_secure' \
  -d @/tmp/status_test.json
echo ""

cat > /tmp/assign_test.json << 'EOF'
{"admin_ticket_id":3485,"assigned_to":"Tech Team","message":"Your ticket has been assigned to Tech Team"}
EOF
echo "--- Test assigned webhook ---"
curl -s -X POST http://localhost:3500/api/tickets/webhook/assigned \
  -H 'Content-Type: application/json' \
  -H 'X-API-Key: tcom_mobile_bridge_2026_secure' \
  -d @/tmp/assign_test.json
echo ""

echo "--- Check ticket ---"
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT id, subject, status FROM support_tickets WHERE id=2;"
echo "--- Check replies ---"
mysql -u tcom -p'Tcom@2026!' tcom_app -e "SELECT id, sender, sender_name, LEFT(content,80) as content FROM ticket_replies WHERE ticket_id=2 ORDER BY id;"
