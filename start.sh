#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")"

cp -n .env.example .env
touch database/database.sqlite

if [ ! -f vendor/autoload.php ]; then
    docker run --rm \
        -u "$(id -u):$(id -g)" \
        -v "$(pwd):/var/www/html" \
        -w /var/www/html \
        composer:2 composer install --no-interaction --prefer-dist --ignore-platform-reqs
fi

docker compose up --build --remove-orphans -d
docker compose exec -T app composer install --no-interaction
if ! grep -qE '^APP_KEY=base64:' .env; then
    docker compose exec -T app php artisan key:generate --force
fi
docker compose exec -T app php artisan migrate --force
