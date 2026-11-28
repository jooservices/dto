.PHONY: build build-php build-php-coverage build-sonar-scanner install install-deps hooks-install shell validate lint \
	lint-pint lint-phpcs lint-phpstan lint-phpmd lint-cs test test-hooks test-coverage \
	test-unit-coverage test-integration-coverage test-changed-coverage test-coverage-gate coverage-merge ci audit bench \
	scan scan-secrets scan-dependencies scan-sast scan-config scan-actionlint scan-workflows scan-image \
	check-release-tag test-release-tag sonar sonar-cloud sonar-up sonar-stop precheck verify preflight

DOCKER_COMPOSE ?= tools/ci/docker-compose
PHP = tools/run-php
TOOLS = $(DOCKER_COMPOSE) --profile tools run --rm --no-deps

build: build-php build-sonar-scanner

build-php:
	$(DOCKER_COMPOSE) build php

build-php-coverage:
	$(DOCKER_COMPOSE) build php-coverage

build-sonar-scanner:
	$(DOCKER_COMPOSE) --profile tools build sonar-scanner

install: build install-deps

install-deps:
	$(PHP) composer install --no-interaction --prefer-dist

hooks-install:
	tools/install-git-hooks

shell:
	tools/run-php bash

validate:
	$(PHP) composer validate --strict

lint:
	$(PHP) composer lint

lint-pint lint-phpcs lint-phpstan lint-phpmd lint-cs:
	$(PHP) composer lint:$(patsubst lint-%,%,$@)

test:
	$(PHP) composer test

test-hooks:
	tools/test-install-git-hooks

test-coverage:
	$(PHP) composer test:coverage

test-unit-coverage test-integration-coverage:
	mkdir -p build/coverage
	$(DOCKER_COMPOSE) run --rm php ./vendor/bin/phpunit \
		--testsuite=$(if $(filter test-unit-coverage,$@),Unit,Integration) \
		--coverage-clover=build/coverage/clover-$(if $(filter test-unit-coverage,$@),Unit,Integration).xml

test-changed-coverage:
	tools/ci/check-changed-coverage

test-coverage-gate:
	$(PHP) bash tools/ci/test-coverage-changed

COVERAGE_INPUT_DIR ?= build/coverage
coverage-merge:
	$(DOCKER_COMPOSE) run --rm php php tools/coverage-enforce.php $(COVERAGE_INPUT_DIR)/clover-Unit.xml
	$(DOCKER_COMPOSE) run --rm php php tools/coverage-enforce.php $(COVERAGE_INPUT_DIR)/clover-Integration.xml
	$(DOCKER_COMPOSE) run --rm php php tools/coverage-merge.php \
		$(COVERAGE_INPUT_DIR)/clover-Unit.xml $(COVERAGE_INPUT_DIR)/clover-Integration.xml \
		build/coverage/clover-combined.xml

audit:
	$(PHP) composer audit

bench:
	$(PHP) composer bench

ci:
	$(PHP) composer ci

scan-secrets:
	tools/run-gitleaks staged
	tools/run-gitleaks history

scan-dependencies:
	$(TOOLS) osv-scanner scan source --recursive /workspace/project

scan-sast:
	tools/run-semgrep

check-release-tag:
	tools/ci/check-release-tag "$$RELEASE_TAG"

test-release-tag:
	tools/ci/test-release-tag

scan-config: test-hooks test-release-tag
	$(TOOLS) shellcheck -x \
		/workspace/project/tools/ci/docker-compose \
		/workspace/project/tools/ci/check-release-tag \
		/workspace/project/tools/ci/test-release-tag \
		/workspace/project/tools/ci/check-changed-coverage \
		/workspace/project/tools/ci/test-coverage-changed \
		/workspace/project/tools/install-git-hooks \
		/workspace/project/tools/php \
		/workspace/project/tools/php-cs-fixer \
		/workspace/project/tools/phpcbf \
		/workspace/project/tools/phpcs \
		/workspace/project/tools/phpdoc \
		/workspace/project/tools/phpmd \
		/workspace/project/tools/phpstan \
		/workspace/project/tools/pint \
		/workspace/project/tools/run-gitleaks \
		/workspace/project/tools/run-php \
		/workspace/project/tools/hooks/commit-msg \
		/workspace/project/tools/hooks/pre-commit \
		/workspace/project/tools/hooks/pre-push \
		/workspace/project/tools/test-install-git-hooks \
		/workspace/project/tools/run-semgrep \
		/workspace/project/tools/run-sonar \
		/workspace/project/tools/run-sonar-server \
		/workspace/project/tools/run-sonar-cloud \
		/workspace/project/tools/ci/run-sonar-scanner \
		/workspace/project/tools/run-zizmor \
		/workspace/project/tools/scan-image \
		/workspace/project/docker/sonar-scanner/entrypoint.sh
	$(TOOLS) hadolint --failure-threshold error \
		/workspace/project/Dockerfile \
		/workspace/project/docker/sonar-scanner/Dockerfile
	$(TOOLS) trivy fs \
		--scanners vuln,misconfig,secret \
		--severity CRITICAL,HIGH \
		--exit-code 1 \
		/workspace/project

scan-actionlint:
	$(TOOLS) actionlint -color

scan-workflows: scan-actionlint
	tools/run-zizmor

scan-image: build
	tools/scan-image

scan: scan-secrets scan-dependencies scan-sast scan-config scan-workflows scan-image

sonar-up:
	tools/run-sonar-server up

sonar-stop:
	tools/run-sonar-server stop

sonar: ci
	tools/run-sonar

# SonarCloud requires GitHub Actions PR metadata; local sonar always uses the
# shared SonarQube server. Both consume the same merged coverage report.
sonar-cloud: build-sonar-scanner
	@test -f build/coverage/clover-combined.xml
	cp build/coverage/clover-combined.xml coverage.xml
	tools/run-sonar-cloud \
		"-Dsonar.pullrequest.key=$(SONAR_PR_KEY)" \
		"-Dsonar.pullrequest.branch=$(SONAR_PR_BRANCH)" \
		"-Dsonar.pullrequest.base=$(SONAR_PR_BASE)"

precheck: build-php install-deps validate lint test test-hooks test-coverage-gate scan-secrets

# Shared local gates mirror the Make targets used by the PR CI jobs. The PR
# metadata dependent SonarCloud upload is the one CI-only counterpart of sonar.
verify: build install-deps validate lint test-unit-coverage test-integration-coverage test-coverage-gate test-changed-coverage coverage-merge audit scan sonar

preflight: verify
