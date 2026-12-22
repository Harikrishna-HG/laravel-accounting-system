#!/bin/sh
# PostgreSQL backups for the accounting database, run in the "backup" service.
#
#   backup.sh        every day at BACKUP_TIME_UTC: dump, then delete dumps
#                    older than BACKUP_KEEP_DAYS (the service's normal job)
#   backup.sh now    dump once and exit, e.g. before an update:
#                    docker compose exec backup sh /usr/local/bin/backup.sh now
#
# Connection details come from PGHOST, PGDATABASE, PGUSER and PGPASSWORD.
set -eu

BACKUP_TIME_UTC="${BACKUP_TIME_UTC:-18:15}"   # 18:15 UTC is midnight in Nepal
BACKUP_KEEP_DAYS="${BACKUP_KEEP_DAYS:-30}"
DIR=/backups

log() {
    echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) $*"
}

dump() {
    stamp=$(date -u +%Y%m%dT%H%M%SZ)
    partial="$DIR/.accounting-$stamp.dump.partial"
    final="$DIR/accounting-$stamp.dump"

    # Written under a temporary name first, so an interrupted dump is never
    # mistaken for a good one.
    if ! pg_dump --format=custom --file="$partial"; then
        rm -f "$partial"
        log "BACKUP FAILED: pg_dump exited with an error" >&2
        return 1
    fi

    mv "$partial" "$final"
    log "backup written: $final ($(du -h "$final" | cut -f1))"
}

prune() {
    find "$DIR" -maxdepth 1 -name 'accounting-*.dump' -mtime +"$BACKUP_KEEP_DAYS" \
        -exec sh -c 'echo "removing old backup: $1"; rm -f "$1"' _ {} \;
}

seconds_until_next_run() {
    now=$(date -u +%s)
    next=$(date -u -d "today $BACKUP_TIME_UTC" +%s)
    if [ "$next" -le "$now" ]; then
        next=$(date -u -d "tomorrow $BACKUP_TIME_UTC" +%s)
    fi
    echo $((next - now))
}

mkdir -p "$DIR"

if [ "${1:-}" = "now" ]; then
    dump
    exit
fi

log "daily backups at $BACKUP_TIME_UTC UTC into $DIR, keeping $BACKUP_KEEP_DAYS days"
while true; do
    sleep "$(seconds_until_next_run)"
    dump || true    # already logged; try again tomorrow rather than exit
    prune
done
