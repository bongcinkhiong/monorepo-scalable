FROM php:8.4-cli

ARG SERVICE_PATH

RUN apt-get update && apt-get install -y \
    git \
    unzip \
    curl \
    gnupg \
    libzip-dev \
    libicu-dev \
    libonig-dev \
    libxml2-dev \
    && docker-php-ext-install \
    pdo_mysql \
    mbstring \
    bcmath \
    pcntl \
    sockets \
    zip \
    intl \
    xml \
    && if [ "$SERVICE_PATH" = "tts-template-service" ]; then \
        curl -fsSL https://deb.nodesource.com/setup_20.x | bash - \
        && apt-get install -y nodejs espeak-ng ffmpeg; \
    fi \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY ${SERVICE_PATH}/ /var/www/html/

RUN composer install \
    --no-interaction \
    --prefer-dist \
    --no-dev \
    --optimize-autoloader

# Instal dependency Node.js jika package.json ada di dalam tts-template-service
RUN if [ "$SERVICE_PATH" = "tts-template-service" ] && [ -f "package.json" ]; then \
        npm install --omit=dev; \
    fi

RUN mkdir -p storage/framework/cache \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]