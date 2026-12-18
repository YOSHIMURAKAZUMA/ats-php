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

# ============================================================
# production:本番用
# Render は Dockerfile のステージを指定できず、最後のステージを作るので、
# このステージは必ず一番下に置く
# ============================================================
FROM base AS production

# nginx と envsubst(gettext-base に入っている)を入れる。
# Debian の初期設定のサイトを消し、nginx のログを標準出力・標準エラーに流す(Render のログ画面で見るため)
RUN apt-get update && apt-get install -y \
    nginx \
    gettext-base \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f /etc/nginx/sites-enabled/default \
    && ln -sf /dev/stdout /var/log/nginx/access.log \
    && ln -sf /dev/stderr /var/log/nginx/error.log

# PHP の本番用の設定
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/production/php.ini "$PHP_INI_DIR/conf.d/zz-production.ini"

# nginx の設定のひな形と、起動スクリプト(--chmod=755 で実行できるようにする)
COPY docker/production/nginx.conf.template /etc/nginx/templates/default.conf.template
COPY --chmod=755 docker/production/start.sh /usr/local/bin/start.sh

# アプリのコードと、ビルド用のステージで作ったものだけを受け取る
COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Laravel が書き込むフォルダを、php-fpm の実行ユーザー(www-data)の持ち物にする
RUN chown -R www-data:www-data storage bootstrap/cache

EXPOSE 10000
CMD ["start.sh"]
