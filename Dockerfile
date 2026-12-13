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

# ============================================================
# vendor:本番用の PHP パッケージをインストールする(ビルド用)
# Composer・git・unzip が入っている dev ステージを道具箱として使う。
# 本番用のステージには、ここで作った vendor/ だけを渡す
# ============================================================
FROM dev AS vendor

# 変わりにくい composer.json・composer.lock を先にコピーしてインストールする。
# コードを直しただけのときは、このインストールが使い回される(レイヤーキャッシュ)
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-scripts \
    --no-autoloader \
    --no-interaction \
    --no-progress \
    --prefer-dist

# コードをコピーしてから、クラスの読み込み表(オートローダー)を作る
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

# ============================================================
# assets:CSS・Vue をビルドする(ビルド用)
# 本番用のステージには、ここで作った public/build/ だけを渡す
# ============================================================
FROM node:22.24.0-trixie-slim AS assets

WORKDIR /app

COPY package.json package-lock.json .npmrc ./
RUN npm ci

COPY vite.config.js ./
COPY resources ./resources
RUN npm run build
