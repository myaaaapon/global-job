# 開発環境

`api/` を Docker で動かす手順である。手元に必要なのは Docker (Compose v2) のみで、PHP と composer はコンテナ内のものを使う。

## 構成

| サービス | 内容 | 手元からの接続先 |
|---|---|---|
| `app` | PHP 8.1 の組み込みサーバーと composer | http://localhost:8000 |
| `db` | MySQL 8.4 (utf8mb4) | 127.0.0.1:3306 |

DB のデータは名前付きボリューム `global-job_db-data` に残る。`compose.yaml` に書いた DB のパスワードは手元の開発専用である。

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

## 日常の操作

```sh
docker compose up -d                        # 起動
docker compose exec app php artisan test    # テスト
docker compose logs -f app                  # ログ
docker compose down                         # 停止 (DB のデータは残る)
docker compose down -v                      # 停止して DB のデータも消す
```

テストは `api/.env` の DB に接続する。`RefreshDatabase` を使うテストを実行すると、開発用のデータは消える。

## ポートが使用中の場合

手元の 8000 番や 3306 番が使われているときは、環境変数で差し替える。

```sh
APP_PORT=8001 DB_FORWARD_PORT=3307 docker compose up -d
```
