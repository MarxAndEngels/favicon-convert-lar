FROM php:8.3-apache-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libjpeg62-turbo-dev libpng-dev libwebp-dev libfreetype6-dev \
        libzip-dev unzip librsvg2-bin imagemagick pngquant \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" gd zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV PORT=10000 \
    COMPOSER_ALLOW_SUPERUSER=1

RUN sed -i 's/^Listen 80$/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf \
    && sed -i 's|DocumentRoot /var/www/html|DocumentRoot /var/www/html/public|' /etc/apache2/sites-available/000-default.conf

COPY docker/apache.conf /etc/apache2/conf-available/laravel.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/uploads.ini
COPY docker/imagemagick-policy.xml /etc/ImageMagick-6/policy.xml
RUN a2enconf laravel

WORKDIR /var/www/html

COPY . .
ARG INSTALL_DEV=false
RUN if [ "$INSTALL_DEV" = "true" ]; then \
        composer install --no-interaction --prefer-dist --optimize-autoloader; \
    else \
        composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader; \
    fi \
    && chown -R www-data:www-data storage bootstrap/cache

COPY docker/start-app.sh /usr/local/bin/start-app
RUN chmod 0755 /usr/local/bin/start-app
CMD ["start-app"]

EXPOSE 10000

ENV SESSION_DRIVER=file \
    CACHE_STORE=file \
    QUEUE_CONNECTION=sync
