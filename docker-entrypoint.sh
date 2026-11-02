#!/bin/sh
set -eu

PORT="${PORT:-3000}"
export AI_SERVICE_URL="${AI_SERVICE_URL:-http://127.0.0.1:5000}"

sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s#<VirtualHost \*:[0-9]+>#<VirtualHost *:${PORT}>#" /etc/apache2/sites-available/000-default.conf

# Start the AI process independently so PHP remains available while model weights initialize.
python3 /var/www/html/ai_service/yolo_service.py >/var/log/fixmycity-ai.log 2>&1 &
AI_PID=$!

ready=0
i=0
while [ "$i" -lt 30 ]; do
  if php /var/www/html/database/migrate.php; then
    ready=1
    break
  fi
  i=$((i + 1))
  sleep 2
done

if [ "$ready" -ne 1 ]; then
  echo "FixMyCity database was not ready after retries" >&2
  kill "$AI_PID" 2>/dev/null || true
  exit 1
fi

exec "$@"
