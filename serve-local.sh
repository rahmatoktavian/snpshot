#!/bin/sh
set -eu
cd "$(dirname "$0")"
router="$PWD/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"
cd public

exec php -d upload_max_filesize=10G -d post_max_size=21G -d memory_limit=512M \
    -d max_execution_time=600 -S "127.0.0.1:${SNPSHOT_PORT:-8000}" "$router"
