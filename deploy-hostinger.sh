#!/usr/bin/env bash
set -e

echo "Starting SocialHubPost Hostinger deployment..."

# Ensure writable runtime directories exist
mkdir -p storage/framework/cache/data \
         storage/framework/sessions \
         storage/framework/views \
         storage/app/public \
         storage/logs \
         bootstrap/cache

chmod -R 775 storage bootstrap/cache

# Put application briefly in maintenance mode (ignore if fresh install)
php artisan down --retry=60 || true

# Ensure key exists if not generated yet
if ! grep -q "^APP_KEY=base64:" .env 2>/dev/null; then
    php artisan key:generate --force
fi

# Clean broken/static public/storage directory if not a symlink, then link
if [ -d "public/storage" ] && [ ! -L "public/storage" ]; then
    rm -rf public/storage
fi
php artisan storage:link || echo "Symlink skipped; using Laravel /storage fallback route."

# Run database migrations
php artisan migrate --force

# Clear old caches and build fresh production caches
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Bring application back online
php artisan up || true

echo "Deployment complete!"

