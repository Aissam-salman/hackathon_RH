# Stelogy RH — developer shortcuts. Run `make` to list them.
# Everything PHP runs in Docker (Laravel Sail); Vite runs on your machine.

.DEFAULT_GOAL := help
SHELL := /bin/bash

# Same user mapping as Sail, so files created in the container belong to you.
export WWWUSER  ?= $(shell id -u)
export WWWGROUP ?= $(shell id -g)

APP     := cd web &&
COMPOSE := $(APP) docker compose
ARTISAN := $(COMPOSE) exec -u sail laravel.test php artisan

.PHONY: help install start dev stop restart status logs test check fresh shell tinker artisan build mails

help: ## Liste des commandes
	@echo "Stelogy RH — commandes"
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk -F':.*## ' '{printf "  \033[1mmake %-8s\033[0m %s\n", $$1, $$2}'

install: ## Première installation (dépendances, conteneurs, base, données de démo)
	@test -f web/.env || cp web/.env.example web/.env
	@test -d web/vendor || docker run --rm -u "$$(id -u):$$(id -g)" -v "$$PWD/web":/opt -w /opt \
		-e COMPOSER_HOME=/tmp/composer laravelsail/php84-composer:latest composer install --ignore-platform-reqs
	$(COMPOSE) build laravel.test
	$(COMPOSE) build queue
	@$(MAKE) --no-print-directory start
	@grep -q '^APP_KEY=base64' web/.env || $(ARTISAN) key:generate
	$(ARTISAN) migrate --force
	$(ARTISAN) demo:seed-if-empty
	$(APP) npm ci
	$(APP) npm run build
	@echo -e "\n✅ Prêt. Lance \033[1mmake dev\033[0m puis ouvre http://localhost:8000"

start: ## Démarre les conteneurs (app, workers, Postgres, Mailpit)
	$(COMPOSE) up -d
	@printf "Attente de la base"; until $(COMPOSE) exec -T pgsql pg_isready -q >/dev/null 2>&1; do printf .; sleep 1; done; echo " ok"

dev: start ## Démarre tout + le front en rechargement auto (Ctrl+C pour arrêter)
	@echo "App : http://localhost:8000 · Mails : http://localhost:8025"
	$(APP) npm run dev

stop: ## Arrête les conteneurs
	$(COMPOSE) down

restart: ## Redémarre l'app et les workers (après un changement PHP ou .env)
	$(COMPOSE) restart laravel.test queue

status: ## État des conteneurs
	$(COMPOSE) ps

logs: ## Journaux de l'app et des workers
	$(COMPOSE) logs -f --tail 50 laravel.test queue

test: ## Lance les tests
	$(ARTISAN) test

check: ## Lint, types et tests (comme la CI)
	$(APP) npm run lint:check
	$(APP) npm run types
	$(ARTISAN) test

fresh: ## Remet la base locale à zéro avec la démo (efface les données locales)
	$(ARTISAN) migrate:fresh --seed

build: ## Compile le front pour la production
	$(APP) npm run build

shell: ## Shell dans le conteneur de l'app
	$(COMPOSE) exec -u sail laravel.test bash

tinker: ## Console PHP (Tinker)
	$(ARTISAN) tinker

artisan: ## Commande artisan, ex. make artisan c="route:list"
	$(ARTISAN) $(c)

mails: ## Ouvre la boîte mail Mailpit
	@open http://localhost:8025 2>/dev/null || xdg-open http://localhost:8025
