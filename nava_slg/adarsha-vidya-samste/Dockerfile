FROM php:8.3-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY . .

EXPOSE 10000

CMD ["sh", "-c", "APP_DIR=/var/www/html; if [ ! -f \"$APP_DIR/router.php\" ] && [ -f \"$APP_DIR/adarsha-vidya-samste/router.php\" ]; then APP_DIR=\"$APP_DIR/adarsha-vidya-samste\"; fi; if [ ! -f \"$APP_DIR/router.php\" ]; then echo 'router.php not found in the Docker image' >&2; exit 1; fi; php -S 0.0.0.0:${PORT:-10000} -t \"$APP_DIR\" \"$APP_DIR/router.php\""]
