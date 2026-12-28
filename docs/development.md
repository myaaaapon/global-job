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

対象は `api/app` と `api/phpstan` だけである。`tests`、`database`、`routes`、`config` は、導入前からの違反 (Laravel の雛形を含む) が多いため外している。広げる対応は #63 で扱う。

## 求人の取得

`batch:fetch-jobs` は、`api/config/job_sources.php` の取得元から Greenhouse と Lever の公開 API で求人を取得し、`jobs` に保存する。キーは要らない。定期実行には登録していない。

```sh
make fetch
```

取得元を差し替えるときは、同じファイルの `sources` を変える。接続できるのは `allowed_hosts` のホストへの https だけで、リダイレクトは追わない。展開後の応答が 10MiB を超えるか、転送全体が 30 秒で終わらない取得元は失敗にする。応答は1件ずつ読み、256KiB を超える求人は保存しない。応答が途中で壊れている場合は、そこまでの求人を保存して取得元を失敗にする。

`jobs` には、取得元と外部 ID の組を一意にして保存する。取得し直すと追加せずに更新する。原典の URL は `url`、取得元は `site_id`、最初に取得した日時は `created_at`、取得元で最後に確認した日時は `last_seen_at` である。取得元から消えた求人は削除しないため、表示するときは `last_seen_at` で除く。`content` は見出しと本文をつないだ原文、`raw_payload` は応答の求人1件分の JSON である。`html_tags` は作らないため、取得した求人は翻訳バッチの対象にならず、画面や API にも出ない。

`raw_payload` には、`JobBoardClient` に列挙した項目だけを、入れ子も含めて残す (`metadata` は捨てる)。残した文字列と `content` からは、次の形を `[削除]` に置き換える。

- `利用者@ドメイン.末尾` の形のメールアドレス
- `+` で始まり、数字が 7 から 15 桁の電話番号 (区切りは空白、`-`、ダッシュ、`.`、`/`、括弧)
- `tel:` の後の番号

文字参照 (5 重まで)、不可視の文字、全角、`%` 符号化、コメントや `span` などの語中に置けるタグは、読み替えて探す。次の形は残る。担当者の名前、国内形式の電話番号、`[at]` などの言い換え、`@` の前後の空白や改行、`div` などの要素をまたぐ形、画像の中の文字、ラテン文字と数字以外の利用者名。これ以外にも見落とす形はあり得るため、保存した本文は個人情報を含み得るものとして扱う。

リクエストは 1 秒以上の間隔を空け、接続の失敗、時間切れ、429、5xx は 2、4、8 秒待って 3 回まで送り直す。`Retry-After` は読まない。User-Agent は `global-job/1.0` である。

## 翻訳バッチ

`batch:translate` は、アイテムがまだない HTML タグを古い順に選び、求人の原文 (`jobs.content`) を OpenAI API で日本語にして `items` に保存する。1回の上限は 10 件で、`--limit` で変えられる。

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

求人の原文は外部の入力として扱う。指示の上書きを試みる言い回しがある原文は、API に送らず失敗にする。ゼロ幅文字などの不可視の文字は、取り除いてから送る。どちらも `html_tags.suspicious_input` に理由 (`instruction_override`、`invisible_characters`) が残り、理由ごとに件数を数えられる。検知は補助で、多くの方法で迂回できる。防御の本体は出力の検証である。言い回しの検知は網羅できず、誤検知もある。`instruction_override` の行は、`translation_failed_at` を NULL に戻しても再び失敗する。

翻訳できなかった行 (応答に想定外のキーや型がある、本文以外の項目が想定より長いか多い、1行の項目に URL がある、本文に日本語の文字がない、応答が JSON でない、本文が空 (`content` が null)、題名、本文、会社名がない、新しい会社の国がない、400 のエラーコードが `context_length_exceeded`、`content_policy_violation`、`content_filter`、`invalid_prompt`) は `html_tags.translation_failed_at` に日時が入り、対象から外れる。理由は `translation_failed_reason` に残る。もう一度試すときは `translation_failed_at` を NULL に戻す。API の呼び出し自体に失敗した場合 (上に挙げた以外のエラーを含む) は記録せずに中断し、次の実行でやり直す。同じ行が原因で失敗し続けると、後続は進まない。原因はログ (`api/storage/logs/laravel.log`) に残る。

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
