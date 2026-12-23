#!/usr/bin/env bash
# Create a project from nothing with this checkout, then call "/" and a POST API.
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
work="$(mktemp -d)"
app="$work/app"
port="${PORT:-8765}"
server=""

cleanup() {
    if [ -n "$server" ]; then kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi
    # Remove the link to the checkout first so deleting cannot follow it.
    if [ -d "$app/vendor/exora/exora" ]; then
        rm "$app/vendor/exora/exora" 2>/dev/null || cmd //c rmdir "$(cygpath -w "$app/vendor/exora/exora")" 2>/dev/null || true
    fi
    if [ ! -e "$app/vendor/exora/exora" ]; then rm -rf "$work"; else echo "Left in place: $work"; fi
}
trap cleanup EXIT

php "$root/exora" new "$app" --dev
cd "$app"
composer install --no-interaction --no-progress --prefer-dist
php exora migrate
php exora route:list
test -f public/css/app.css

printf "\n\$router->post('/api/e2e', fn (): array => ['ok' => true]);\n" >> routes/api.php

php -S "127.0.0.1:$port" -t public >"$work/server.log" 2>&1 &
server=$!
sleep 2

check() {
    local expected="$1" method="$2" path="$3" status
    status="$(curl -s -o "$work/body" -w '%{http_code}' -X "$method" "http://127.0.0.1:$port$path")"
    echo "$method $path -> $status"
    if [ "$status" != "$expected" ]; then
        cat "$work/body" "$work/server.log" storage/logs/* 2>/dev/null || true
        exit 1
    fi
}

check 200 GET /
check 200 GET /about
check 200 GET /css/app.css
check 404 GET /tidak-ada
check 200 GET /login
check 200 GET /register
check 200 GET /forgot-password
check 302 GET /dashboard
check 302 GET /profile
check 200 GET /api/health
check 200 POST /api/e2e
echo "New project works."
