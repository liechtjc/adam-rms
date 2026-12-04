#!/bin/bash
# Usage: backup.sh daemon   run every night (default)
#        backup.sh run      make one backup now
#        backup.sh summary  email the history of the last 7 days
set -uo pipefail
umask 077

DIR=${BACKUP_DIR:-/backups}
HISTORY=$DIR/history.log
KEEP=${BACKUP_KEEP_LOCAL:-7}
AT=${BACKUP_TIME:-02:30}

log() { echo "$(date '+%F %T %Z') $*"; }

notify() { # subject, body
  printf '%s\n' "$2" | /usr/local/bin/mail.py "$1" || log "WARNING: could not send email"
}

missing_settings() {
  local name missing=""
  for name in DB_HOSTNAME DB_DATABASE DB_USERNAME DB_PASSWORD BACKUP_AGE_PUBLIC_KEY \
    BACKUP_S3_ACCESS_KEY BACKUP_S3_SECRET_KEY BACKUP_S3_BUCKET BACKUP_S3_REGION BACKUP_S3_ENDPOINT; do
    [ -n "${!name:-}" ] || missing="$missing $name"
  done
  echo "$missing"
}

upload() { # file, object name. The key may only upload, so rclone must not read or list the bucket
  RCLONE_CONFIG_BK_TYPE=s3 \
  RCLONE_CONFIG_BK_PROVIDER="${BACKUP_S3_PROVIDER:-Wasabi}" \
  RCLONE_CONFIG_BK_ACCESS_KEY_ID="$BACKUP_S3_ACCESS_KEY" \
  RCLONE_CONFIG_BK_SECRET_ACCESS_KEY="$BACKUP_S3_SECRET_KEY" \
  RCLONE_CONFIG_BK_REGION="$BACKUP_S3_REGION" \
  RCLONE_CONFIG_BK_ENDPOINT="$BACKUP_S3_ENDPOINT" \
  rclone copyto "$1" "BK:$BACKUP_S3_BUCKET/$2" --config /dev/null \
    --s3-no-check-bucket --s3-no-head --no-check-dest --retries 3 2>&1
}

# Dumps, compresses and encrypts in one pipeline, so the database never touches the disk unencrypted
make_backup() {
  local missing name file output
  missing=$(missing_settings)
  [ -z "$missing" ] || { echo "Missing settings:$missing"; return 1; }
  mkdir -p "$DIR"
  name="adamrms-$(date -u +%Y%m%d-%H%M%S).sql.gz.age"
  file="$DIR/$name"
  if ! output=$( { MYSQL_PWD="$DB_PASSWORD" mysqldump -h "$DB_HOSTNAME" -P "${DB_PORT:-3306}" -u "$DB_USERNAME" \
      --lock-tables --set-gtid-purged=OFF --no-tablespaces --triggers --hex-blob \
      --default-character-set=utf8mb4 "$DB_DATABASE" | gzip | age -r "$BACKUP_AGE_PUBLIC_KEY" -o "$file.part"; } 2>&1 ); then
    rm -f "$file.part"
    echo "Dump or encryption failed: $output"
    return 1
  fi
  mv "$file.part" "$file"
  # Keep the newest local copies, even if the upload below fails
  ls -1 "$DIR"/adamrms-*.sql.gz.age | sort -r | tail -n +$((KEEP + 1)) | xargs -r rm -f
  if ! output=$(upload "$file" "$(date -u +%Y/%m)/$name"); then
    echo "Upload failed (local copy kept: $name): $output"
    return 1
  fi
  echo "$name $(stat -c %s "$file") bytes"
}

run() {
  local result
  mkdir -p "$DIR"
  if result=$(make_backup); then
    log "OK $result" | tee -a "$HISTORY"
  else
    log "FAILED $result" | tee -a "$HISTORY"
    notify "AdamRMS backup FAILED" "$result"
    return 1
  fi
}

summary() {
  local since lines
  since=$(date -d '7 days ago' +%F)
  lines=$(awk -v since="$since" '$1 >= since' "$HISTORY" 2>/dev/null)
  notify "AdamRMS backup weekly summary: $(grep -c ' OK ' <<<"$lines") OK, $(grep -c ' FAILED ' <<<"$lines") failed" \
    "${lines:-No backup ran in the last 7 days.}"
}

daemon() {
  local today missing
  mkdir -p "$DIR"
  log "Backup service started, runs daily after $AT ($(date +%Z))"
  missing=$(missing_settings)
  [ -z "$missing" ] || log "WARNING: backups will fail until these are set:$missing"
  while true; do
    today=$(date +%F)
    # "After the set time and not yet done today" also copes with restarts and clock changes
    if [[ ! "$(date +%H:%M)" < "$AT" ]] && [ "$(cat "$DIR/last-run" 2>/dev/null)" != "$today" ]; then
      echo "$today" > "$DIR/last-run"
      run
      [ "$(date +%u)" != 1 ] || summary
    fi
    sleep 60
  done
}

case "${1:-daemon}" in
  daemon) daemon ;;
  run) run ;;
  summary) summary ;;
  *) echo "Unknown command: $1"; exit 2 ;;
esac
