#!/bin/bash
mysql -u tcom -p'Tcom@2026!' tcom_app -e "UPDATE support_tickets SET status='open' WHERE id=2;"
mysql -u tcom -p'Tcom@2026!' tcom_app -e "DELETE FROM ticket_replies WHERE id IN (3,4,5);"
echo "Reset done"
