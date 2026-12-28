# 開発環境

`api/` を Docker で動かす手順である。手元に必要なのは Docker (Compose v2) のみで、PHP と composer はコンテナ内のものを使う。

## 構成

| サービス | 内容 | 手元からの接続先 |
|---|---|---|
| `app` | PHP 8.1 の組み込みサーバーと composer | http://localhost:8000 |
| `db` | MySQL 8.4 (utf8mb4) | 127.0.0.1:3306 |

DB のデータは名前付きボリューム `global-job_db-data` に残る。`compose.yaml` に書いた DB のパスワードは手元の開発専用である。

`app` はコンテナ内で root (uid 0) として動く。コンテナが作る `api/vendor/`、`api/storage/logs/`、`api/bootstrap/cache/` のファイルは root 所有になる。Linux のホストではホスト側の所有者も root になり、手元で編集や削除ができなくなる (Linux では未確認)。その場合は `sudo chown -R "$(id -u):$(id -g)" api` で戻す。

## 初回の起動

リポジトリ直下で実行する。

```sh
cp api/.env.example api/.env
docker compose up -d
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app php artisan db:seed
```

`db:seed` は空の DB に一度だけ実行する。入れ直すときは `php artisan migrate:fresh --seed` を使う。

`composer install` が `Install of ... failed` と `Failed to open directory` を出して失敗したことがある (macOS)。その場合は同じコマンドをもう一度実行する。

## 日常の操作

```sh
docker compose up -d                        # 起動
docker compose exec app php artisan test    # テスト
docker compose logs -f app                  # ログ
docker compose down                         # 停止 (DB のデータは残る)
docker compose down -v                      # 停止して DB のデータも消す
```

テストはメモリ上の SQLite で実行し、`api/.env` の DB には接続しない。接続先は `api/phpunit.xml` で指定している。「テストはインメモリの SQLite でのみ実行する」と表示されて止まる場合は、設定キャッシュが残っているので `docker compose exec app php artisan config:clear` を実行する。

## ポートが使用中の場合

手元の 8000 番や 3306 番が使われているときは、環境変数で差し替える。

```sh
APP_PORT=8001 DB_FORWARD_PORT=3307 docker compose up -d
```

環境変数を付けずに `up -d` し直すと、ポートは既定の 8000 と 3306 に戻る。

## 複数の clone や worktree で使う場合

プロジェクト名は `global-job` に固定しているため、別の場所で `up -d` すると同じコンテナと DB ボリュームを取り合う。分けるには `COMPOSE_PROJECT_NAME` を指定し、ポートも差し替える。以後の `docker compose` コマンドにも同じ指定が要るので、シェルで export しておく。

```sh
export COMPOSE_PROJECT_NAME=global-job-2 APP_PORT=8001 DB_FORWARD_PORT=3307
docker compose up -d
```
