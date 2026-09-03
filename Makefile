.PHONY: help build up down restart logs shell db-shell redis-shell \
        install migrate seed fresh queue schedule test lint lint-fix bootstrap backup restore

COMPOSE := docker compose --env-file src/.env -f docker-compose.yml -f docker-compose.dev.yml

help:
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | \
		awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-15s\033[0m %s\n", $$1, $$2}'

build: ## Build Docker images
	$(COMPOSE) build --no-cache

up: ## Start all containers
	$(COMPOSE) up -d

down: ## Stop containers
	$(COMPOSE) down

restart: ## Restart containers
	$(COMPOSE) restart

logs: ## Tail logs
	$(COMPOSE) logs -f

shell: ## Bash in app container
	$(COMPOSE) exec app sh

db-shell: ## psql shell
	$(COMPOSE) exec db psql -U furniture -d furniture

redis-shell: ## redis-cli
	$(COMPOSE) exec redis redis-cli

install: ## composer install + key:generate + migrate
	$(COMPOSE) exec app composer install --no-interaction
	$(COMPOSE) exec app php artisan key:generate
	$(COMPOSE) exec app php artisan migrate

migrate: ## Run new migrations
	$(COMPOSE) exec app php artisan migrate

seed: ## Run seeders
	$(COMPOSE) exec app php artisan db:seed

fresh: ## Drop + migrate + seed
	$(COMPOSE) exec app php artisan migrate:fresh --seed

queue: ## Start queue worker
	$(COMPOSE) exec app php artisan queue:work --tries=3 --backoff=5

schedule: ## Run scheduler once
	$(COMPOSE) exec app php artisan schedule:run

test: ## Run test suite
	$(COMPOSE) exec app php artisan test

lint: ## Laravel Pint check
	$(COMPOSE) exec app ./vendor/bin/pint --test

lint-fix: ## Laravel Pint fix
	$(COMPOSE) exec app ./vendor/bin/pint

backup: ## Export local PostgreSQL data to backups/
	./scripts/backup-local.sh

restore: ## Restore FILE=backups/<file>.dump into local PostgreSQL (destructive)
	@test -n "$(FILE)" || (echo "Usage: make restore FILE=backups/<file>.dump" && exit 1)
	./scripts/restore-local.sh "$(FILE)"
