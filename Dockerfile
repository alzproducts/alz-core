# intentional: PHP patch pinned as the floor for CVE-2024-8928 / CVE-2026-150690 / CVE-2026-150739 — bump on each PHP security release
# A Dockerfile because Railpack cannot build Swoole.
FROM serversideup/php:8.5.14-cli AS extensions

USER root

RUN apt-get update && apt-get install -y --no-install-recommends \
    build-essential \
    autoconf \
    libc-dev \
    pkg-config \
    libssl-dev \
    libcurl4-openssl-dev \
    libpq-dev \
    libzip-dev \
    libpng-dev \
    libxml2-dev \
    git \
    unzip \
    && rm -rf /var/lib/apt/lists/*

# - soap: Required by microsoft/bingads SDK (SOAP-based API)
# - zip: Required for Bing Ads report processing (ZIP archives)
# intentional: no opcache in this list; PHP 8.5 compiles it in and installing it fails the build.
RUN docker-php-ext-install -j$(nproc) \
    pdo \
    pdo_pgsql \
    pgsql \
    pcntl \
    zip \
    bcmath \
    soap

# PHP 8.5 needs Swoole 6.2+.
RUN pecl install swoole-6.3.2 && \
    docker-php-ext-enable swoole

# The pure-PHP protobuf runtime costs about 145 KB per decoded Google Ads row; the extension decodes the same rows natively.
# Pinned to composer.lock's google/protobuf version (ProtobufExtensionPinTest).
RUN pecl install protobuf-5.37.1 && \
    docker-php-ext-enable protobuf

RUN php -m | grep redis || (echo "ERROR: Redis extension not found in base image!" && exit 1)

FROM extensions AS builder

COPY --from=composer:2.11 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader

# The PHP runtime without the app; the local dev stack builds on it and bind-mounts the worktree (Dockerfile.local).
FROM serversideup/php:8.5.14-cli AS php-runtime

USER root

# Note: Debian Trixie package names (libzip5, libpng16-16t64, etc.)
# - libxml2: Required by ext-soap (Bing Ads SDK)
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq5 \
    libzip5 \
    libpng16-16t64 \
    libcurl4t64 \
    libxml2 \
    curl \
    tini \
    && rm -rf /var/lib/apt/lists/*

COPY --from=extensions /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=extensions /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/

# Note: memory_limit is set via PHP_MEMORY_LIMIT env var (serversideup base image)
RUN echo "post_max_size = 100M" > /usr/local/etc/php/conf.d/uploads.ini && \
    echo "upload_max_filesize = 100M" >> /usr/local/etc/php/conf.d/uploads.ini && \
    echo "variables_order = EGPCS" > /usr/local/etc/php/conf.d/variables.ini

# intentional: validate_timestamps=0, so a code change reaches production only by rebuilding the image
RUN echo "opcache.enable=1" > /usr/local/etc/php/conf.d/opcache-production.ini && \
    echo "opcache.enable_cli=1" >> /usr/local/etc/php/conf.d/opcache-production.ini && \
    echo "opcache.memory_consumption=256" >> /usr/local/etc/php/conf.d/opcache-production.ini && \
    echo "opcache.interned_strings_buffer=16" >> /usr/local/etc/php/conf.d/opcache-production.ini && \
    echo "opcache.max_accelerated_files=20000" >> /usr/local/etc/php/conf.d/opcache-production.ini && \
    echo "opcache.validate_timestamps=0" >> /usr/local/etc/php/conf.d/opcache-production.ini && \
    echo "opcache.save_comments=1" >> /usr/local/etc/php/conf.d/opcache-production.ini && \
    echo "opcache.fast_shutdown=1" >> /usr/local/etc/php/conf.d/opcache-production.ini

WORKDIR /var/www/html

# Shell form so Docker expands PORT, which Railway injects at run time.
HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD sh -c "curl -f http://localhost:${PORT:-8000}/up || exit 1"

FROM php-runtime AS runtime

COPY --chown=www-data:www-data . .

# intentional: --link, so this layer depends only on the builder's vendor and is reused while composer.lock is unchanged;
# --link takes no user names, and 33:33 is www-data.
COPY --link --from=builder --chown=33:33 /var/www/html/vendor ./vendor

RUN chmod -R 755 storage bootstrap/cache && \
    chown -R www-data:www-data storage bootstrap/cache

COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

USER www-data

EXPOSE ${PORT:-8000}

ENTRYPOINT ["/usr/bin/tini", "--", "/usr/local/bin/docker-entrypoint.sh"]

CMD ["sh", "-c", "exec php artisan octane:start --server=swoole --host=0.0.0.0 --port=${PORT:-8000}"]
