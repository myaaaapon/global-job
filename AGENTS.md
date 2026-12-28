# AGENTS.md

AI コーディングエージェントがこのリポジトリで作業するときの規約である。作業を始める前に全体を読むこと。規約はこのファイルを正とする。

## 進め方

1. 着手前に対象の issue を読む。issue がなければ起票してから始める。
2. 仕様に曖昧な点や矛盾があれば、推測で進めずに質問する。
3. 1つの Pull Request では1つの issue を扱う。指示されていないリファクタリングはしない。
4. 変更後は [docs/review-checklist.md](docs/review-checklist.md) で自己点検する。
5. Pull Request はテンプレートに沿って書く。AI の提案を却下した箇所があれば、理由とともに記録する。
6. マージは人が判断する。エージェントはマージしない。

設計資料（要件定義、ER 図、API 設計、画面設計、技術選定）は [global-job-document](https://github.com/myaaaapon/global-job-document) にある。仕様と実装が食い違う場合は、どちらを正とするかを確認してから直す。

## 構成

| パス | 内容 |
|---|---|
| `api/` | 求人情報を提供する Laravel 8 の API |
| `batch/` | 未翻訳の求人を翻訳して保存するバッチ |
| `docs/` | 開発の進め方に関する文書 |

`batch/` は単体では動かない。`TranslateJobs.php` は `App\Console\Commands` 名前空間の Artisan コマンドで、`api/` の `App\Domain\Entities` に依存する。現状は実行できない（#14）。エンティティやマイグレーションを変えるときは、`batch/` への影響も確認する。

## レイヤーの責務

`api/app/` は次の4層に分ける。

| 層 | 置くもの | 依存してよい先 |
|---|---|---|
| `Http` | ルートから呼ばれるコントローラ、FormRequest、ミドルウェア | `Application/Contracts`、区分値の定数を持つ `Domain/Entities` |
| `Application` | ユースケース（`UseCases`）とそのインターフェース（`Contracts`） | `Domain` |
| `Domain` | エンティティ（`Entities`）とリポジトリのインターフェース（`Repositories`） | どの層にも依存しない |
| `Infrastructure` | リポジトリの実装（`Repositories`） | `Domain` |

- コントローラはユースケースのインターフェースを呼ぶ。クエリを書かず、リポジトリを直接呼ばない。
- ユースケースはリポジトリのインターフェースを呼ぶ。HTTP のリクエストとレスポンスを知らない。
- クエリと永続化は `Infrastructure` に書く。
- インターフェースと実装の対応は `AppServiceProvider` に登録する。
- エンティティは Eloquent モデルであり、`Domain` は Eloquent とページネータの型に依存している。この依存は現状の設計として認める。
- `app/Models` には Laravel の初期ファイルと同等のモデルが残っている。新しいクラスは追加せず、参照も増やさない。ただし `config/auth.php` は `App\Models\User` を参照しているため、認証まわりを変えるときは `App\Domain\Entities\User` との違いを確認する。

## 命名

| 対象 | 形式 | 例 |
|---|---|---|
| ユースケース | `XxxUseCase` と `XxxUseCaseInterface` | `JobUseCase` |
| リポジトリ | `XxxRepository` と `XxxRepositoryInterface` | `JobRepository` |
| FormRequest | 操作と対象と `Request` | `CreateUserRequest` |
| メソッド、変数 | camelCase | `getJobById` |
| 定数 | 大文字とアンダースコア | `RELATE_DISPLAY_LIMIT` |
| テーブル、カラム、JSON のキー | snake_case（テーブルは複数形） | `item_tags`、`contract_type` |

整形は `api/.editorconfig` に従う。整形と静的解析のツールは未導入である（#17）。

## コメント

- `//` を使わず、`/** */` 形式で書く。1行でも同じ形式にする。PHP、JavaScript、CSS のすべてに適用する。
- `=====` や `--- 見出し ---` のような記号の区切り装飾を入れない。
- コードから読み取れないこと（理由、前提、制約）を書く。
- PHPDoc の型は波括弧で囲まない（`@param string $email`）。
- コードを変えたら、コメントの `@return` や `@throws` も合わせる。
- 既存の `//` コメントは、依頼されていなければ書き換えない。

## テスト

| 種類 | 置き場所 | 対象 |
|---|---|---|
| Unit | `api/tests/Unit` | ユースケースなど。リポジトリはモックする |
| Feature | `api/tests/Feature` | API のリクエストとレスポンス。認証ありと認証なしの両方を確認する |

- ファイル名は `XxxTest.php` にする。
- 外部 API はモックする。テストから実際に呼ばない。
- `batch/` のテストの置き場所は未定である（#14 で決める）。
- 現状のテストは Laravel の初期ファイルのみで、テスト基盤と CI は未導入である（#10）。実行環境も未整備である（#7）。
- 実行していないテストを、通ったと報告しない。実行できない場合は、その理由を書く。

## やってはいけないこと

- 存在しないカラム、クラス、設定、コマンドを前提にする。使う前にマイグレーション、`composer.json`、設定ファイルで確認する。
- 依存パッケージを無断で追加、更新する。
- 既存のマイグレーションを無断で書き換える。スキーマの変更は新しいマイグレーションで行う。
- `env()` を `config/` の外で呼ぶ。
- `.env`、API キー、トークンなどの秘密情報や個人情報を、コミット、ログ、Pull Request に含める。
- テストを通すために、テストを削除、無効化、弱体化する。
- `develop` と `main` に直接 push する。
