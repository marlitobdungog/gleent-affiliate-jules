FROM php:8.4-fpm AS base

WORKDIR /var/www

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libicu-dev \
        libonig-dev \
        default-mysql-client \
    && docker-php-ext-install -j"$(nproc)" \
        intl \
        mbstring \
        pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY . .
RUN rm -f .env

FROM base AS testing
RUN --mount=type=secret,id=qa_proxy_ca \
    if [ -f /run/secrets/qa_proxy_ca ]; then \
        cat /etc/ssl/certs/ca-certificates.crt /run/secrets/qa_proxy_ca > /tmp/qa-ca.pem; \
        export COMPOSER_CAFILE=/tmp/qa-ca.pem; \
    fi \
    && composer install --no-interaction --prefer-dist --optimize-autoloader \
    && rm -f /tmp/qa-ca.pem \
    && touch .env.testing \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
    && chown -R www-data:www-data /var/www

FROM base AS production
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && mkdir -p storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        bootstrap/cache \
        database \
    && chown -R www-data:www-data /var/www

EXPOSE 9000

CMD ["php-fpm"]
