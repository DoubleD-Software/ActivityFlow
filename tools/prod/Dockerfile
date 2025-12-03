# Stage 1: Build frontend assets
FROM php:8.5-fpm-alpine AS builder

WORKDIR /var/www/html

ENV CI=true

RUN apk add --no-cache --virtual .build-deps \
      $PHPIZE_DEPS \
      libzip-dev \
      sqlite-dev \
      freetype-dev \
      icu-dev \
      nodejs \
      npm \
    && apk add --no-cache \
      sqlite-libs \
      libzip \
      icu-libs \
      freetype \
    \
    && docker-php-ext-install -j"$(nproc)" \
         pdo_sqlite \
         zip \
         bcmath \
         intl

COPY . .
RUN curl -sS https://getcomposer.org/installer \
     | php -- --install-dir=/usr/local/bin --filename=composer \
 && composer install --no-dev --optimize-autoloader

RUN npm install -g pnpm

RUN pnpm install --frozen-lockfile \
 && pnpm run build

# Stage 2: Running PHP
FROM php:8.5-fpm-alpine AS app
WORKDIR /var/www/html

RUN apk add --no-cache --virtual .build-deps \
      $PHPIZE_DEPS \
      libzip-dev \
      sqlite-dev \
      freetype-dev \
      icu-dev \
    && apk add --no-cache \
      sqlite-libs \
      libzip \
      freetype \
      icu-libs \
    && docker-php-ext-install pdo_sqlite \
    && docker-php-ext-install zip bcmath intl \
    && apk del .build-deps

COPY . .

COPY --from=builder /var/www/html/vendor ./vendor
COPY --from=builder /var/www/html/public/build ./public/build

RUN mkdir -p storage/framework/{sessions,views,cache/data} bootstrap/cache storage/app/private storage/app/public

COPY tools/prod/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
