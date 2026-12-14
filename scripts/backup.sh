#!/usr/bin/env bash
# Cadangan harian: dump database + folder penyimpanan privat (foto kunjungan). Jalankan lewat cron, mis. 02.30:
#   30 2 * * * /var/www/rusli/scripts/backup.sh >> /var/log/rusli-backup.log 2>&1
# Salin hasilnya ke luar server (rclone/rsync/S3); cadangan di server yang sama bukan cadangan.
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/rusli}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/rusli}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"

set -a; . "$APP_DIR/.env"; set +a
mkdir -p "$BACKUP_DIR"
umask 077

# Kata sandi lewat file opsi sementara agar tidak tampil di daftar proses.
CNF="$(mktemp)"; trap 'rm -f "$CNF"' EXIT
printf '[client]\nuser=%s\npassword=%s\nhost=%s\nport=%s\n' "$DB_USERNAME" "$DB_PASSWORD" "${DB_HOST:-127.0.0.1}" "${DB_PORT:-3306}" > "$CNF"

mysqldump --defaults-extra-file="$CNF" --single-transaction --quick --routines "$DB_DATABASE" | gzip > "$BACKUP_DIR/db-$STAMP.sql.gz"
tar -czf "$BACKUP_DIR/files-$STAMP.tar.gz" -C "$APP_DIR/storage/app" private 2>/dev/null || true   # foto kunjungan + dokumen customer

find "$BACKUP_DIR" -type f \( -name 'db-*.sql.gz' -o -name 'files-*.tar.gz' \) -mtime +"$KEEP_DAYS" -delete
echo "[$(date -Is)] backup selesai: db-$STAMP.sql.gz"
