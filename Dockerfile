# syntax=docker/dockerfile:1

# ---------- base: PHP with the extensions the app needs ----------
FROM php:8.4-fpm-alpine AS php-base

RUN apk add --no-cache icu-dev libzip-dev postgresql-dev libpng-dev libjpeg-turbo-dev freetype-dev oniguruma-dev \
    && docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j"$(nproc)" intl pdo_pgsql zip bcmath gd opcache exif \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /var/cache/apk/* /tmp/pear

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini

WORKDIR /var/www/html

# ---------- runtime ----------
FROM php-base AS runtime

RUN addgroup -g 1000 app && adduser -u 1000 -G app -D app

# No application code is copied into the image. `docker-compose.yml` bind-mounts
# the checkout over /var/www/html, so the container runs exactly the files that
# are being edited and tested. The image used to `COPY` the tree instead, which
# produced a second, hand-synced copy: it was frozen at build time, `.dockerignore`
# left directories such as `bin/` and `tests/` out of it, and so the code being
# verified and the code answering requests could differ. The vendor stage and the
# Vite build stage went with it — `vendor/` and `public/build/` now come from the
# mounted checkout, which is what the test runs use as well.
RUN mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache \
    && chown -R app:app storage bootstrap/cache

USER app
EXPOSE 9000

CMD ["php-fpm"]
