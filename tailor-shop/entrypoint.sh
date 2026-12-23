#!/usr/bin/sh
set -e

for attempt in $(seq 1 30); do
    if php database/migrate.php >/tmp/tailor-migrate.log 2>&1; then
        cat /tmp/tailor-migrate.log
        break
    fi
    if [ "$attempt" -eq 30 ]; then
        cat /tmp/tailor-migrate.log >&2
        exit 1
    fi
    sleep 2
done

exec apache2-foreground
