# =============================================================
# FURNITURE E-COMMERCE — Dev Commands
# =============================================================
# Usage: make <target>
# =============================================================

.PHONY: help build up down restart logs shell db-shell redis-shell \
        install migrate seed fresh queue schedule test lint

# ----- Default -----
help: ## Show this help
	@grep -E '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) | \
		awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-15s\033[0m %s\n", $$1, $$2}'

# ----- Docker -----
build: ## Build Docker images
	docker compose build --no-cache

up: ## Start all containers (detached)
	docker compose up -d

down: ## Stop and remove containers
	docker compose down

restart: ## Restart all containers
	docker compose restart

logs: ## Tail logs (all containers)
	docker compose logs -f

# ----- Shell access -----
shell: ## Open bash in app container
	docker compose exec app sh

db-shell: ## Open psql in db container
	docker compose exec db psql -U furniture -d furniture

redis-shell: ## Open redis-cli
	docker compose exec redis redis-cli

# ----- Laravel -----
install: ## composer install + key generate + migrate
	docker compose exec app composer install
	docker compose exec app php artisan key:generate
	docker compose exec app php artisan migrate

migrate: ## Run migrations
	docker compose exec app php artisan migrate

seed: ## Run seeders
	docker compose exec app php artisan db:seed

fresh: ## Drop all tables + migrate + seed
	docker compose exec app php artisan migrate:fresh --seed

queue: ## Start queue worker
	docker compose exec app php artisan queue:work --tries=3 --backoff=5

schedule: ## Run scheduler once (cron sẽ gọi command này mỗi phút)
	docker compose exec app php artisan schedule:run

test: ## Run test suite
	docker compose exec app php artisan test

lint: ## Run Pint (Laravel code style fixer)
	docker compose exec app ./vendor/bin/pint --test
