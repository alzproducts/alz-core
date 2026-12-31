.PHONY: git-hooks-check linear-id-check help install migrate db-reset-full seed-fake pint pint-test test test-changed test-integration test-seed-command test-redis test-docker capture-product-view-readers test-quickbooks-sandbox test-quick test-coverage coverage-html pest-mutate test-ai test-mutate lint lint-sequential lint-full fix analyse phparkitect deptrac tlint tlint-full psalm psalm-ci psalm-baseline psalm-baseline-check stan rector rector-dry-run refactor check ide-helper test-domain test-domain-coverage test-app test-app-coverage mutate-canary mutate-domain mutate-app pair unpair supabase-start supabase-stop supabase-status supabase-reset supabase-seed-users redis serve serve-admin db-up stack-down stack-logs pail

SHELL := bash
# intentional: macOS make 3.81 ignores .SHELLFLAGS (no -e, no pipefail), so join a step that must not run after a failure with &&, never ;
.SHELLFLAGS := -eu -o pipefail -c
.DELETE_ON_ERROR:
MAKEFLAGS += --warn-undefined-variables

ifeq ($(shell test -t 1 && echo true),true)
BLUE := \033[0;34m
GREEN := \033[0;32m
YELLOW := \033[1;33m
NC := \033[0m
else
BLUE :=
GREEN :=
YELLOW :=
NC :=
endif

CI ?= false
ALZ_ADMIN ?=
DB_RUN := bin/worktree-db
# intentional: a failed worktree check exits 75 rather than falling through to the main checkout's shared-Supabase branch.
IN_WORKTREE = { in_worktree="$$($(DB_RUN) --is-worktree)" || exit 75; [ "$$in_worktree" = 1 ]; }
# intentional: a recipe-line check, not $(error), so a worktree skips it; a worktree never reads ALZ_ADMIN (bin/supabase-pair).
REQUIRE_ALZ_ADMIN = [ -n "$(ALZ_ADMIN)" ] || { echo "ALZ_ADMIN not set: point it at a local alz-admin checkout, which owns the shared Supabase (a worktree needs none). Add to ~/.zshrc: export ALZ_ADMIN=/path/to/alz-admin" >&2; exit 1; }
PAIR := bin/supabase-pair
GIT_HOOKS_TEST := tests/Unit/Static/GitHooksInstalledTest.php
LINEAR_ID_TEST := tests/Unit/Static/LinearIdCommentTest.php
# intentional: the empty-suite flag is added only when TEST_ARGS is set (the offline dev image's `--exclude-group=repo-static`), so a missing guard file still fails a plain `make lint`.
GIT_HOOKS_ARGS := $(TEST_ARGS)$(if $(TEST_ARGS), --do-not-fail-on-empty-test-suite)

IN_DOCKER := $(shell test -f /.dockerenv && echo yes)

DOCKER_AVAILABLE := $(shell docker info > /dev/null 2>&1 && echo yes)

EXEC = php
COMPOSER = composer
# intentional: no process-count option. Pest hands it to each mutant's own run, which exits 2 on it, and counts that as a caught mutant.
# intentional: --no-coverage only stops phpunit.xml's Clover report, which every mutant run would write at about three times the CPU cost.
MUTATE_FLAGS = --mutate --parallel --no-coverage
MUTATE_PATH ?=

ifeq ($(CI),true)
	MODE = $(BLUE)[CI Mode]$(NC)
else ifeq ($(IN_DOCKER),yes)
	MODE = $(GREEN)[Container Mode]$(NC)
else ifneq ($(DOCKER_AVAILABLE),yes)
	MODE = $(YELLOW)[Native Mode - Docker unavailable]$(NC)
else
	MODE = $(GREEN)[Native Mode]$(NC)
endif

help: ## Show this help message
	@echo "$(GREEN)Available commands:$(NC)"
	@awk 'BEGIN {FS = ":.*##"; printf "\n"} /^[a-zA-Z_-]+:.*?##/ { printf "  $(BLUE)%-20s$(NC) %s\n", $$1, $$2 }' $(MAKEFILE_LIST)
	@echo ""
	@echo "Mode: $(MODE)"

# intentional: plain composer/php, never $(COMPOSER)/$(EXEC), so install stays native whatever the execution mode.
install: ## Set up a fresh clone or git worktree natively (.env, deps, git hooks, key; main checkout: Supabase, Redis, migrate)
	@$(IN_WORKTREE) || $(REQUIRE_ALZ_ADMIN)
	@bin/install-env
	composer install
	@bin/install-git-hooks
	@if grep -Eq "^APP_KEY=[\"']?[^\"'[:space:]]" .env; then \
		echo "APP_KEY already set; kept"; \
	else \
		php artisan key:generate; \
	fi
	@if $(IN_WORKTREE); then \
		echo "$(GREEN)Setup complete. Next: make db-up (this worktree's Postgres), then make test$(NC)"; \
	else \
		$(MAKE) supabase-start && $(MAKE) redis && php artisan migrate && \
		echo "$(GREEN)Setup complete. Next: make test$(NC)"; \
	fi

pint: ## Auto-fix code style with Pint
	@echo "$(MODE)"
	$(EXEC) vendor/bin/pint --parallel

pint-test: ## Test code style (dry-run)
	@echo "$(MODE)"
	$(EXEC) vendor/bin/pint --test --parallel

lint: ## Run parallel lint (Pint + PHPStan + PHPArkitect + Deptrac + TLint-fast + Linear-ID comments)
	@echo "$(MODE)"
	@rm -rf /tmp/alz-lint && mkdir -p /tmp/alz-lint
	@$(EXEC) vendor/bin/pint --test --parallel > /tmp/alz-lint/1-pint.txt 2>&1 & P1=$$!; \
	 $(EXEC) -d xdebug.mode=off vendor/bin/phpstan analyse > /tmp/alz-lint/2-phpstan.txt 2>&1 & P2=$$!; \
	 $(EXEC) -d xdebug.mode=off vendor/bin/phparkitect check > /tmp/alz-lint/3-phparkitect.txt 2>&1 & P3=$$!; \
	 $(EXEC) -d xdebug.mode=off vendor/bin/deptrac analyse --fail-on-uncovered --report-uncovered > /tmp/alz-lint/4-deptrac.txt 2>&1 & P4=$$!; \
	 (vendor/bin/tlint lint app/ && vendor/bin/tlint lint routes/) > /tmp/alz-lint/5-tlint.txt 2>&1 & P5=$$!; \
	 $(EXEC) vendor/bin/pest $(GIT_HOOKS_TEST) --no-coverage $(GIT_HOOKS_ARGS) > /tmp/alz-lint/6-git-hooks.txt 2>&1 & P6=$$!; \
	 $(EXEC) vendor/bin/pest $(LINEAR_ID_TEST) --no-coverage $(GIT_HOOKS_ARGS) > /tmp/alz-lint/7-linear-ids.txt 2>&1 & P7=$$!; \
	 E1=0; E2=0; E3=0; E4=0; E5=0; E6=0; E7=0; \
	 wait $$P1 || E1=$$?; wait $$P2 || E2=$$?; wait $$P3 || E3=$$?; wait $$P4 || E4=$$?; wait $$P5 || E5=$$?; wait $$P6 || E6=$$?; wait $$P7 || E7=$$?; \
	 echo "=== Pint ===" && cat /tmp/alz-lint/1-pint.txt; \
	 echo "=== PHPStan ===" && cat /tmp/alz-lint/2-phpstan.txt; \
	 echo "=== PHPArkitect ===" && cat /tmp/alz-lint/3-phparkitect.txt; \
	 echo "=== Deptrac ===" && cat /tmp/alz-lint/4-deptrac.txt; \
	 echo "=== TLint ===" && cat /tmp/alz-lint/5-tlint.txt; \
	 echo "=== Git hooks ===" && cat /tmp/alz-lint/6-git-hooks.txt; \
	 echo "=== Linear-ID comments ===" && cat /tmp/alz-lint/7-linear-ids.txt; \
	 rm -rf /tmp/alz-lint; \
	 [ $$E1 -eq 0 ] && [ $$E2 -eq 0 ] && [ $$E3 -eq 0 ] && [ $$E4 -eq 0 ] && [ $$E5 -eq 0 ] && [ $$E6 -eq 0 ] && [ $$E7 -eq 0 ]

git-hooks-check: ## Fail unless the pre-commit and pre-push hooks are registered (fix: make install)
	@echo "$(MODE)"
	$(EXEC) vendor/bin/pest $(GIT_HOOKS_TEST) --no-coverage $(GIT_HOOKS_ARGS)

linear-id-check: ## Fail when a code comment holds a Linear issue ID (fix: delete the ID or reword the comment)
	@echo "$(MODE)"
	$(EXEC) vendor/bin/pest $(LINEAR_ID_TEST) --no-coverage $(GIT_HOOKS_ARGS)

lint-sequential: ## Run sequential lint (Pint + PHPStan + PHPArkitect + Deptrac + TLint + Linear-ID comments)
	@echo "$(MODE)"
	@$(MAKE) pint-test
	@$(MAKE) analyse
	@$(MAKE) phparkitect
	@$(MAKE) deptrac
	@$(MAKE) tlint
	@$(MAKE) git-hooks-check
	@$(MAKE) linear-id-check

lint-full: ## Run full linting (Pint + PHPStan + PHPArkitect + Deptrac + TLint + Psalm)
	@echo "$(MODE)"
	@$(MAKE) pint-test
	@$(MAKE) analyse
	@$(MAKE) phparkitect
	@$(MAKE) deptrac
	@$(MAKE) tlint-full
	@$(MAKE) git-hooks-check
	@$(MAKE) linear-id-check
	@$(MAKE) psalm

fix: ## Auto-fix code style with Pint
	@echo "$(MODE)"
	@$(MAKE) pint

analyse: ## Run PHPStan Level max static analysis
	@echo "$(MODE)"
	$(EXEC) -d xdebug.mode=off vendor/bin/phpstan analyse

phparkitect: ## Run PHPArkitect architecture checks
	@echo "$(MODE)"
	$(EXEC) -d xdebug.mode=off vendor/bin/phparkitect check

deptrac: ## Run Deptrac layer dependency analysis (strict: fails on uncovered)
	@echo "$(MODE)"
	$(EXEC) -d xdebug.mode=off vendor/bin/deptrac analyse --fail-on-uncovered

tlint: ## Run TLint on app/ + routes/ (fast, ~2s)
	@echo "$(MODE)"
	vendor/bin/tlint lint app/ && vendor/bin/tlint lint routes/

tlint-full: ## Run TLint on entire codebase (~7s)
	@echo "$(MODE)"
	vendor/bin/tlint

# PHP_INI_SCAN_DIR=/dev/null prevents JIT segfaults on ARM64 macOS (PHP 8.4+): https://github.com/vimeo/psalm/issues/11310
# It breaks Linux and CI, where extensions load through the scan dir.
PSALM_ENV := $(if $(filter Darwin,$(shell uname -s)),PHP_INI_SCAN_DIR=/dev/null)

psalm: psalm-baseline-check ## Run Psalm taint analysis (skips the PHP ini scan dir on macOS)
	@echo "$(MODE)"
	$(PSALM_ENV) $(EXEC) -d xdebug.mode=off vendor/bin/psalm --taint-analysis

psalm-ci: psalm-baseline-check ## Run Psalm taint analysis (CI only - extensions loaded via ini scan dir)
	@echo "$(MODE)"
	$(EXEC) -d xdebug.mode=off vendor/bin/psalm --taint-analysis

# Psalm exits 2 when it adds findings to the baseline, so the check runs after that exit too.
psalm-baseline: ## Generate Psalm baseline for existing issues (never for a Tainted one)
	@echo "$(MODE)"
	$(PSALM_ENV) $(EXEC) -d xdebug.mode=off vendor/bin/psalm --taint-analysis --set-baseline=psalm-baseline.xml || [ $$? -eq 2 ]
	@$(MAKE) psalm-baseline-check

psalm-baseline-check: ## Fail when psalm-baseline.xml hides a security finding
	@! grep '<Tainted' psalm-baseline.xml || { echo "psalm-baseline.xml hides a Tainted finding: fix it or suppress it inline with its reason, then remove the entry"; exit 1; }

stan: ## Alias for analyse (PHPStan)
	@echo "$(MODE)"
	@$(MAKE) analyse

rector: ## Run Rector refactoring (apply changes)
	@echo "$(MODE)"
	$(EXEC) -d xdebug.mode=off vendor/bin/rector process

rector-dry-run: ## Preview Rector changes (dry-run)
	@echo "$(MODE)"
	$(EXEC) -d xdebug.mode=off vendor/bin/rector process --dry-run

refactor: ## Run Rector + Pint combo
	@echo "$(MODE)"
	@$(MAKE) rector
	@$(MAKE) fix

# intentional: three Pest runs. BypassFinals turns opcache off in every worker, so only the bypass-finals group (tests that
# mock a final class) runs with it (BYPASS_FINALS=1); single-run targets below keep it on for every test. The
# exclusive-database group drops every catalog view inside a transaction, which would block tests sharing the database.
test: ## Run Pest test suite (all layers, excludes integration, seed-command, list-parity, real-Slack, real-Redis and Docker tests; matches CI)
	@echo "$(MODE)"
	$(DB_RUN) $(EXEC) vendor/bin/pest --parallel --exclude-group=integration --exclude-group=seed-command --exclude-group=list-parity --exclude-group=slack --exclude-group=redis --exclude-group=docker --exclude-group=bypass-finals --exclude-group=exclusive-database --no-coverage --do-not-fail-on-empty-test-suite $(TEST_ARGS)
	BYPASS_FINALS=1 $(DB_RUN) $(EXEC) vendor/bin/pest --parallel --group=bypass-finals --exclude-group=integration --exclude-group=seed-command --exclude-group=list-parity --exclude-group=slack --exclude-group=redis --exclude-group=docker --exclude-group=exclusive-database --no-coverage --do-not-fail-on-empty-test-suite $(TEST_ARGS)
	$(DB_RUN) $(EXEC) vendor/bin/pest --group=exclusive-database --no-coverage --do-not-fail-on-empty-test-suite $(TEST_ARGS)

test-changed: ## Run only the tests changed since the merge-base with origin/HEAD, as the pre-push hook does (CI runs the full suite)
	@echo "$(MODE)"
	@config="$$(mktemp phpunit-changed.XXXXXX)" && trap 'rm -f "$$config"' EXIT && \
		bin/changed-tests --phpunit-config "$$config" && \
		if [ -s "$$config" ]; then \
			$(DB_RUN) $(EXEC) vendor/bin/pest --configuration="$$config" --parallel --processes=4 --no-coverage --do-not-fail-on-empty-test-suite --exclude-group=integration --exclude-group=seed-command --exclude-group=list-parity --exclude-group=slack --exclude-group=redis --exclude-group=docker --exclude-group=bypass-finals --exclude-group=exclusive-database $(TEST_ARGS) && \
			BYPASS_FINALS=1 $(DB_RUN) $(EXEC) vendor/bin/pest --configuration="$$config" --parallel --processes=4 --no-coverage --do-not-fail-on-empty-test-suite --group=bypass-finals --exclude-group=integration --exclude-group=seed-command --exclude-group=list-parity --exclude-group=slack --exclude-group=redis --exclude-group=docker --exclude-group=exclusive-database $(TEST_ARGS) && \
			$(DB_RUN) $(EXEC) vendor/bin/pest --configuration="$$config" --no-coverage --do-not-fail-on-empty-test-suite --group=exclusive-database $(TEST_ARGS); \
		fi

test-redis: ## Run the tests that need a live Redis (start it with make redis)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(DB_RUN) $(EXEC) vendor/bin/pest --group=redis --no-coverage $(TEST_ARGS)

test-docker: ## Run the tests that need a Docker daemon (verify's bench helpers against throwaway containers)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(EXEC) vendor/bin/pest --group=docker --no-coverage $(TEST_ARGS)

capture-product-view-readers: ## Regenerate ProductViewReadersParityTest's golden files at the baseline commit (Docker; review the fixture diff after)
	bin/capture-product-view-readers

test-integration: ## Run integration tests only (needs this checkout's database seeded by make db-reset-full; excludes real-Slack and QuickBooks sandbox tests)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(DB_RUN) $(EXEC) vendor/bin/pest --parallel --group=integration --exclude-group=slack --exclude-group=quickbooks-sandbox

test-quickbooks-sandbox: ## Run the QuickBooks sandbox tests against the realm in .env (connect first with php artisan quickbooks:connect)
	@echo "$(MODE)"
	$(DB_RUN) $(EXEC) vendor/bin/pest --configuration=phpunit-quickbooks-sandbox.xml --group=quickbooks-sandbox --no-coverage $(TEST_ARGS)

test-seed-command: ## Run the dev:seed-fake command tests (serial; needs this checkout's database, writes inside a rolled-back transaction)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(DB_RUN) $(EXEC) vendor/bin/pest --group=seed-command --no-coverage

test-quick: ## Run Domain tests only (fast, no external deps)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(EXEC) vendor/bin/pest --testsuite=Domain --parallel

test-domain: ## Run Domain layer tests (90%+ coverage target)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(EXEC) vendor/bin/pest --testsuite=Domain --parallel

test-domain-coverage: ## Run Domain tests with 90% coverage (Domain code only)
	@echo "$(MODE)"
	$(EXEC) -d xdebug.mode=coverage vendor/bin/pest --configuration=phpunit-domain.xml --coverage --min=90

test-app: ## Run Application layer tests (70%+ coverage target)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(DB_RUN) $(EXEC) vendor/bin/pest --testsuite=Application --parallel

test-app-coverage: ## Run Application tests with 70% coverage (App code only)
	@echo "$(MODE)"
	$(DB_RUN) $(EXEC) -d xdebug.mode=coverage vendor/bin/pest --configuration=phpunit-app.xml --coverage --min=70

test-coverage: ## Run Domain (90%) + Application (70%) coverage checks in parallel
	@echo "$(YELLOW)Running layer coverage checks in parallel...$(NC)"
	@$(MAKE) -j2 test-domain-coverage test-app-coverage
	@echo "$(GREEN)✓ All layer coverage thresholds passed (Domain 90%, Application 70%)$(NC)"

test-coverage-ci: ## Generate coverage.xml for CI/Codecov upload (all tests)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(DB_RUN) $(EXEC) -d xdebug.mode=coverage vendor/bin/pest --exclude-group=list-parity --exclude-group=quickbooks-sandbox --exclude-group=docker --coverage-clover=coverage.xml

coverage-html: ## Generate HTML coverage report (open coverage-report/index.html)
	@echo "$(MODE)"
	@mkdir -p coverage-report
	BYPASS_FINALS=1 $(DB_RUN) $(EXEC) -d xdebug.mode=coverage vendor/bin/pest --exclude-group=list-parity --exclude-group=quickbooks-sandbox --exclude-group=docker --coverage-html=coverage-report
	@echo "$(GREEN)Coverage report generated: coverage-report/index.html$(NC)"

pest-mutate: ## Run Pest mutation testing
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(DB_RUN) $(EXEC) -d xdebug.mode=off vendor/bin/pest $(MUTATE_FLAGS) --everything --covered-only --min=85 --exclude-group=quickbooks-sandbox --exclude-group=list-parity --exclude-group=docker

mutate-canary: ## Prove mutation runs still report a mutant no test catches (needs pcov)
	@echo "$(MODE)"
	$(EXEC) -d xdebug.mode=off vendor/bin/pest $(MUTATE_FLAGS) \
		--path=app/DevTools/MutationCanary --everything \
		tests/Unit/DevTools/MutationCanary/BoundaryCheckTest.php | bin/mutation-canary-check

mutate-domain: mutate-canary ## Run Pest mutation testing on Domain layer, or on MUTATE_PATH=<class file> alone (90%+ min score)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(EXEC) -d xdebug.mode=off vendor/bin/pest $(MUTATE_FLAGS) \
		--path=$(or $(MUTATE_PATH),app/Domain) \
		--ignore=app/Domain/Exceptions,app/Domain/**/Exceptions \
		--everything --min=90 \
		--testsuite=Domain --ignore-min-score-on-zero-mutations

mutate-app: mutate-canary ## Run Pest mutation testing on Application layer, or on MUTATE_PATH=<class file> alone (70%+ min score)
	@echo "$(MODE)"
	BYPASS_FINALS=1 $(DB_RUN) $(EXEC) -d xdebug.mode=off vendor/bin/pest $(MUTATE_FLAGS) \
		--path=$(or $(MUTATE_PATH),app/Application) \
		--covered-only --min=70 \
		--testsuite=Application --ignore-min-score-on-zero-mutations

test-ai: ## Validate AI-generated tests with mutation testing
	@echo "$(MODE)"
	@$(MAKE) test
	@$(MAKE) pest-mutate

test-mutate: ## Run full mutation testing suite
	@echo "$(MODE)"
	@$(MAKE) test
	@$(MAKE) mutate-domain
	@$(MAKE) mutate-app

migrate: ## Run database migrations
	@echo "$(MODE)"
	$(DB_RUN) $(EXEC) artisan migrate

# intentional: never calls supabase-start, which calls this target on a stopped stack.
# intentional: a worktree recreates only its own compose Postgres, never db:wipe, which leaves the shopwired schemas (database/AGENTS.md).
db-reset-full: ## Full reset of this checkout's database (auth + Laravel migrations + synthetic seed; worktree: its own or paired one); supabase-start also runs it on a stopped stack
	@echo "$(YELLOW)=== FULL DATABASE RESET ===$(NC)"
	@echo "$(YELLOW)This resets Supabase auth tables AND re-runs Laravel migrations + the synthetic seed.$(NC)"
	@echo ""
	@echo "$(YELLOW)Preflight: checking the seed guard and generating the seed (no writes)...$(NC)"
	@if $(IN_WORKTREE) && [ -e tmp/alz-admin-pair ]; then \
		$(DB_RUN) --destructive $(EXEC) artisan dev:seed-fake --dry-run && echo "" && \
		echo "$(YELLOW)Step 1/2: Resetting the paired alz-admin stack (auth tables, test users)...$(NC)" && \
		$(MAKE) supabase-reset && echo "" && \
		echo "$(YELLOW)Step 2/2: Migrating + running the synthetic seed...$(NC)" && \
		$(DB_RUN) --destructive $(EXEC) artisan dev:seed-fake && \
		bin/stack recreate; \
	elif $(IN_WORKTREE); then \
		$(DB_RUN) --destructive $(EXEC) artisan dev:seed-fake --dry-run && echo "" && \
		echo "$(YELLOW)Step 1/2: Recreating this worktree's Postgres empty (auth tables re-applied)...$(NC)" && \
		bin/stack db-reset && echo "" && \
		echo "$(YELLOW)Step 2/2: Migrating + running the synthetic seed...$(NC)" && \
		$(DB_RUN) --destructive $(EXEC) artisan dev:seed-fake; \
	else \
		$(DB_RUN) --destructive $(EXEC) artisan dev:seed-fake --dry-run && echo "" && \
		echo "$(YELLOW)Step 1/2: Resetting Supabase (auth tables, test users)...$(NC)" && \
		$(MAKE) supabase-reset && echo "" && \
		echo "$(YELLOW)Step 2/2: Migrating + running the synthetic seed...$(NC)" && \
		$(DB_RUN) --destructive $(EXEC) artisan dev:seed-fake; \
	fi
	@echo ""
	@echo "$(GREEN)Full database reset complete.$(NC)"
	@echo "$(GREEN)- Supabase auth tables: reset$(NC)"
	@echo "$(GREEN)- Test users: seeded$(NC)"
	@echo "$(GREEN)- Laravel tables: migrated$(NC)"
	@echo "$(GREEN)- Synthetic seed: applied (no sync jobs, no external calls)$(NC)"

seed-fake: ## Seed the synthetic, production-shaped data (add ARGS=--fresh to replace an existing seed)
	@$(DB_RUN) --destructive $(EXEC) artisan dev:seed-fake $(ARGS)

pair: ## Pair this worktree with an alz-admin worktree's own Supabase stack (WITH=<alz-admin worktree>)
	@[ -n "$(WITH)" ] || { echo "usage: make pair WITH=<alz-admin worktree>" >&2; exit 64; }
	@$(PAIR) pair "$(WITH)"

unpair: ## Remove this worktree's alz-admin pairing (its dev stack must be down: make stack-down)
	@$(PAIR) unpair

# intentional: only a stopped stack (exit 69) is started and reset; any other status failure stops here (D6).
supabase-start: ## Start the paired Supabase stack; a stopped stack is started then reset from empty (make db-reset-full)
	@$(IN_WORKTREE) || $(REQUIRE_ALZ_ADMIN)
ifneq ($(CI),true)
	@code=0; $(PAIR) status >/dev/null || code=$$?; \
	case $$code in \
		0) $(PAIR) env >/dev/null && echo "Supabase already running" ;; \
		69) $(PAIR) run -- pnpm supabase:start && $(MAKE) db-reset-full ;; \
		*) exit $$code ;; \
	esac
endif

supabase-stop: ## Stop the paired Supabase stack
	@$(PAIR) run -- pnpm exec supabase stop

supabase-status: ## Print the paired Supabase stack's status (JSON)
	@$(PAIR) status

supabase-reset: ## Reset the paired Supabase DB, regenerate types, seed test users
	@$(IN_WORKTREE) || $(REQUIRE_ALZ_ADMIN)
	@$(PAIR) env >/dev/null
	@echo "$(YELLOW)Running full Supabase reset...$(NC)"
	ALZ_CORE_PATH="$(CURDIR)" $(PAIR) run -- pnpm db:setup-local
	@echo "$(GREEN)Supabase reset complete. Database ready with test users.$(NC)"

supabase-seed-users: ## Seed test users only into the paired stack (no DB reset)
	@$(IN_WORKTREE) || $(REQUIRE_ALZ_ADMIN)
	@$(PAIR) env >/dev/null
	@echo "$(YELLOW)Seeding test users...$(NC)"
	$(PAIR) run -- bash -euo pipefail -c 'c="$$(pnpm exec tsx scripts/worktree-stack.ts coords)"; \
		url="$$(printf "%s\n" "$$c" | sed -n "s/^SUPABASE_URL=//p" | tail -n 1)"; \
		key="$$(printf "%s\n" "$$c" | sed -n "s/^SUPABASE_SECRET_KEY=//p" | tail -n 1)"; \
		[ -n "$$url" ] && [ -n "$$key" ] || { echo "the paired stack coordinates lack SUPABASE_URL or SUPABASE_SECRET_KEY" >&2; exit 1; }; \
		SUPABASE_URL="$$url" SUPABASE_SECRET_KEY="$$key" exec pnpm exec tsx scripts/seed-test-users.ts'
	@echo "$(GREEN)Test users seeded.$(NC)"

redis: ## Start Redis (compose.yaml; local Supabase provides PostgreSQL)
	docker compose up -d redis

redis-recreate: ## Recreate Redis container (fixes dropped host-port bindings)
	docker compose up -d --force-recreate redis

serve: ## Bring this worktree's stack up (app, Horizon worker, Redis; own Postgres, or the paired Supabase once make pair) and print its port
	bin/stack up

db-up: ## Start only this unpaired worktree's Postgres and migrate it (host Pest, migrate, seed); refused once paired
	bin/stack db-up

serve-admin: ## Bring the paired stack, this worktree's stack and the alz-admin dev server up (bin/stack up --admin; needs make pair)
	bin/stack up --admin

stack-down: ## Take this worktree's stack down (admin dev server, containers, volumes, network; keeps images: bin/stack down --images)
	bin/stack down

stack-logs: ## Follow the stack app's log (bin/stack logs <service> for another, bin/stack logs admin for the admin dev server)
	bin/stack logs

pail: ## Tail logs (respects LOG_LEVEL from .env, defaults to info)
	@LOG_LEVEL=$$(grep -E '^LOG_LEVEL=' .env 2>/dev/null | cut -d'=' -f2 | tr -d '"'"'" || echo "info"); \
	php artisan pail --timeout=0 --level=$${LOG_LEVEL:-info}

ide-helper: ## Generate IDE helper files
	@echo "$(MODE)"
	$(DB_RUN) $(EXEC) -d xdebug.mode=off artisan ide-helper:generate
	$(DB_RUN) $(EXEC) -d xdebug.mode=off artisan ide-helper:models --nowrite
	$(DB_RUN) $(EXEC) -d xdebug.mode=off artisan ide-helper:meta

check: ## Run all quality checks + tests
	@echo "$(MODE)"
	@$(MAKE) lint-full
	@$(MAKE) test

