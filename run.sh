#!/usr/bin/env bash
#
# Start PowerGarage on the local machine.
# Usage: ./run.sh          (defaults to http://127.0.0.1:8090)
#        PG_PORT=8099 ./run.sh
#
set -euo pipefail

cd "$(dirname "$0")"

HOST="${PG_SERVER_HOST:-127.0.0.1}"
PORT="${PG_PORT:-8090}"

if ! command -v php >/dev/null 2>&1; then
    echo "PHP is not installed or not on PATH." >&2
    exit 1
fi

echo "PowerGarage is starting..."
echo "Workshop:       http://${HOST}:${PORT}"
echo "Administration: http://${HOST}:${PORT}/admin/"
echo "Press Ctrl+C to stop the server."
echo

exec php \
    -d opcache.enable=0 \
    -d opcache.enable_cli=0 \
    -d opcache.revalidate_freq=0 \
    -d upload_max_filesize=8M \
    -d post_max_size=12M \
    -d memory_limit=512M \
    -S "${HOST}:${PORT}" \
    -t public
