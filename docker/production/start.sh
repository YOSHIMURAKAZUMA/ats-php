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

# DB を用意する(Render の無料プランでは pre-deploy command が使えないため、起動時に行う)
if [ -z "${DEMO_RESET_DATABASE:-}" ]; then
    # 通常:データを残したまま、テーブルを最新にする
    php artisan migrate --force
elif [ "$DEMO_RESET_DATABASE" = "$DB_DATABASE" ]; then
    # デモ環境:全データを消して、初期データを入れ直す
    echo "デモ用の DB($DB_DATABASE)を初期データに戻します"
    php artisan migrate:fresh --seed --force
else
    # 消してよい DB の名前と、接続先の DB の名前が違うときは、何も消さずに止める
    echo "DEMO_RESET_DATABASE($DEMO_RESET_DATABASE)と DB_DATABASE(${DB_DATABASE:-未設定})が一致しないため、起動を中止します" >&2
    exit 1
fi

# artisan(root で実行)が作ったキャッシュを、php-fpm の実行ユーザーの持ち物に戻す
chown -R www-data:www-data storage bootstrap/cache

# php-fpm を裏で起動し、nginx を表で起動する(nginx が止まるとコンテナも止まる)
php-fpm -D
exec nginx -g 'daemon off;'
