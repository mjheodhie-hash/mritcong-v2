FROM node:22-bookworm-slim AS node_runtime
FROM composer:2 AS composer_runtime
FROM php:8.5-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates git unzip libpq-dev libicu-dev libzip-dev libpng-dev \
    libjpeg62-turbo-dev libfreetype6-dev libwebp-dev libavif-dev apache2-utils util-linux poppler-utils imagemagick libheif-plugin-libde265 \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl zip gd pcntl \
    && a2enmod rewrite headers remoteip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=node_runtime /usr/local/bin/node /usr/local/bin/node
COPY --from=node_runtime /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
COPY --from=composer_runtime /usr/bin/composer /usr/local/bin/composer
WORKDIR /var/www/html
COPY composer.json composer.lock package.json package-lock.json .npmrc artisan vite.config.ts tsconfig.json components.json ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY public ./public
COPY resources ./resources
COPY routes ./routes
COPY deploy ./deploy
RUN test -x /usr/bin/magick \
    && /usr/bin/magick -list format | grep -E "^[[:space:]]*HEIC[[:space:]]+HEIC[[:space:]]+r" \
    && php deploy/verify-image-codecs.php /usr/bin/magick
RUN mkdir -p storage/app/private storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader \
    && npm ci --include=dev --include=optional \
    && APP_ENV=local APP_DEBUG=false DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array MAIL_MAILER=array QUEUE_CONNECTION=sync npm run build \
    && node deploy/verify-frontend-manifest.mjs \
    && rm -rf node_modules \
    && chown -R www-data:www-data storage bootstrap/cache
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
RUN sed -i 's/^Listen 80$/Listen 8080/' /etc/apache2/ports.conf \
    && printf '%s\n' 'upload_max_filesize=8M' 'post_max_size=16M' 'memory_limit=256M' 'max_execution_time=60' 'display_errors=Off' 'log_errors=On' 'expose_php=Off' > /usr/local/etc/php/conf.d/mritcong.ini \
    && printf '%s\n' 'ServerTokens Prod' 'ServerSignature Off' > /etc/apache2/conf-available/mritcong-security.conf \
    && a2enconf mritcong-security
ENV PORT=8080
EXPOSE 8080
CMD ["bash", "/var/www/html/deploy/start.sh"]
