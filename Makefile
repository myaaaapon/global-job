.DEFAULT_GOAL := help

# 手元ではコンテナ内で実行する。CI は DOCKER=0 を指定し、用意した PHP と Node.js で直接実行する
ifeq ($(DOCKER),0)
API := cd api &&
WEB := cd web &&
CHECK_WEB := cd web &&
else
API := docker compose run --rm --no-deps app
WEB := docker compose run --rm --no-deps web
CHECK_WEB := docker compose run --rm --no-deps web-check
endif

.PHONY: help up down reset logs seed fresh test analyse format translate schedule check check-api check-web check-ports install-api env key

help: ## コマンドの一覧を表示する
	@awk 'BEGIN { FS = ":.*## " } /^[a-z-]+:.*## / { printf "  make %-10s %s\n", $$1, $$2 }' $(MAKEFILE_LIST)

up: check-ports env ## api と web を起動する (依存の導入とマイグレーションを含む)
	docker compose build
	@$(MAKE) install-api key
	docker compose up -d --wait
	docker compose exec app php artisan migrate
	@echo "画面: http://localhost:$${WEB_PORT:-3000}/jobs"
	@echo "API: http://localhost:$${APP_PORT:-8000}/api/jobs"

down: ## 停止する (DB のデータは残る)
	docker compose down

reset: ## 停止し、DB のデータと導入済みの node_modules を消す
	docker compose down -v

logs: ## api と web のログを表示し続ける
	docker compose logs -f app web

seed: ## 空の DB にデータを入れる (一度だけ)
	docker compose exec app php artisan db:seed

fresh: ## DB を作り直してデータを入れる (既存のデータは消える)
	docker compose exec app php artisan migrate:fresh --seed

test: ## api のテストを実行する
	$(API) php artisan test

analyse: ## api の静的解析を実行する
	$(API) composer analyse

format: ## web を整形する (make up の後に実行する)
	$(WEB) npm run format -- --write

translate: ## 翻訳バッチを実行する (料金がかかる。件数は LIMIT=1 のように指定する)
	docker compose exec app php artisan batch:translate $(if $(LIMIT),--limit=$(LIMIT))

schedule: ## スケジューラを手元で動かす (キーがあれば毎時の翻訳で料金がかかる)
	docker compose exec app php artisan schedule:work

check: ## CI と同じ検査を同じ順序で実行する
	@$(MAKE) check-api
	@$(MAKE) check-web

# composer audit の既知の advisory は #63 で扱うため、報告だけにして失敗させない
check-api: ## api の検査だけを実行する
	$(API) composer validate
	@$(MAKE) install-api env key analyse test
	-$(API) composer audit --locked

check-web: ## web の検査だけを実行する
	$(CHECK_WEB) npm ci
	$(CHECK_WEB) npm run format -- --check
	$(CHECK_WEB) npm run lint
	$(CHECK_WEB) npm run typecheck
	$(CHECK_WEB) npm run build
	$(CHECK_WEB) npm test

install-api:
	$(API) composer install --no-interaction --prefer-dist --no-progress

# 手元の設定を上書きしないように、ないときだけ作る
env:
	@test -f api/.env || cp api/.env.example api/.env

key:
	@grep -q '^APP_KEY=.' api/.env || ($(API) php artisan key:generate)

# 他のプロセスが使うポートでも Docker は起動に成功することがあり、その場合 URL は別のアプリを開く
check-ports:
	@for entry in app:8000:$${APP_PORT:-8000}:APP_PORT db:3306:$${DB_FORWARD_PORT:-3306}:DB_FORWARD_PORT web:3000:$${WEB_PORT:-3000}:WEB_PORT; do \
		IFS=:; set -- $$entry; unset IFS; \
		[ "$$(docker compose port $$1 $$2 2>/dev/null)" = "127.0.0.1:$$3" ] && continue; \
		if command -v lsof >/dev/null && lsof -nP -iTCP:$$3 -sTCP:LISTEN >/dev/null; then \
			echo "$$3 番ポートは使用中。make up $$4=<空きポート> で指定する。"; exit 1; \
		fi; \
	done
