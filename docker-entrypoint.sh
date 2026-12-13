#!/usr/bin/env sh
set -e

if [ ! -f .env ] && [ -f .env.example ]; then
    cp .env.example .env
fi

php artisan migrate --force || echo "Warning: database migration failed (database may not be ready yet)"

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
