SHELL := /bin/sh

COMPOSER ?= composer
PHP ?= php

install: ## Install development dependencies
	$(COMPOSER) install --no-interaction
.PHONY: install

update: ## Update development dependencies
	$(COMPOSER) update --no-interaction
.PHONY: update

install-lowest: ## Resolve the lowest supported dependency set
	$(COMPOSER) update --prefer-lowest --prefer-stable --no-interaction
.PHONY: install-lowest

test: ## Run tests
	$(COMPOSER) test
.PHONY: test

analyse: ## Run static analysis
	$(COMPOSER) analyse
.PHONY: analyse

cs-check: ## Check code style
	$(COMPOSER) cs:check
.PHONY: cs-check

cs-fix: ## Apply code style fixes
	$(COMPOSER) cs:fix
.PHONY: cs-fix

rector-check: ## Check automated refactorings
	$(COMPOSER) rector:check
.PHONY: rector-check

skills-check: ## Validate the shipped llm/skills package
	$(COMPOSER) skills:check
.PHONY: skills-check

api-write: ## Regenerate the public API reference
	$(COMPOSER) api:write
.PHONY: api-write

check: ## Run the complete local quality gate
	$(COMPOSER) check
.PHONY: check

help:
	@awk 'BEGIN {FS=":.*?## "} /^[a-zA-Z0-9_-]+:.*## / {printf "\033[32m%-20s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)
.PHONY: help

.DEFAULT_GOAL := help
