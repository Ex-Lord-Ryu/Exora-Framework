#!/usr/bin/env bash
# Create a project from nothing with this checkout, install it, and use it.
#
#   PRESET=auth|web|api  DB=sqlite|mysql|pgsql  bash scripts/e2e-new-project.sh
#
# Without them, "php exora install" runs as after "composer create-project".
# For mysql and pgsql set DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME, and
# DB_PASSWORD; the database must be empty.
# REDIS=1 keeps the cache, sessions, and queue in Redis (REDIS_HOST, REDIS_PORT).
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
work="$(mktemp -d)"
app="$work/app"
port="${PORT:-8765}"
preset="${PRESET:-auth}"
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

if [ -z "${PRESET:-}${DB:-}" ]; then
    composer run-script post-create-project-cmd --no-interaction
else
    php exora install "--preset=$preset" "--db=${DB:-sqlite}" --no-interaction
fi

php exora doctor

# The example tests that ship with a new project.
php vendor/bin/phpunit

# What make:crud writes must pass its own tests, with every field type.
public=""
if [ "$preset" != "auth" ]; then public="--public"; fi
# Everything out and back in, with the sample data.
php exora migrate:fresh --seed
php exora migrate:refresh --seed
php exora ai:table
php exora migrate --seed
php exora db:table ai_messages

php exora make:crud Gadget name:string note:text? stock:integer price:decimal? live:boolean \
    made:date? seen:datetime? contact:email? $public
php exora migrate
php vendor/bin/phpunit

# Administrator pages: choices, a relation, and a model that is already there.
if [ "$preset" = "auth" ]; then
    php exora make:admin Dealer name:string state:choice:open,closed owner:belongs:User fee:money:USD photo:image? permit:file website:url? phone:phone?
    php exora make:admin Gadget
    php exora migrate
    # The search box of a "belongs" list asks the generated page.
    cat > tests/Feature/ChoicesSearchTest.php <<'PHP'
<?php

namespace Tests\Feature;

use Tests\TestCase;

class ChoicesSearchTest extends TestCase
{
    public function test_an_administrator_searches_the_owners(): void
    {
        $this->get('/register');
        $this->post('/register', ['name' => 'Zed Owner', 'email' => 'zed@example.test', 'password' => 'secret123!', 'password_confirmation' => 'secret123!']);
        $this->assertSame(403, $this->get('/admin/dealers/options/owner_id?q=zed')->getStatusCode());
        \Exora\Database\DB::table('users')->update(['role' => 'admin']);

        $found = (string) $this->get('/admin/dealers/options/owner_id?q=zed')->getBody();
        $this->assertStringContainsString('Zed Owner', $found);
        $this->assertStringNotContainsString('zed@example.test', $found);
        $this->assertSame(404, $this->get('/admin/dealers/options/password')->getStatusCode());
    }
}
PHP
    php vendor/bin/phpunit
fi

# A job that runs too long is stopped, with or without pcntl.
mkdir -p app/Jobs
cat > app/Jobs/SlowJob.php <<'PHP'
<?php

namespace App\Jobs;

use Exora\Queue\Job;

class SlowJob extends Job
{
    public int $timeout = 2;

    public function handle(): void
    {
        sleep(8);
        file_put_contents(base_path('storage/slow-job-finished'), 'yes');
    }
}
PHP
php exora tinker --execute="dispatch(new \\App\\Jobs\\SlowJob())"
QUEUE_CONNECTION=database php exora queue:work --once
sleep 8
test ! -f storage/slow-job-finished
# Field names the generator does not know are left for a person to translate.
[ ! -f lang/en.php ] || php exora lang:check en
php exora route:list

php exora db:backup --keep=3 || [ "${DB:-sqlite}" != "sqlite" ]
php exora tinker --execute="now()->translate()"

# Before the closure below, which cannot be cached.
php exora route:cache
test -f bootstrap/cache/routes.php
php vendor/bin/phpunit
php exora route:clear

printf "\n\$router->post('/api/e2e', fn (): array => ['ok' => true]);\n" >> routes/api.php

if [ -n "${REDIS:-}" ]; then
    sed -i -e 's/^CACHE_DRIVER=.*/CACHE_DRIVER=redis/' -e 's/^QUEUE_CONNECTION=.*/QUEUE_CONNECTION=redis/' \
        -e 's/^SESSION_DRIVER=.*/SESSION_DRIVER=redis/' .env
    printf '\nREDIS_HOST=%s\nREDIS_PORT=%s\nREDIS_PREFIX=exora-e2e-%s:\n' "${REDIS_HOST:-127.0.0.1}" "${REDIS_PORT:-6379}" "$RANDOM" >> .env
    php exora doctor
    php exora queue:work --once
    # Two processes: what one stores the other must find.
    php exora tinker --execute="cache()->put('e2e', 'from-redis')"
    php exora tinker --execute="cache()->get('e2e')" | grep from-redis
fi

php -S "127.0.0.1:$port" -t public >"$work/server.log" 2>&1 &
server=$!
sleep 2

# check <status> <method> <path> [curl options]
check() {
    local expected="$1" method="$2" path="$3" status
    shift 3
    status="$(curl -s -o "$work/body" -w '%{http_code}' -b "$work/cookies" -c "$work/cookies" -X "$method" "$@" "http://127.0.0.1:$port$path")"
    echo "$method $path -> $status"
    if [ "$status" != "$expected" ]; then
        cat "$work/body" "$work/server.log" storage/logs/* 2>/dev/null || true
        exit 1
    fi
}

check 200 GET /
check 200 GET /api/health
check 200 POST /api/e2e
check 404 GET /tidak-ada

if [ "$preset" != "api" ]; then
    check 200 GET /about
    check 200 GET /css/app.css
fi

if [ "$preset" = "auth" ]; then
    check 302 GET /dashboard
    check 200 GET /forgot-password
    check 200 GET /register
    token="$(sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' "$work/body" | head -n 1)"
    check 302 POST /register --data-urlencode "_token=$token" --data-urlencode "name=Uji" \
        --data-urlencode "email=uji-$RANDOM@example.com" --data-urlencode "password=rahasia123" \
        --data-urlencode "password_confirmation=rahasia123"
    check 200 GET /dashboard
    check 200 GET /profile
else
    check 404 GET /login
fi

# Headers, CORS, and maintenance mode on a real server.
curl -s -D "$work/headers" -o /dev/null "http://127.0.0.1:$port/"
grep -qi "^X-Content-Type-Options: nosniff" "$work/headers"
curl -s -D "$work/headers" -o /dev/null -H "Origin: https://other.test" "http://127.0.0.1:$port/api/health"
if grep -qi "^Access-Control-Allow-Origin" "$work/headers"; then echo "CORS is open"; exit 1; fi

php exora down --secret=e2e-secret-pass
check 503 GET /
check 302 GET /e2e-secret-pass
check 200 GET /
php exora up
check 200 GET /

echo "New project works ($preset, ${DB:-sqlite})."
