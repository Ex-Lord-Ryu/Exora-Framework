#!/usr/bin/env bash
# A new project served by Apache, as on Laragon, XAMPP, or shared hosting:
# "php exora serve" does not read public/.htaccess, so it cannot find its faults.
#
#   bash scripts/e2e-apache.sh        (needs Docker)
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
work="$(mktemp -d)"
app="$work/app"
site="$work/site"
port="${PORT:-8766}"
name="exora-apache-$$"
image="${IMAGE:-php:8.3-apache}"

cleanup() {
    docker rm -f "$name" >/dev/null 2>&1 || true
    # Remove the link to the checkout first so deleting cannot follow it.
    if [ -d "$app/vendor/exora/exora" ]; then rm "$app/vendor/exora/exora" 2>/dev/null || true; fi
    if [ ! -e "$app/vendor/exora/exora" ]; then rm -rf "$work" 2>/dev/null || true; fi
}
trap cleanup EXIT

php "$root/exora" new "$app" --dev
(cd "$app" && composer install --no-interaction --no-progress --prefer-dist && php exora install --preset=auth --db=sqlite --no-interaction)

# A copy with real files: the container cannot follow the link to the checkout.
cp -rL "$app" "$site"

docker create --name "$name" -p "127.0.0.1:$port:80" "$image" bash -c '
    a2enmod -q rewrite
    sed -i "s#/var/www/html#/var/www/html/public#" /etc/apache2/sites-available/000-default.conf
    sed -i "/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/" /etc/apache2/apache2.conf
    chown -R www-data:www-data /var/www/html/storage
    exec apache2-foreground' >/dev/null
tar -C "$site" -cf - . | docker cp - "$name:/var/www/html"
docker start "$name" >/dev/null

for _ in $(seq 1 30); do curl -s -o /dev/null "http://127.0.0.1:$port/" && break; sleep 1; done

check() {
    local expected="$1" path="$2" status
    shift 2
    status="$(curl -s -o /dev/null -w '%{http_code}' "$@" "http://127.0.0.1:$port$path")"
    echo "GET $path -> $status"
    if [ "$status" != "$expected" ]; then docker logs "$name" | tail -20; exit 1; fi
}

check 200 /
check 200 /login
check 200 /register
check 200 /about
check 200 /api/health
check 200 /css/app.css
check 302 /dashboard
check 404 /tidak-ada
check 403 /.htaccess

# Apache with FastCGI drops this header unless .htaccess passes it on.
echo '<?php echo $_SERVER["HTTP_AUTHORIZATION"] ?? "missing";' >"$work/header.php"
docker cp "$work/header.php" "$name:/var/www/html/public/header.php" >/dev/null
[ "$(curl -s -H 'Authorization: Bearer e2e' "http://127.0.0.1:$port/header.php")" = "Bearer e2e" ]

echo "New project works behind Apache."
