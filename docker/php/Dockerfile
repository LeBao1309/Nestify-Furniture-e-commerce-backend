FROM php:8.4-fpm-alpine

# -------------------------------------------------------
# System dependencies
# -------------------------------------------------------
RUN apk add --no-cache \
    git \
    curl \
    zip \
    unzip \
    libpq-dev \
    libzip-dev \
    icu-dev \
    freetype-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libwebp-dev \
    oniguruma-dev \
    nodejs \
    npm \
    linux-headers \
    $PHPIZE_DEPS

# -------------------------------------------------------
# PHP extensions
# -------------------------------------------------------

# [Decision Log] GD configured with freetype + webp — Cloudinary webhook
# có thể cần resize/validate ảnh server-side trước khi lưu URL.
RUN docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pgsql \
        zip \
        intl \
        mbstring \
        gd \
        bcmath \
        opcache \
        pcntl

# [Decision Log] Redis extension via PECL — required for cache, queue, session.
RUN pecl install redis \
    && docker-php-ext-enable redis

# -------------------------------------------------------
# Composer
# -------------------------------------------------------
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# -------------------------------------------------------
# Working directory
# -------------------------------------------------------
WORKDIR /var/www

# Runtime GLB scale helper. The anonymous dev volume preserves these dependencies
# when the application source is bind-mounted over /var/www.
COPY src/scripts/model-pipeline/package*.json /var/www/scripts/model-pipeline/
RUN cd /var/www/scripts/model-pipeline && npm install --omit=dev --no-audit --no-fund

# [Decision Log] Không COPY source code vào image — local dev dùng
# bind mount trong docker-compose.yml. Giữ image nhẹ, hot-reload ngay.

# -------------------------------------------------------
# Entrypoint
# -------------------------------------------------------
# [Decision Log] entrypoint.sh chờ DB healthy, chạy migrate --force,
# cache config/route, rồi mới khởi động php-fpm. Điều này đảm bảo
# container không nhận traffic trước khi schema đã được migrate.
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]
