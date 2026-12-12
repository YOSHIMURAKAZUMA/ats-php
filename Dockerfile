# ============================================================
# base:開発と本番で共通の PHP の実行環境(PHP 本体と拡張機能)
# PHP の版は、パッチ版と Debian の版(trixie = Debian 13)まで固定する
# ============================================================
FROM php:8.4.28-fpm-trixie AS base

RUN apt-get update && apt-get install -y \
    libzip-dev \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libicu-dev \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip intl \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

# ============================================================
# dev:開発用(docker-compose.yml から target: dev で使う)
# コードは volumes で PC のフォルダを見せるので、COPY しない
# ============================================================
FROM base AS dev

RUN apt-get update && apt-get install -y \
    git \
    unzip \
    default-mysql-client \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.11.3 /usr/bin/composer /usr/bin/composer

EXPOSE 9000
CMD ["php-fpm"]
