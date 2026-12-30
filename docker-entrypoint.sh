#!/bin/sh
set -eu
PORT="${PORT:-3000}"
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s#<VirtualHost \*:[0-9]+>#<VirtualHost *:${PORT}>#" /etc/apache2/sites-available/000-default.conf
(
  attempt=0
  while [ "$attempt" -lt 30 ]; do
    if php /var/www/html/database/migrate.php; then exit 0; fi
    attempt=$((attempt + 1)); sleep 2
  done
  echo "FixMyCity database initialization did not complete after retries" >&2
  exit 1
) >/var/log/fixmycity-migrate.log 2>&1 &
exec "$@"
