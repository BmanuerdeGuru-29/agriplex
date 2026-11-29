#!/bin/bash
# Nightly backup of the Agriplex database and uploaded photos.
#
#   deploy/backup.sh
#
# Writes BACKUP_DIR/agriplex-YYYY-MM-DD-HHMM.sql.gz and ...-files.tar.gz, keeps
# the last KEEP_DAYS days, and, if RCLONE_REMOTE is set (e.g. "b2:agriplex-
# backups"), copies them off the server with rclone. Keep at least one copy
# off the server: a backup on the same disk does not survive losing the server.
#
# Restore:
#   gunzip -c agriplex-...sql.gz | mysql -u root agriplex
#   tar -xzf agriplex-...-files.tar.gz -C /var/www/agriplex
#
# Reads the database settings from the environment (AGRIPLEX_DB_*), as set in
# /etc/agriplex/agriplex.env.
set -euo pipefail

APP="${APP:-$(cd "$(dirname "$0")/.." && pwd)}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/agriplex}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%F-%H%M)"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

# Password via a temporary option file, so it never appears in the process list.
CNF="$(mktemp)"
trap 'rm -f "$CNF"' EXIT
printf '[client]\nuser=%s\npassword=%s\nhost=%s\n' "${AGRIPLEX_DB_USER:-agriplex}" "${AGRIPLEX_DB_PASS:-}" "${AGRIPLEX_DB_HOST:-127.0.0.1}" > "$CNF"

mysqldump --defaults-extra-file="$CNF" --single-transaction --routines --no-tablespaces "${AGRIPLEX_DB_NAME:-agriplex}" \
    | gzip -9 > "$BACKUP_DIR/agriplex-$STAMP.sql.gz"
tar -czf "$BACKUP_DIR/agriplex-$STAMP-files.tar.gz" -C "$APP" \
    --exclude='storage/logs' --exclude='storage/doctor' public/uploads storage

find "$BACKUP_DIR" -name 'agriplex-*' -mtime +"$KEEP_DAYS" -delete

if [ -n "${RCLONE_REMOTE:-}" ]; then
    rclone copy "$BACKUP_DIR" "$RCLONE_REMOTE" --include "agriplex-$STAMP*"
fi
echo "$(date '+%F %T') backup done: $(du -sh "$BACKUP_DIR/agriplex-$STAMP.sql.gz" | cut -f1) database, $(du -sh "$BACKUP_DIR/agriplex-$STAMP-files.tar.gz" | cut -f1) files"
