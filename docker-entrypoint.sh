#!/bin/sh
set -e

# Ensure all required directories exist
mkdir -p bootstrap/cache
mkdir -p storage/framework/{cache,sessions,views} storage/logs storage/app/public
chmod -R 777 bootstrap/cache storage

# Install/update dependencies if vendor doesn't exist or composer.json changed
if [ ! -d "vendor" ] || [ "composer.json" -nt "vendor/autoload.php" ]; then
    echo "Installing PHP dependencies..."
    composer install --optimize-autoloader --no-interaction
fi

# Copy .env if not exists
if [ ! -f ".env" ]; then
    cp .env.example .env
    php artisan key:generate --no-interaction
fi

# Run the application
exec php artisan serve --host=0.0.0.0 --port=8000
