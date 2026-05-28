#!/bin/bash
# Run this ON the database server (100.42.182.120) — not from the VPS.
# MySQL root with no password works as root@localhost only.
#
#   ssh <your-user>@100.42.182.120
#   bash grant-loyalty-on-db-server.sh
#
# Or interactively:
#   mysql -u root
#   (paste the SQL below)

set -e

mysql -u root <<'SQL'
GRANT UPDATE ON tonycomm.services TO 'Joram'@'78.159.111.191';
GRANT INSERT ON tonycomm.service_bill_date_changes TO 'Joram'@'78.159.111.191';
FLUSH PRIVILEGES;
SHOW GRANTS FOR 'Joram'@'78.159.111.191';
SQL

echo ""
echo "Done. From VPS you can verify with: node scripts/check-grants-via-vps.js"
