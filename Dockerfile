# ============================================================
# base:開発と本番で共通の PHP の実行環境(PHP 本体と拡張機能)
# PHP の版は、パッチ版と Debian の版(trixie = Debian 13)まで固定する
# ============================================================
FROM php:8.4.29-fpm-trixie AS base

RUN apt-get update && apt-get install -y \
    libzip-dev \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libicu-dev \
    && docker-php-ext-install pdo_mysql mbstring exif pcntl bcmath gd zip intl \
    && rm -rf /var/lib/apt/lists/*

# 開発・本番で共通の PHP の設定(アップロードの上限など)
COPY docker/php/uploads.ini "$PHP_INI_DIR/conf.d/uploads.ini"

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

# nginx の版。開発の docker-compose.yml(nginx:1.30.9-trixie)とそろえる。
# 書き方は Debian のパッケージの版(nginx 本体の版-パッケージにした回数~Debian の版)
ARG NGINX_VERSION=1.30.9-1~trixie

# nginx.org の公式パッケージ置き場を登録し、版を指定して nginx を入れる。
#   1. 置き場の署名の鍵を取得し、nginx.org が公表している指紋と一致するかを確かめる(一致しなければビルドを止める)
#      gpg の作業用フォルダ(GNUPGHOME)は一時的に作って、確認後に消す(--dry-run では自動で作られないため)
#   2. 鍵を指定して置き場を登録し、nginx を入れる(apt はこの鍵で、パッケージが本物かを確かめる)
#   3. 鍵の確認にだけ使った gnupg を消す
# あわせて envsubst(gettext-base)を入れ、nginx のログを標準出力・標準エラーに流す(Render のログ画面で見るため)
RUN apt-get update && apt-get install -y gnupg gettext-base \
    && export GNUPGHOME="$(mktemp -d)" \
    && curl -fsSL https://nginx.org/keys/nginx_signing.key \
        | gpg --dearmor -o /usr/share/keyrings/nginx-archive-keyring.gpg \
    && gpg --dry-run --quiet --no-keyring --import --import-options import-show \
        /usr/share/keyrings/nginx-archive-keyring.gpg \
        | grep -q 573BFD6B3D8FBC641079A6ABABF5BD827BD9BF62 \
    && rm -rf "$GNUPGHOME" \
    && echo "deb [signed-by=/usr/share/keyrings/nginx-archive-keyring.gpg] https://nginx.org/packages/debian trixie nginx" \
        > /etc/apt/sources.list.d/nginx.list \
    && apt-get update && apt-get install -y nginx=${NGINX_VERSION} \
    && apt-get purge -y --auto-remove gnupg \
    && rm -rf /var/lib/apt/lists/* \
    && ln -sf /dev/stdout /var/log/nginx/access.log \
    && ln -sf /dev/stderr /var/log/nginx/error.log

# PHP の本番用の設定
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/production/php.ini "$PHP_INI_DIR/conf.d/zz-production.ini"

# PHP-FPM の本番用の設定(ファイル名の順に読み込まれるので、zz- を付けて最後に上書きする)
COPY docker/production/php-fpm.conf /usr/local/etc/php-fpm.d/zz-production.conf

# nginx の worker を1つにする(既定の auto は CPU の数だけ起動し、メモリを余分に使うため)
RUN sed -i 's/^worker_processes .*/worker_processes 1;/' /etc/nginx/nginx.conf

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
