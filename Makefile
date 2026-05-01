.PHONY: help build up down restart logs shell db-shell redis-shell \
        install migrate seed fresh queue schedule test lint lint-fix bootstrap

help:
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | \
		awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-15s\033[0m %s\n", $$1, $$2}'

build: ## Build Docker images
	docker compose build --no-cache

up: ## Start all containers
	docker compose up -d

down: ## Stop containers
	docker compose down

restart: ## Restart containers
	docker compose restart

logs: ## Tail logs
	docker compose logs -f

shell: ## Bash in app container
	docker compose exec app sh

db-shell: ## psql shell
	docker compose exec db psql -U furniture -d furniture

redis-shell: ## redis-cli
	docker compose exec redis redis-cli

install: ## composer install + key:generate + migrate
	docker compose exec app composer install --no-interaction
	docker compose exec app php artisan key:generate
	docker compose exec app php artisan migrate

migrate: ## Run new migrations
	docker compose exec app php artisan migrate

seed: ## Run seeders
	docker compose exec app php artisan db:seed

fresh: ## Drop + migrate + seed
	docker compose exec app php artisan migrate:fresh --seed

queue: ## Start queue worker
	docker compose exec app php artisan queue:work --tries=3 --backoff=5

schedule: ## Run scheduler once
	docker compose exec app php artisan schedule:run

test: ## Run test suite
	docker compose exec app php artisan test

lint: ## Laravel Pint check
	docker compose exec app ./vendor/bin/pint --test

lint-fix: ## Laravel Pint fix
	docker compose exec app ./vendor/bin/pint
