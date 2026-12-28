# global-job

海外の求人を集め、日本語で検索できるようにするサービス。

いまの画面はモックデータを表示し、API には接続していない。求人の収集は未実装である。

## 構成

| パス | 内容 |
|---|---|
| `api/` | 求人情報を提供する Laravel 8 の API |
| `web/` | 求人の検索と詳細を表示する Next.js の画面 |
| `api/app/Console/Commands` | 未翻訳の求人を OpenAI API で日本語にして保存するバッチ |

`api/app/` の層は次の向きに依存する。責務は [AGENTS.md](AGENTS.md) にある。

```
Http, Console → Application → Domain ← Infrastructure
```

## 環境構築

必要なのは Git、make、Docker (Compose v2) である。PHP、composer、Node.js はコンテナ内のものを使う。手順は macOS で確かめた。

```sh
git clone https://github.com/myaaaapon/global-job.git
cd global-job
make up
make seed
```

`make up` は `api/.env` の作成、依存の導入、api と web の起動、マイグレーションを行う。初回はイメージと依存の取得に数分かかる。`make seed` は空の DB に一度だけ実行する。

`make up` が `Failed to open directory` で失敗した場合は、もう一度実行する。

## 停止と後片付け

```sh
make down     # 停止する。DB のデータは残る
make reset    # 停止し、DB のデータと名前付きボリュームを消す
```

どちらもイメージは残る。`api/.env` と `api/vendor/` も残る。

## 別の場所の clone

プロジェクト名は固定のため、別の場所の clone で `make up` すると、同じコンテナと DB を引き継ぐ。`make reset` はその DB を消す。分けるには[複数の clone や worktree で使う場合](docs/development.md#複数の-clone-や-worktree-で使う場合)に従う。

## 確認できる URL

`make up` の後に開ける。

| 対象 | URL |
|---|---|
| 画面 | http://localhost:3000/jobs |
| API | http://localhost:8000/api/jobs |

## ポートが使用中の場合

`make up` は 8000、3306、3000 番のどれかが使用中なら、起動せずに終了する。この確認には `lsof` を使い、ない環境では確認しないことを表示して続ける。使用中の場合は空いているポートを指定する。URL の番号も指定した値になる。

```sh
make up APP_PORT=8001 DB_FORWARD_PORT=3307 WEB_PORT=3001
```

指定は保存されない。次に `make up` するときも同じ指定を付ける。

`make test` と `make check` は、DB のコンテナがないときに作る。そのとき 3306 番が使用中なら終了するので、`make test DB_FORWARD_PORT=3307` のように指定する。

`docker compose up` を直接使うとこの確認がなく、起動に成功しても URL が別のアプリを開くことがある。

## テストと検査

`make up` の後に実行する。

```sh
make test     # api のテスト
make check    # CI と同じ検査
make help     # コマンドの一覧
```

## 把握している課題

- Laravel 8 はサポートが終了しており、`composer audit` に指摘が残る ([#63](https://github.com/myaaaapon/global-job/issues/63))
- 画面が API に接続していない

## 文書

- [開発環境の詳細](docs/development.md)
- [設計資料](https://github.com/myaaaapon/global-job-document)
- [Swagger UI](https://myaaaapon.github.io/global-job-document/)
