FROM php:8.3-fpm-alpine AS runtime

RUN apk add --no-cache \
        libpq libzip libpng libjpeg-turbo libwebp freetype icu-libs libstdc++ tini \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS postgresql-dev libzip-dev libpng-dev libjpeg-turbo-dev \
        libwebp-dev freetype-dev icu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) pdo_pgsql pgsql zip bcmath gd intl exif opcache \
    && apk del .build-deps \
    && rm -rf /tmp/*

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && printf '%s\n' 'expose_php=Off' 'display_errors=Off' 'log_errors=On' 'memory_limit=512M' 'upload_max_filesize=32M' 'post_max_size=32M' 'opcache.enable=1' 'opcache.validate_timestamps=0' > /usr/local/etc/php/conf.d/production.ini

COPY docker/production-entrypoint.sh /usr/local/bin/mangroscan-entrypoint
RUN chmod 0555 /usr/local/bin/mangroscan-entrypoint
USER www-data
EXPOSE 9000
ENTRYPOINT ["/sbin/tini", "--", "/usr/local/bin/mangroscan-entrypoint"]
CMD ["php-fpm", "-F"]
