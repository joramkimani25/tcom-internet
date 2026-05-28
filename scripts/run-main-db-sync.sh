#!/usr/bin/env bash
set -euo pipefail

# Pulls remote main DB into a local backup DB.
# Modes:
# - full: full database snapshot
# - selective: only selected customers + related records
# Intended to run from cron on the VPS.

REMOTE_HOST="${REMOTE_DB_HOST:-100.42.182.120}"
REMOTE_PORT="${REMOTE_DB_PORT:-3306}"
REMOTE_USER="${REMOTE_DB_USER:-Joram}"
REMOTE_PASSWORD="${REMOTE_DB_PASSWORD:-}"
REMOTE_DB="${REMOTE_DB_NAME:-tonycomm}"

LOCAL_HOST="${LOCAL_DB_HOST:-127.0.0.1}"
LOCAL_PORT="${LOCAL_DB_PORT:-3306}"
LOCAL_USER="${LOCAL_DB_USER:-tcom}"
LOCAL_PASSWORD="${LOCAL_DB_PASSWORD:-}"
BACKUP_DB="${BACKUP_DB_NAME:-tonycomm_db}"

BACKUP_DIR="${BACKUP_DIR:-/var/backups/tonycomm-sync}"
LOG_FILE="${LOG_FILE:-/var/log/tonycomm-db-sync.log}"
LOCK_FILE="${LOCK_FILE:-/tmp/tonycomm-db-sync.lock}"
RETENTION_DAYS="${RETENTION_DAYS:-7}"
SYNC_MODE="${SYNC_MODE:-selective}"
CUSTOMER_IDS="${CUSTOMER_IDS:-}"

mkdir -p "$BACKUP_DIR"

exec 9>"$LOCK_FILE"
if ! flock -n 9; then
  echo "[$(date '+%F %T')] Another sync is already running. Exiting." >> "$LOG_FILE"
  exit 0
fi

if [[ -z "$REMOTE_PASSWORD" || -z "$LOCAL_PASSWORD" ]]; then
  echo "[$(date '+%F %T')] ERROR: REMOTE_DB_PASSWORD or LOCAL_DB_PASSWORD is empty." | tee -a "$LOG_FILE"
  exit 1
fi

STAMP="$(date '+%Y%m%d_%H%M%S')"
DUMP_FILE="$BACKUP_DIR/${REMOTE_DB}_${STAMP}.sql"
GZ_FILE="$DUMP_FILE.gz"

dump_table_data() {
  local table_name="$1"
  local where_clause="$2"

  local exists
  exists=$(mysql -N -s \
    -h "$REMOTE_HOST" \
    -P "$REMOTE_PORT" \
    -u "$REMOTE_USER" \
    -p"$REMOTE_PASSWORD" \
    -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${REMOTE_DB}' AND table_name='${table_name}';")

  if [[ "$exists" != "1" ]]; then
    echo "[$(date '+%F %T')] WARN: Skipping missing table ${table_name}" >&2
    return 0
  fi

  mysqldump \
    -h "$REMOTE_HOST" \
    -P "$REMOTE_PORT" \
    -u "$REMOTE_USER" \
    -p"$REMOTE_PASSWORD" \
    --no-tablespaces \
    --single-transaction \
    --quick \
    --skip-lock-tables \
    --default-character-set=utf8mb4 \
    --hex-blob \
    --no-create-info \
    --skip-triggers \
    "$REMOTE_DB" "$table_name" --where="$where_clause" >> "$DUMP_FILE"
}

sanitize_customer_ids() {
  # Keep only digits and commas; then normalize repeated commas.
  echo "$CUSTOMER_IDS" | tr -cd '0-9,' | sed 's/,,*/,/g' | sed 's/^,//;s/,$//'
}

{
  echo "[$(date '+%F %T')] START sync ${REMOTE_DB} -> ${BACKUP_DB} (mode=${SYNC_MODE})"

  if [[ "$SYNC_MODE" == "full" ]]; then
    mysqldump \
      -h "$REMOTE_HOST" \
      -P "$REMOTE_PORT" \
      -u "$REMOTE_USER" \
      -p"$REMOTE_PASSWORD" \
      --no-tablespaces \
      --single-transaction \
      --quick \
      --skip-lock-tables \
      --default-character-set=utf8mb4 \
      --hex-blob \
      "$REMOTE_DB" > "$DUMP_FILE"
  else
    IDS="$(sanitize_customer_ids)"
    if [[ -z "$IDS" ]]; then
      echo "[$(date '+%F %T')] ERROR: SYNC_MODE=selective but CUSTOMER_IDS is empty."
      exit 1
    fi

    IN_CLAUSE="($IDS)"

    # 1) Dump schema for all tables.
    mysqldump \
      -h "$REMOTE_HOST" \
      -P "$REMOTE_PORT" \
      -u "$REMOTE_USER" \
      -p"$REMOTE_PASSWORD" \
      --no-tablespaces \
      --single-transaction \
      --quick \
      --skip-lock-tables \
      --default-character-set=utf8mb4 \
      --hex-blob \
      --no-data \
      "$REMOTE_DB" > "$DUMP_FILE"

    # 2) Dump filtered data for selected customers and related records.
    dump_table_data "customers" "id IN $IN_CLAUSE"
    dump_table_data "services" "customer_id IN $IN_CLAUSE"
    dump_table_data "invoices" "services_id IN (SELECT id FROM services WHERE customer_id IN $IN_CLAUSE)"
    dump_table_data "invoice_details" "invoice_id IN (SELECT i.id FROM invoices i JOIN services s ON s.id = i.services_id WHERE s.customer_id IN $IN_CLAUSE)"
    dump_table_data "payments" "customer_id IN $IN_CLAUSE OR invoice_id IN (SELECT i.id FROM invoices i JOIN services s ON s.id = i.services_id WHERE s.customer_id IN $IN_CLAUSE)"
    dump_table_data "service_change_logs" "service_id IN (SELECT id FROM services WHERE customer_id IN $IN_CLAUSE)"
    dump_table_data "service_bill_date_changes" "service_id IN (SELECT id FROM services WHERE customer_id IN $IN_CLAUSE)"
    dump_table_data "balances" "(balanceable_type = 'App\\\\Models\\\\Customer' AND balanceable_id IN $IN_CLAUSE)"

    # Reference tables useful for interpreting selected records.
    dump_table_data "plans" "1=1"
    dump_table_data "routers" "1=1"
    dump_table_data "users" "1=1"
  fi

  mysql \
    -h "$LOCAL_HOST" \
    -P "$LOCAL_PORT" \
    -u "$LOCAL_USER" \
    -p"$LOCAL_PASSWORD" \
      -e "DROP DATABASE IF EXISTS ${BACKUP_DB}; CREATE DATABASE ${BACKUP_DB} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

  mysql \
    -h "$LOCAL_HOST" \
    -P "$LOCAL_PORT" \
    -u "$LOCAL_USER" \
    -p"$LOCAL_PASSWORD" \
    "$BACKUP_DB" < "$DUMP_FILE"

  gzip -f "$DUMP_FILE"

  find "$BACKUP_DIR" -type f -name "${REMOTE_DB}_*.sql.gz" -mtime +"$RETENTION_DAYS" -delete

  TABLE_COUNT=$(mysql -N -s -h "$LOCAL_HOST" -P "$LOCAL_PORT" -u "$LOCAL_USER" -p"$LOCAL_PASSWORD" -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='${BACKUP_DB}';")
  CUSTOMER_COUNT=$(mysql -N -s -h "$LOCAL_HOST" -P "$LOCAL_PORT" -u "$LOCAL_USER" -p"$LOCAL_PASSWORD" -e "SELECT COUNT(*) FROM ${BACKUP_DB}.customers;")
  echo "[$(date '+%F %T')] DONE sync. Backup file: $GZ_FILE, tables: $TABLE_COUNT, customers: $CUSTOMER_COUNT"
} >> "$LOG_FILE" 2>&1
