#!/bin/sh
# Start from any directory; Ctrl+C stops the local loop. No credentials in this script.
set -u
if !  /opt/homebrew/opt/php@8.4/bin/php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'; then
  echo "PHP 8.2 o superior es necesario. Comprueba php -v." >&2
  exit 1
fi
project_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
trap 'exit 0' INT TERM
while :; do
   /opt/homebrew/opt/php@8.4/bin/php "$project_dir/favorago-private/worker.php"
  sleep 60 &
  wait $!
done
