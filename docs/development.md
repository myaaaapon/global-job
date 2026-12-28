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
docker compose exec app composer analyse    # 静的解析
docker compose logs -f app                  # ログ
docker compose down                         # 停止 (DB のデータは残る)
docker compose down -v                      # 停止して DB のデータも消す
```

テストはメモリ上の SQLite で実行し、`api/.env` の DB には接続しない。接続先は `api/phpunit.xml` で指定している。「テストはインメモリの SQLite でのみ実行する」と表示されて止まる場合は、設定キャッシュが残っているので `docker compose exec app php artisan config:clear` を実行する。

静的解析の設定は `api/phpstan.neon` にある。レベルは 2 である。レベル 3 の指摘は 1 件で、コードの修正が要るため、上げる対応は #63 で扱う。

独自の検査 (`api/phpstan/`) が見るのは次のとおりである。理由や制約の書き漏れ、`array{}` のキーの誤りは検出できない。

- PHPDoc: 型宣言がないか `array`、`iterable`、`object`、`mixed`、ページネータ、コレクションのプロパティ。同じ条件の引数と戻り値には `@param` と `@return`、本体で `throw` するメソッドには `@throws`
- コメント: `/** */` 以外の形式、行頭の区切り装飾、PHPDoc の型の波括弧と `\` で始まる名前

対象は `api/app` と `api/phpstan` だけである。`tests`、`database`、`routes`、`config` は、導入前からの違反 (Laravel の雛形を含む) が多いため外している。広げる対応は #63 で扱う。

## 翻訳バッチ

`batch:translate` は、アイテムがまだない HTML タグを古い順に選び、求人の原文 (`jobs.content`) を OpenAI API で日本語にして `items` に保存する。1回の上限は 10 件で、`--limit` で変えられる。

実行には `api/.env` の `OPENAI_API_KEY` が必要で、呼び出すと料金がかかる。モデルは `OPENAI_MODEL` で変えられる (既定は `gpt-3.5-turbo`。このモデルが現在も提供されているかは未確認)。`db:seed` 後の DB には未翻訳の行が含まれるため、キーを設定して実行するとシードのデータが送られる。

```sh
docker compose exec app php artisan batch:translate --limit=1
docker compose exec app php artisan schedule:list
```

スケジューラには毎時の実行を登録している。サーバーでは cron に次の1行だけを置く (`/path/to/global-job` は配置先に置き換える)。

```
* * * * * cd /path/to/global-job/api && php artisan schedule:run >> /dev/null 2>&1
```

開発環境のコンテナは cron を動かさない。定期実行を手元で確かめるときは `docker compose exec app php artisan schedule:work` を使う。

翻訳できなかった行 (応答が JSON でない、本文が空 (`content` が null)、題名、本文、会社名がない、新しい会社の国がない、400 のエラーコードが `context_length_exceeded`、`content_policy_violation`、`content_filter`、`invalid_prompt`) は `html_tags.translation_failed_at` に日時が入り、対象から外れる。もう一度試すときは値を NULL に戻す。API の呼び出し自体に失敗した場合 (上に挙げた以外のエラーを含む) は記録せずに中断し、次の実行でやり直す。同じ行が原因で失敗し続けると、後続は進まない。原因はログ (`api/storage/logs/laravel.log`) に残る。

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
