FROM php:8.4-cli

# Satu image, tiga peran (app/queue/scheduler) via CONTAINER_ROLE, lihat docker-entrypoint.sh.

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

WORKDIR /var/www/html

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["docker-entrypoint.sh"]
