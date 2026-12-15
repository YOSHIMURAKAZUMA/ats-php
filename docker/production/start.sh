#!/bin/sh
# 本番用コンテナの起動スクリプト(Dockerfile の CMD から実行する)

# どれかのコマンドが失敗したら、そこで止める(DB につながらないときなどに、壊れた状態で起動しないため)
set -e

# Render が渡すポート番号(未設定なら 10000)を、nginx の設定に埋め込む
# '${PORT}' と指定して、nginx 自身の変数($uri など)は置き換えないようにする
export PORT="${PORT:-10000}"
envsubst '${PORT}' < /etc/nginx/templates/default.conf.template > /etc/nginx/conf.d/default.conf

# 設定・ルート・画面などをキャッシュする
# 環境変数は起動時に渡されるので、ビルド時ではなくここで行う
php artisan optimize

# DB のテーブルを最新にする(Render の無料プランでは pre-deploy command が使えないため)
php artisan migrate --force

# artisan(root で実行)が作ったキャッシュを、php-fpm の実行ユーザーの持ち物に戻す
chown -R www-data:www-data storage bootstrap/cache

# php-fpm を裏で起動し、nginx を表で起動する(nginx が止まるとコンテナも止まる)
php-fpm -D
exec nginx -g 'daemon off;'
