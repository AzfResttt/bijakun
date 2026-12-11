#!/bin/bash
# Bijakun - backup harian database (dipanggil systemd timer bijakun-backup.timer, 02:00 WIB)
# Hasil: /var/backups/bijakun/bijakun-YYYY-MM-DD-HHMM.sql.gz, disimpan 14 hari.
#
# Restore (HATI-HATI: menimpa isi database sekarang):
#   sudo bash -c 'gunzip -c /var/backups/bijakun/bijakun-<tanggal>.sql.gz | mysql bijakun'
set -euo pipefail
DIR=/var/backups/bijakun
KEEP_DAYS=14
mkdir -p "$DIR"
chmod 700 "$DIR"
FILE="$DIR/bijakun-$(date +%F-%H%M).sql.gz"
mysqldump --single-transaction --quick --routines --triggers --default-character-set=utf8mb4 bijakun | gzip -9 > "$FILE.tmp"
mv "$FILE.tmp" "$FILE"
chmod 600 "$FILE"
find "$DIR" -name 'bijakun-*.sql.gz' -mtime +"$KEEP_DAYS" -delete
echo "backup ok: $FILE ($(du -h "$FILE" | cut -f1))"
