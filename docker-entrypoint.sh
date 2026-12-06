#!/bin/bash
set -e

echo "Menjalankan migration database..."
php artisan migrate --force

echo "Menjalankan scheduler Laravel..."
php artisan schedule:work &

echo "Menjalankan Apache..."
exec apache2-foreground
