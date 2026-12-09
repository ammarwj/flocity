FROM php:8.4-fpm

# Satu image, empat peran (app/queue/scheduler/fpm) via CONTAINER_ROLE, lihat
# docker-entrypoint.sh. Base `php:8.4-fpm`, bukan `php:8.4-cli` -- keputusan
# user 2026-12-09 (docs/deployment.md §4): API production containerized,
# image yang sama dengan dev. Image `-fpm` tetap menyertakan binary CLI
# `php`, jadi role dev (`app` = `php artisan serve`, `queue`, `scheduler`)
# tidak berubah perilakunya -- hanya role baru `fpm` (production) yang
# memakai SAPI FPM dari image yang sama. Satu image, satu `uploads.ini`,
# satu `gd`/WebP, dipakai keempat peran.

RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libpq-dev \
    libzip-dev \
    libwebp-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libfreetype6-dev \
    libmagickwand-dev \
    && rm -rf /var/lib/apt/lists/*

# gd dengan dukungan WebP eksplisit (--with-webp) — intervention/image butuh ini untuk konversi WebP.
RUN docker-php-ext-configure gd --with-webp --with-jpeg --with-freetype \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_pgsql \
        gd \
        zip \
        bcmath \
        pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && php -r 'var_dump(gd_info()["WebP Support"]);' | grep -q 'bool(true)'

# Batas upload PHP -- SATU berkas untuk dev dan production, dibakar ke
# image supaya keduanya memakai angka yang sama (CLAUDE.md "Development
# environment": port API dan CORS dev adalah satu-satunya perbedaan
# dev/production yang diizinkan; batas upload BUKAN perbedaan kedua).
# Lihat docker/php/uploads.ini untuk alasan lengkap dan docs/deployment.md §2.
COPY docker/php/uploads.ini /usr/local/etc/php/conf.d/99-flocity-uploads.ini

WORKDIR /var/www/html

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 8000
EXPOSE 9000

ENTRYPOINT ["docker-entrypoint.sh"]
