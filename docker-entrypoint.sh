#!/bin/sh
set -eu

PORT="${PORT:-3000}"
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s#<VirtualHost \*:[0-9]+>#<VirtualHost *:${PORT}>#" /etc/apache2/sites-available/000-default.conf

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
  exit 1
fi

exec "$@"
