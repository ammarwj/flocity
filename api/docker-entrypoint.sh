#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

# Dependencies ter-install sekali di image build; re-check kalau volume mount menimpa vendor/.
if [ ! -d vendor ]; then
    composer install --no-interaction --prefer-dist
fi

if [ ! -f .env ]; then
    echo "api/.env tidak ada. Copy dari api/.env.example dulu." >&2
    exit 1
fi

if ! grep -q '^APP_KEY=base64' .env 2>/dev/null; then
    php artisan key:generate --ansi
fi

case "${CONTAINER_ROLE:-app}" in
    app)
        php artisan migrate --force
        exec php artisan serve --host=0.0.0.0 --port=8000
        ;;
    queue)
        exec php artisan queue:work --tries=3 --max-time=3600
        ;;
    scheduler)
        # Loop 60 detik; cron tidak tersedia simpel di container, ini padanannya untuk Laravel scheduler.
        while true; do
            php artisan schedule:run --verbose --no-interaction
            sleep 60
        done
        ;;
    fpm)
        # Role production (keputusan user 2026-12-09, docs/deployment.md §4).
        # nginx di HOST (bukan di container) bicara ke sini lewat TCP, bukan
        # unix socket -- nginx host dan container ini beda filesystem
        # namespace, unix socket butuh volume share tambahan yang tidak
        # perlu. Image resmi `php:8.4-fpm` default `listen = 9000` (TCP),
        # tidak ditimpa di sini. `migrate --force` TIDAK dijalankan otomatis
        # di role ini -- deploy production menjalankannya sebagai langkah
        # terpisah dan terlihat (docs/deployment.md §6), bukan efek samping
        # start container yang bisa mengunci tabel besar tanpa peringatan.
        exec php-fpm -F
        ;;
    *)
        echo "CONTAINER_ROLE tidak dikenal: ${CONTAINER_ROLE:-}" >&2
        exit 1
        ;;
esac
