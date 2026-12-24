# syntax=docker/dockerfile:1

FROM dunglas/frankenphp:1-php8.4-alpine AS base
WORKDIR /app
# sqlite provides the CLI that the hourly database backup dumps with
RUN apk add --no-cache sqlite \
    && install-php-extensions bcmath intl opcache pcntl zip \
    && setcap -r /usr/local/bin/frankenphp

FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction
COPY . .
RUN composer dump-autoload --no-dev --optimize

FROM node:24-alpine AS assets
WORKDIR /app
ENV CI=true
RUN npm install -g pnpm@11
COPY package.json pnpm-lock.yaml pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile
# Tailwind also scans app/ and the Filament and maryUI sources inside vendor
COPY --from=vendor /app/vendor ./vendor
COPY vite.config.js tailwind.config.js ./
COPY app ./app
COPY resources ./resources
RUN NODE_OPTIONS=--max-old-space-size=1024 pnpm run build

FROM base AS app
ENV APP_NAME=ActivityFlow \
    APP_ENV=production \
    APP_DEBUG=false \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/app/storage/database/database.sqlite \
    SESSION_DRIVER=file \
    CACHE_STORE=file \
    QUEUE_CONNECTION=sync \
    LOG_CHANNEL=stderr \
    MAIL_MAILER=array \
    SERVER_NAME=:8080
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-activityflow.ini
COPY --chmod=755 docker/entrypoint.sh /usr/local/bin/entrypoint
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=vendor /app/bootstrap/cache ./bootstrap/cache
COPY --from=vendor /app/public ./public
COPY --from=assets /app/public/build ./public/build
RUN ln -sfn ../storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache /data /config
USER www-data
VOLUME /app/storage
EXPOSE 8080
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --start-interval=2s \
    CMD wget -qO /dev/null http://127.0.0.1:8080/up || exit 1
ENTRYPOINT ["entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
