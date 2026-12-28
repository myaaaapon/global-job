# AGENTS.md

AI コーディングエージェントがこのリポジトリで作業するときの規約である。作業を始める前に全体を読むこと。規約はこのファイルを正とする。

## 進め方

1. 着手前に対象の issue を読む。issue がなければ起票してから始める。issue には「課題」と「方針」を書き、作業中に方針が変わったら issue を直す。
2. 仕様に曖昧な点や矛盾があれば、推測で進めずに質問する。
3. 1つの Pull Request では原則1つの issue を扱う。指示されていないリファクタリングはしない。
4. 変更後は [docs/review.md](docs/review.md) の「確認する観点」で自己点検する。
5. Pull Request は「Pull Request の本文」に従って書く。
6. レビューの指摘と返答は [docs/review.md](docs/review.md) の「書き方」に従う。
7. マージは人が判断する。エージェントはマージしない。

設計資料（要件定義、ER 図、API 設計、画面設計、技術選定）は [global-job-document](https://github.com/myaaaapon/global-job-document) にある。仕様と実装が食い違う場合は、どちらを正とするかを確認してから直す。

### ブランチ名と Pull Request のタイトル

- ブランチ名は `feature/<issue番号>` にする（例: `feature/8`）。
- 接頭辞は、迷う余地をなくすため `feature/` に統一する。不具合の修正も、文書だけの変更も同じである。
- ブランチ名の issue 番号は、代表の1つだけにする。
- Pull Request のタイトルは `[#<issue番号>] <内容>` にする（例: `[#8] AI を使った開発の規約とレビュー観点を文書化する`）。GitHub はタイトルの `#8` をリンクにしないため、角括弧で番号だと分かる形にする。
- 例外として複数の issue を閉じる場合は、まとめた理由を本文に書き、タイトルは `[#7][#23]` のように並べる。
- タイトルの番号は `Closes` の代わりにならない。本文にも `Closes #<番号>` を書く。
- issue のない作業はしない。
- この命名規則は、新しく作るブランチと Pull Request に適用する。既存のブランチは改名せず、過去の Pull Request には遡って適用しない。
- GitHub でブランチを改名すると、そのブランチを base にする Pull Request は追従するが、head にする Pull Request は閉じる。Pull Request を開いているブランチは改名しない。

## Pull Request の本文

- [テンプレート](.github/pull_request_template.md)の「課題と方針」「対応内容」「却下した AI の提案」「証跡」を埋める。
- 「課題と方針」は issue へのリンク（`Closes #<番号>`）だけを書く。複数の issue をまとめた場合は、その理由を1行で添える。
- issue のない作業はしないため、Pull Request は必ず issue を閉じる。
- 「対応内容」には、実際に変えたことを書く。issue と違う判断をした場合は、その理由も書く。
- AI の提案を却下した箇所は、理由とともに「却下した AI の提案」に書く。
- 本文は全体で 500 文字以内にする。証跡、コードブロック、チェックボックス、署名の行も数える。テンプレートの4つの見出し行、行頭の HTML コメント、URL、改行は数えない。証跡を外さないのは、そこに長文を書けないようにするためである。
- 作成済みの Pull Request の本文は、この形式に書き換えない。手元の情報が出ている箇所を消す場合は除く。

文字数は次のコマンドで数える。以前の形式の本文は数え直さない。

```
gh pr view <番号> --json body -q .body | perl -CSD -Mutf8 -0777 -ne 's/\r//g; s/^<!--.*?-->//gms; s/^## (?:課題と方針|対応内容|却下した AI の提案|証跡)[ \t]*$//mg; s{https?://[!-~]+}{}g; s/\n//g; print length, "\n"'
```

このコマンドは完全ではない。コードブロックの中でも、行頭の HTML コメント、テンプレートと同じ見出し行、URL は数えない。

### 証跡の書き方

公開リポジトリに手元の情報が出るため、コマンドの出力をそのまま貼らない。Pull Request の本文とコメント、レビュー、issue のすべてに適用する。

- 証跡は、数で言える要約にする（例: テスト 63 件が通過、終了コード 0、マイグレーション 20 件）。
- 画面を見せるときは、スクリーンショットを貼る。
- CI の結果は Actions の URL を貼る。出力を転記しない。
- 貼る前に、パス、ホスト名、ユーザー名、環境変数、秘密情報が混ざっていないかを確かめる。スクリーンショットも同じである。
- 迷ったら貼らない。
- 実行していないコマンドや、得ていない出力を書かない。要約してよいことと、事実でないことを書いてよいことは別である。

## 構成

| パス | 内容 |
|---|---|
| `api/` | 求人情報を提供する Laravel 8 の API |
| `web/` | 求人の検索と詳細を表示する Next.js の画面。API には未接続 |
| `docs/` | 開発の進め方に関する文書 |

未翻訳の求人を翻訳して保存するバッチは、`api/` の Artisan コマンド `batch:translate` である。エンティティやマイグレーションを変えるときは、バッチへの影響も確認する。

- 文書を増やさない。新しいファイルを作る前に、既存の文書に追記できないかを考える。
- 置き場所は次の表に限る。`README.md` は対象外である。

| 場所 | 用途 |
|---|---|
| `AGENTS.md`（ルート） | 規約の正本。Codex は直接、Claude Code は `CLAUDE.md` 経由で読む |
| `CLAUDE.md`（ルート） | Claude Code 固有の事項のみ。`AGENTS.md` を読み込む |
| `docs/` | 詳細な文書。`AGENTS.md` から参照して読ませる |
| `.github/` | GitHub が読むもの |
| `.claude/`、`.codex/` | ツール固有の設定のみ。規約や文書は置かない |

`.claude/` と `.codex/` に規約や文書を置かないのは、同じ内容が2か所になり、必ずずれるためである。設定はツールごとに内容が異なるため、重複しない。

## レイヤーの責務

`api/app/` は次の4層に分ける。

| 層 | 置くもの | 依存してよい先 |
|---|---|---|
| `Console` | Artisan コマンド | `Application/Contracts`、`Domain` の例外の型 |
| `Http` | ルートから呼ばれるコントローラ、FormRequest、ミドルウェア | `Application/Contracts`、定数を持つ `Domain/Entities` |
| `Application` | ユースケース（`UseCases`）とそのインターフェース（`Contracts`） | `Domain`、ページネータと `ModelNotFoundException` の型 |
| `Domain` | エンティティ（`Entities`）、リポジトリと外部サービスのインターフェース（`Repositories`、`Services`） | どの層にも依存しない |
| `Infrastructure` | リポジトリと外部サービスの実装（`Repositories`、`Services`） | `Domain` |

- コントローラは `api/app/Http/Controllers/` に置く。
- コントローラはユースケースのインターフェースを呼ぶ。クエリを書かず、リポジトリを直接呼ばない。
- ユースケースはリポジトリのインターフェースを呼ぶ。HTTP のリクエストとレスポンスを知らない。
- クエリと永続化、外部 API の呼び出しは `Infrastructure` に書く。
- インターフェースと実装の対応は `AppServiceProvider` に登録する。
- エンティティは Eloquent モデルであり、`Domain` は Eloquent とページネータの型に依存している。この依存と、表に挙げた `Application` の依存は、現状の設計として認める。
- モデルは `api/app/Domain/Entities` に置き、`app/Models` は作らない。テストでユーザーを作るときは `UserFactory::new()` を使う（`User` は `HasFactory` を使っていないため、`User::factory()` は呼べない）。`php artisan make:model` は `Domain/Entities/Xxx` のように指定する（名前だけだと `app/` 直下に作られる）。

## 命名

| 対象 | 形式 | 例 |
|---|---|---|
| ユースケース | `XxxUseCase` と `XxxUseCaseInterface` | `JobUseCase` |
| リポジトリ | `XxxRepository` と `XxxRepositoryInterface` | `JobRepository` |
| FormRequest | 操作と対象と `Request` | `CreateUserRequest` |
| メソッド、変数 | camelCase | `getJobById` |
| 定数 | 大文字とアンダースコア | `RELATE_DISPLAY_LIMIT` |
| テーブル、カラム、JSON のキー | snake_case（テーブルは複数形） | `item_tags`、`contract_type` |

整形は `api/.editorconfig` に従う。整形のツールは未導入である（#17）。静的解析は `composer analyse` で、PHPDoc の欠落と「コメント」の規約の一部も検査する。検査の範囲は `docs/development.md` にある。`api/phpstan-baseline.neon` には導入前からある `//` コメントだけを記録し、指摘を追加しない。

## コメント

- `//` を使わず、`/** */` 形式で書く。1行でも同じ形式にする。PHP、JavaScript、CSS のすべてに適用する。
- `=====` や `--- 見出し ---` のような記号の区切り装飾を入れない。
- コードから読み取れないこと（理由、前提、制約）を書く。
- PHPDoc の型は波括弧で囲まない（`@param string $email`）。
- PHPDoc のクラス名は `use` して短い名前で書き、`\` で始まる名前を書かない。
- シグネチャを繰り返すだけの PHPDoc は書かない（型を宣言した昇格記法のコンストラクタなど）。
- コードを変えたら、コメントの `@return` や `@throws` も合わせる。
- 既存の `//` コメントは、依頼されていなければ書き換えない。

## テスト

| 種類 | 置き場所 | 対象 |
|---|---|---|
| Unit | `api/tests/Unit` | ユースケースなど。リポジトリはモックする |
| Feature | `api/tests/Feature` | API のリクエストとレスポンス。認証ありと認証なしの両方を確認する |

- ファイル名は `XxxTest.php` にする。
- 外部 API はモックする。テストから実際に呼ばない。
- バッチのテストも上の表に従う。コマンドは Feature に置く。
- テストは MySQL の専用データベース `global_job_test` で実行し（`api/phpunit.xml`）、CI は `.github/workflows/test.yml` で定義している。実行手順は `docs/development.md` に従う。このファイルがないブランチでは、実行環境が未整備である（#7）。
- 実行していないテストを、通ったと報告しない。実行できない場合は、その理由を書く。

## やってはいけないこと

- 存在しないカラム、クラス、設定、コマンドを前提にする。使う前にマイグレーション、`composer.json`、設定ファイルで確認する。
- 依存パッケージを無断で追加、更新する。
- 既存のマイグレーションを無断で書き換える。スキーマの変更は新しいマイグレーションで行う。
- `env()` を `config/` の外で呼ぶ。
- `.env`、API キー、トークンなどの秘密情報や個人情報を、コミット、ログ、Pull Request に含める。
- テストを通すために、テストを削除、無効化、弱体化する。
- `develop` と `main` に直接 push する。
