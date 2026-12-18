#!/bin/sh
set -eu
cd "$(dirname "$0")"
exec php artisan queue:work --queue=default --tries=1 --timeout=172800 --sleep=2
