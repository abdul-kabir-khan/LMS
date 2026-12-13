# The local development image supplies the same PHP runtime as the bind-mounted stack.
FROM ims/app:dev AS runtime
USER root
WORKDIR /var/www/html
RUN mkdir -p bootstrap/cache storage/framework/cache/data storage/framework/views storage/framework/sessions storage/logs storage/app/private \
    && chown -R app:app storage bootstrap
COPY --chown=app:app artisan composer.json composer.lock ./
COPY --chown=app:app bootstrap/app.php bootstrap/providers.php ./bootstrap/
COPY --chown=app:app app ./app
COPY --chown=app:app config ./config
COPY --chown=app:app database/migrations ./database/migrations
COPY --chown=app:app database/seeders ./database/seeders
COPY --chown=app:app database/factories ./database/factories
COPY --chown=app:app routes ./routes
COPY --chown=app:app lang ./lang
COPY --chown=app:app resources ./resources
COPY --chown=app:app public/index.php ./public/
USER app
