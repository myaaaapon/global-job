# 開発環境

環境構築の手順は [README](../README.md) にある。コマンドの一覧は `make help` で表示する。定義は `Makefile` にある。

## 構成

| サービス | 内容 | 手元からの接続先 |
|---|---|---|
| `app` | PHP 8.1 の組み込みサーバーと composer | http://localhost:8000 |
| `db` | MySQL 8.4 (utf8mb4) | 127.0.0.1:3306 |
| `web` | Node.js 24 で動く Next.js の開発サーバー | http://localhost:3000 |

DB のデータは名前付きボリューム `global-job_db-data` に残る。`compose.yaml` に書いた DB のパスワードは手元の開発専用である。

`app` と `web` はコンテナ内で root (uid 0) として動く。コンテナが作る `api/vendor/`、`api/storage/logs/`、`api/bootstrap/cache/`、`web/next-env.d.ts` などのファイルは root 所有になる。Linux のホストではホスト側の所有者も root になり、手元で編集や削除ができなくなる (Linux では未確認)。その場合は `sudo chown -R "$(id -u):$(id -g)" api web` で戻す。

## テストと静的解析

テストはメモリ上の SQLite で実行し、`api/.env` の DB には接続しない。接続先は `api/phpunit.xml` で指定している。「テストはインメモリの SQLite でのみ実行する」と表示されて止まる場合は、設定キャッシュが残っているので `docker compose exec app php artisan config:clear` を実行する。

静的解析の設定は `api/phpstan.neon` にある。レベルは 2 である。レベル 3 の指摘は 1 件で、コードの修正が要るため、上げる対応は #63 で扱う。

独自の検査 (`api/phpstan/`) が見るのは次のとおりである。理由や制約の書き漏れ、`array{}` のキーの誤りは検出できない。

- PHPDoc: 型宣言がないか `array`、`iterable`、`object`、`mixed`、ページネータ、コレクションのプロパティ。同じ条件の引数と戻り値には `@param` と `@return`、本体で `throw` するメソッドには `@throws`
- コメント: `/** */` 以外の形式、行頭の区切り装飾、PHPDoc の型の波括弧と `\` で始まる名前
- テーブル: snake_case の複数形。中間テーブルは単数形をアルファベット順に並べた名前
- カラム: 外部キーは単数形の名詞に `_id` を付け、`index()` か `unique()` を明示する。真偽値は `is_` か `has_`、日時は `_at`。金額に文字列の型を使わない
- モデル: 日付と小数のカラムの `$casts`。既定値と同じで省略できるリレーションの引数

テーブルとカラムは、`api/database/migrations` をメモリ上の SQLite で実行し、適用後の状態を検査する。開発用の DB には接続しない。直すときは新しいマイグレーションを追加し、`api/phpstan-baseline.neon` から該当の行を消す。消し忘れると `make analyse` が失敗する。意図して規約と違う形にする場合は、`api/phpstan.neon` の `namingExcludes` にテーブル名か `テーブル名.カラム名` を書く。

外部キーとみなすのは、制約があるカラムと、整数型の `_id` で名前に対応する別のテーブルがあるカラム (`users.status_id` は `user_statuses` に対応する)である。MySQL が制約に索引を自動で作る場合でも、明示を求める。中間テーブルとみなすのは、外部キー2つと `id`・日時だけを持ち、名前がその2つに由来するテーブルである。

SQLite で実行できないマイグレーションがあると、そのファイル名を示して失敗し、命名の検査は行われない。MySQL 固有の SQL、`fullText()`、`dropForeign()`、定義していない接続名が該当する。`dropColumn`、`renameColumn`、`renameIndex`、`change` は `doctrine/dbal` がないため実行できない。テストも SQLite でマイグレーションするため、同じ制約がある。

次の形は意図したものでも指摘するため、`namingExcludes` に書く。

- 金額の名前の JSON カラム (SQLite では文字列と区別できない)
- 外部キー2つだけを持ち、名前がその2つに由来する独立したテーブル (`quantity` などのカラムがない `order_items` など)

次は検出できない。

- テーブル名の末尾以外の単語の複数形と、`user_datas` のような不可算語の誤った複数形
- 外部キー以外のカラムを持つ中間テーブル、名前が2つの外部キーに由来しない中間テーブル、同じテーブルを2回参照する中間テーブル
- 制約がなく、整数型でないか、対応するテーブルがない `_id` カラム (uuid、`author_id`、`parent_id` など)
- 複合索引の2番目以降にしかないカラムの索引不足
- s で終わらない複数形や3文字以下の語の `_id` (`people_id` など)
- 金額の名前は、末尾が金額の語 (`price`、`salary`、`fee` など) か、その後に `min`、`max`、`from`、`to` が続く形だけを見る。`price_per_unit`、`cost_per_period`、`monthly_pay`、`price1` は対象外
- binary 型の金額
- 後から追加した外部キー制約 (SQLite が保持しない) で、`_id` で終わらないカラム
- `if (DB::getDriverName() === 'mysql')` のように、SQLite で実行されない分岐の中の変更
- モデルがないテーブルと、アクセサを持つカラムの `$casts`
- リレーションの引数は、morph 系、名前付き引数、値が定数でない引数、trait、無名関数、抽象クラス、継承先があるモデル、`$this` 以外の変数での呼び出し、大文字と小文字が違うメソッド名

対象は `api/app`、`api/phpstan`、`api/database/migrations` だけである。`tests`、`database` の残り、`routes`、`config` は、導入前からの違反 (Laravel の雛形を含む) が多いため外している。広げる対応は #63 で扱う。

## 翻訳バッチ

`batch:translate` は、求人がまだない取得結果 (`job_imports`) を古い順に選び、応答 (`payload`) の題名と仕事内容を OpenAI API で日本語にして `job_postings` に保存する。職種とタグも API に選ばせるが、決まった職種にない値は「その他」にし、タグは登録済みの `tags` から5個までを付ける。採用しなかった件数はログに残る。会社名、勤務地、報酬、契約形態、公開日は、API を使わずに応答から取り出す。勤務地の国と地域は ISO 3166 のコードにし、変換できないものは元の表記だけを残す。応答の読み取りは取得元の形ごとに必要で、今は USAJOBS (`UsaJobsPayloadParser`) だけがある。1回の上限は 10 件で、`--limit` で変えられる。

実行には `api/.env` の `OPENAI_API_KEY` が必要で、呼び出すと料金がかかる。モデルは `OPENAI_MODEL` で変えられる (既定は `gpt-3.5-turbo`。このモデルが現在も提供されているかは未確認)。`db:seed` 後の DB には未翻訳の行が含まれるため、キーを設定して実行するとシードのデータが送られる。

```sh
make translate LIMIT=1
docker compose exec app php artisan schedule:list
```

スケジューラには毎時の実行を登録している。サーバーでは cron に次の1行だけを置く (`/path/to/global-job` は配置先に置き換える)。

```
* * * * * cd /path/to/global-job/api && php artisan schedule:run >> /dev/null 2>&1
```

開発環境のコンテナは cron を動かさない。定期実行を手元で確かめるときは `make schedule` を使う。

求人の原文は外部の入力として扱う。指示の上書きを試みる言い回しがある原文は、API に送らず失敗にする。ゼロ幅文字などの不可視の文字は、取り除いてから送る。どちらも `job_imports.suspicious_input_reason` に理由 (`instruction_override`、`invisible_characters`) が残り、理由ごとに件数を数えられる。検知は補助で、多くの方法で迂回できる。防御の本体は出力の検証である。言い回しの検知は網羅できず、誤検知もある。`instruction_override` の行は、`translation_failed_at` を NULL に戻しても再び失敗する。

翻訳できなかった行 (応答 `payload` から題名、仕事内容、会社名を読み取れない、翻訳結果に想定外のキーや型がある、タグが 30 個を超える、題名が長すぎるか URL がある、応答から取り出した会社名、勤務地、報酬の表記が 255 文字を超えるか URL がある (この場合は API を呼ばない)、仕事内容に日本語の文字がない、応答が JSON でない、本文が空 (`content` が null)、題名か仕事内容がない、400 のエラーコードが `context_length_exceeded`、`content_policy_violation`、`content_filter`、`invalid_prompt`) は `job_imports.translation_failed_at` に日時が入り、対象から外れる。理由は `translation_failure_reason` に残る。もう一度試すときは `translation_failed_at` を NULL に戻す。API の呼び出し自体に失敗した場合 (上に挙げた以外のエラーを含む) は記録せずに中断し、次の実行でやり直す。同じ行が原因で失敗し続けると、後続は進まない。原因はログ (`api/storage/logs/laravel.log`) に残る。

## スキーマの作り直し

2026年12月にテーブルを設計し直し、それ以前のマイグレーションは削除した。古いスキーマの DB には `make up` のマイグレーションを適用できないため、`make fresh` で作り直す (データは消える)。

## 複数の clone や worktree で使う場合

プロジェクト名は `global-job` に固定しているため、別の場所で `make up` すると同じコンテナと DB ボリュームを取り合う。分けるには `COMPOSE_PROJECT_NAME` を指定し、ポートも差し替える。以後のコマンドにも同じ指定が要るので、シェルで export しておく。

```sh
export COMPOSE_PROJECT_NAME=global-job-2 APP_PORT=8001 DB_FORWARD_PORT=3307 WEB_PORT=3001
make up
```

## web (フロントエンド)

`web/` は Next.js の画面である。`web` サービスで動き、ファイルを保存すると画面に反映される。まだ API には接続せず、`web/src/lib/mock/` のデータを表示する。

`node_modules` と `.next` は名前付きボリュームに置き、手元と共有しない。依存はコンテナの起動時に `npm ci` で入れるため、`web/package-lock.json` が変わったら `make down` してから `make up` する。

CI は `Makefile` の `check-api`、`audit`、`check-web` を `DOCKER=0` で呼ぶ。手元の `make check` は同じコマンドを同じ順序でコンテナ内で実行する。違いは、手元では `api/.env` と `APP_KEY` があれば作り直さないことである。

### 構成の選定

| 項目 | 選んだもの | 理由と、選ばなかったもの |
|---|---|---|
| パッケージマネージャ | npm | Node.js に同梱され、手元と CI に追加の導入が要らない。パッケージが1つなので pnpm や yarn の利点が小さい |
| ビルド | Next.js 内蔵 (Turbopack) | 単独の Vite 構成にする理由がない |
| 型 | TypeScript `strict` と `noUncheckedIndexedAccess` | 7 系は typescript-eslint が未対応。6.0 は対応範囲内だがこの構成で確かめていないため 5.9 を使う |
| 検査と整形 | ESLint、Stylelint、Prettier | Next.js の推奨ルールをそのまま使える。CSS の色と px の制限は Stylelint の標準ルールで書ける。Biome では Next.js 固有のルールと CSS の制限がそろわない |
| CSS | CSS Modules とカスタムプロパティ | 画面モックのトークンをそのまま使える。Tailwind はトークンの移し替えが要り、SCSS はカスタムプロパティで足りるため入れない |

ESLint は 9 系に固定している。`eslint-config-next` が含むプラグインが 10 系に対応していないためである。色を書けるのは `web/src/styles/tokens.css` だけで、px は境界線の線幅とフォーカス枠にだけ使える。Stylelint で次は検査しない。

- rem や em の直書き。寸法はトークンにない値 (列の幅など) がある
- TSX の `style` 属性。Stylelint は CSS だけを読む。いまは使っていない

非会員に返さない値は、`import 'server-only'` を付けたモジュール (`lib/api/jobs.ts`、`lib/mock/jobs.ts`) だけが持つ。クライアント部品と共有する定数と型は `lib/api/filters.ts` に置く。
