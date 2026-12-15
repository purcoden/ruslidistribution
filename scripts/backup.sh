#!/usr/bin/env bash
# Daily backup: database dump + private and public storage folders (documents, product photos). Run from cron, e.g. at 2:30 am:
#   30 2 * * * /var/www/rusli/scripts/backup.sh >> /var/log/rusli-backup.log 2>&1
# Copy the output off the server (rclone/rsync/S3); a backup on the same server isn't a backup.
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/rusli}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/rusli}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"

set -a; . "$APP_DIR/.env"; set +a
mkdir -p "$BACKUP_DIR"
umask 077

# Pass the password via a temporary options file so it doesn't show in the process list.
CNF="$(mktemp)"; trap 'rm -f "$CNF"' EXIT
printf '[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n' "$DB_USERNAME" "$DB_PASSWORD" "${DB_HOST:-127.0.0.1}" "${DB_PORT:-3306}" > "$CNF"

mysqldump --defaults-extra-file="$CNF" --single-transaction --quick --routines "$DB_DATABASE" | gzip > "$BACKUP_DIR/db-$STAMP.sql.gz"
tar -czf "$BACKUP_DIR/files-$STAMP.tar.gz" -C "$APP_DIR/storage/app" private public 2>/dev/null || true

find "$BACKUP_DIR" -type f \( -name 'db-*.sql.gz' -o -name 'files-*.tar.gz' \) -mtime +"$KEEP_DAYS" -delete
echo "[$(date -Is)] backup complete: db-$STAMP.sql.gz"
