## Pharenos — dev tasks. Run `make help` for the list.
## Symfony/PHP targets run on the host and reach the Docker services through their
## published ports (database 127.0.0.1:3308, Mailpit 127.0.0.1:1027) — see .env / .env.dev.

CONSOLE = php bin/console
PHP_CS_FIXER = vendor/bin/php-cs-fixer
TWIG_CS_FIXER = vendor/bin/twig-cs-fixer
PHPSTAN = vendor/bin/phpstan
PHPUNIT = vendor/bin/phpunit
ESLINT = node_modules/.bin/eslint
PRETTIER = node_modules/.bin/prettier

# Compose auto-loads compose.yaml + compose.override.yaml. Passing -f disables that, so when a
# git-ignored compose.local.yaml exists (per-developer overrides: ports, project name) all three
# have to be listed explicitly.
COMPOSE_FILES = $(if $(wildcard compose.local.yaml),-f compose.yaml -f compose.override.yaml -f compose.local.yaml)
DOCKER_COMPOSE = docker compose $(COMPOSE_FILES)

.DEFAULT_GOAL := help

.PHONY: help
help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | sort | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-20s\033[0m %s\n", $$1, $$2}'

## —— Setup ————————————————————————————————————————————————————————
.PHONY: install
install: hooks ## Install PHP + JS dependencies and the git hooks
	composer install
	npm install

.PHONY: hooks
hooks: ## Install the versioned git hooks (pre-commit linters)
	git config core.hooksPath tools/git-hooks

## —— Docker (local dev) ————————————————————————————————————————————
.PHONY: up
up: ## Start the dev stack (FrankenPHP + worker + MariaDB + Node + Adminer + Mailpit)
	$(DOCKER_COMPOSE) up -d --build

.PHONY: down
down: ## Stop the dev stack
	$(DOCKER_COMPOSE) down

.PHONY: logs
logs: ## Tail the dev stack logs
	$(DOCKER_COMPOSE) logs -f

.PHONY: sh
sh: ## Open a shell in the FrankenPHP container
	$(DOCKER_COMPOSE) exec frankenphp sh

.PHONY: stripe-listen
stripe-listen: ## Forward Stripe test webhooks to the app (needs STRIPE_SECRET_KEY in .env.local)
	$(DOCKER_COMPOSE) --profile stripe up stripe

## —— Symfony ———————————————————————————————————————————————————————
.PHONY: cc
cc: ## Clear the Symfony cache
	$(CONSOLE) cache:clear

.PHONY: worker
worker: ## Consume Messenger messages on the host (the `worker` container does it under Docker)
	$(CONSOLE) messenger:consume --all --exclude-receivers=failed -vv

## —— Database (migrations only — never schema:update) ——————————————
.PHONY: migration
migration: ## Generate a migration from the entity mapping (review the SQL, update the DBML!)
	$(CONSOLE) make:migration --no-interaction

.PHONY: db-migrate
db-migrate: ## Apply pending migrations
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

.PHONY: db-fixtures
db-fixtures: ## Load the fixtures (dev dataset)
	$(CONSOLE) doctrine:fixtures:load --no-interaction

.PHONY: db-reset
db-reset: ## Drop, recreate, migrate and load fixtures (dev only)
	$(CONSOLE) doctrine:database:drop --force --if-exists
	$(CONSOLE) doctrine:database:create
	$(MAKE) db-migrate db-fixtures

.PHONY: db-test
db-test: ## Prepare the test database (create + migrate)
	$(CONSOLE) doctrine:database:create --if-not-exists --env=test
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration --env=test

## —— Assets (Webpack Encore) ———————————————————————————————————————
.PHONY: assets
assets: ## Build front assets (production)
	npm run build

.PHONY: watch
watch: ## Rebuild front assets on change
	npm run watch

## —— Linting / static analysis —————————————————————————————————————
.PHONY: php-cs-fixer
php-cs-fixer: ## Check PHP code style (@Symfony + strict types)
	$(PHP_CS_FIXER) fix --dry-run --diff

.PHONY: php-cs-fixer-fix
php-cs-fixer-fix: ## Fix PHP code style
	$(PHP_CS_FIXER) fix

.PHONY: twig-cs-fixer
twig-cs-fixer: ## Check Twig code style
	$(TWIG_CS_FIXER) lint

.PHONY: twig-cs-fixer-fix
twig-cs-fixer-fix: ## Fix Twig code style
	$(TWIG_CS_FIXER) lint --fix

.PHONY: lint
lint: ## Check JS/CSS (ESLint + Prettier)
	$(ESLINT) assets
	$(PRETTIER) --check "assets/**/*.{js,css}"

.PHONY: format
format: ## Autofix JS/CSS (ESLint --fix + Prettier --write)
	$(ESLINT) assets --fix
	$(PRETTIER) --write "assets/**/*.{js,css}"

.PHONY: phpstan
phpstan: ## Static analysis (PHPStan level 8 + Symfony/Doctrine extensions)
	$(CONSOLE) cache:warmup --env=dev -q
	$(PHPSTAN) analyse --memory-limit=1G

.PHONY: lint-symfony
lint-symfony: ## Symfony linters: Twig, YAML, container, Doctrine mapping
	$(CONSOLE) lint:twig templates
	$(CONSOLE) lint:yaml config --parse-tags
	$(CONSOLE) lint:container
	$(CONSOLE) doctrine:schema:validate --skip-sync

.PHONY: audit
audit: ## Known-vulnerability audit of PHP and JS dependencies
	composer audit
	npm audit --audit-level=high

.PHONY: lint-all
lint-all: php-cs-fixer twig-cs-fixer lint lint-symfony phpstan ## Run every linter + static analysis

## —— Tests —————————————————————————————————————————————————————————
.PHONY: phpunit
phpunit: ## Run the PHPUnit suite (use TEST=path for a subset)
	$(PHPUNIT) $(if $(TEST),$(TEST),)

.PHONY: e2e
e2e: ## Run the Playwright E2E suite (headless)
	$(CONSOLE) cache:clear --env=test --no-debug
	# Rate limiter state (sign-up, login) lives in var/share: reset it so repeated runs aren't throttled.
	rm -rf var/share/test
	npx playwright test

.PHONY: test-hooks
test-hooks: ## Test the Claude Code hook that keeps the coder agent out of tests/
	bash .claude/hooks/protect-tests.test.sh

.PHONY: ci
ci: lint-all test-hooks phpunit e2e ## Everything the CI runs (except the audit)
