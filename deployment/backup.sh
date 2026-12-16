#!/usr/bin/env bash
set -euo pipefail
umask 077
: "${WEDDING_DB:?Set WEDDING_DB to the database path}"
: "${WEDDING_BACKUP_DIR:?Set WEDDING_BACKUP_DIR outside the web root}"
mkdir -p "$WEDDING_BACKUP_DIR"
target="$WEDDING_BACKUP_DIR/wedding-$(date -u +%Y%m%dT%H%M%SZ).sqlite"
test -f "$WEDDING_DB"
sqlite3 "$WEDDING_DB" ".backup '$target'"
test "$(sqlite3 "$target" 'PRAGMA integrity_check;')" = ok
printf 'Backup verified: %s\n' "$target"
