SHELL := '/bin/bash'

# Used by service-front for making payments.
# Can be disabled in dev, just don't offer to pay when completing LPA.
GOVPAY ?= $(shell aws-vault exec moj-lpa-dev -- aws secretsmanager get-secret-value --secret-id development/opg_lpa_front_gov_pay_key | jq -r .'SecretString')
DUMMY_PAY := dummy-fake-pay-api-key

# Used by service-front for postcode lookup.
ORDNANCESURVEY ?= $(shell aws-vault exec moj-lpa-dev -- aws secretsmanager get-secret-value --secret-id development/opg_lpa_front_os_places_hub_license_key | jq -r .'SecretString')

# Used for emails sent by service-api's account cleanup CLI script.
NOTIFY ?= $(shell aws-vault exec moj-lpa-dev -- aws secretsmanager get-secret-value --secret-id local/opg_lpa_api_notify_api_key | jq -r .'SecretString')
DUMMY_NOTIFY := dummy-11111111-1111-4111-8111-111111111111-22222222-2222-4222-8222-222222222222

COMPOSER_VERSION := 2.8.11

# Unique identifier for this version of the application
APP_VERSION := $(shell git rev-parse --short HEAD)

#COLORS
YELLOW := $(shell tput -Txterm setaf 3)
RESET  := $(shell tput -Txterm sgr0)

.PHONY: all
all:
	@${MAKE} dc-up

.PHONY: ecrlogin
ecrlogin:
	aws-vault exec management -- aws ecr get-login-password --region eu-west-1 | docker login --username AWS --password-stdin 311462405659.dkr.ecr.eu-west-1.amazonaws.com

.PHONY: reset
reset:
	@${MAKE} dc-build-clean
	@${MAKE} all-composer-install

# ----- Composer front ----- #
.PHONY: front-composer-install
front-composer-install:
	@docker compose run -T --rm composer-front install --prefer-dist --no-interaction --no-scripts --ignore-platform-reqs

# use make front-composer-update PACKAGE=symfony\/validator\:v5.4.43
.PHONY: front-composer-update
front-composer-update:
	@docker compose run --rm composer-front update $(PACKAGE) --prefer-dist --no-interaction --no-scripts

# Usage: make front-composer-require PACKAGE=vendor\/package
# For a version constraint: make front-composer-require PACKAGE=vendor\/package\:^1.0
.PHONY: front-composer-require
front-composer-require:
	@test -n "$(PACKAGE)" || { echo "Usage: make $@ PACKAGE=vendor\/package"; exit 1; }
	@docker compose run --rm composer-front require $(PACKAGE)

# remove a package, same format for PACKAGE= as above
.PHONY: front-composer-remove
front-composer-remove:
	@test -n "$(PACKAGE)" || { echo "Usage: make $@ PACKAGE=vendor\/package"; exit 1; }
	@docker compose run --rm composer-front remove $(PACKAGE) --no-install

#run composer outdated in front container
.PHONY: front-composer-outdated
front-composer-outdated:
	@docker compose run --rm composer-front outdated

# use make front-composer-why PACKAGE=symfony\/validator
.PHONY: front-composer-why
front-composer-why:
	@test -n "$(PACKAGE)" || { echo "Usage: make $@ PACKAGE=vendor\/package"; exit 1; }
	@docker run --rm -v `pwd`/service-front/:/app/ composer:${COMPOSER_VERSION} composer why $(PACKAGE)

# ----- Composer api ----- #
.PHONY: api-composer-install
api-composer-install:
	@docker compose run -T --rm composer-api install --prefer-dist --no-interaction --no-scripts

# Usage: make api-composer-require PACKAGE=vendor\/package
# For a version constraint: make api-composer-require PACKAGE=vendor\/package\:^1.0
.PHONY: api-composer-require
api-composer-require:
	@test -n "$(PACKAGE)" || { echo "Usage: make $@ PACKAGE=vendor\/package"; exit 1; }
	@docker compose run --rm composer-api require $(PACKAGE)

# use make api-composer-update PACKAGE=symfony\/validator\:v5.4.43
.PHONY: api-composer-update
api-composer-update:
	@docker run --rm -v `pwd`/service-api/:/app/ composer:${COMPOSER_VERSION} composer update $(PACKAGE) --prefer-dist --no-interaction --no-scripts

# remove a package, same format for PACKAGE= as above
.PHONY: api-composer-remove
api-composer-remove:
	@test -n "$(PACKAGE)" || { echo "Usage: make $@ PACKAGE=vendor\/package"; exit 1; }
	@docker run --rm -v `pwd`/service-api/:/app/ composer:${COMPOSER_VERSION} composer remove $(PACKAGE)  --no-install

#run composer outdated in front container
.PHONY: api-composer-outdated
api-composer-outdated:
	@docker run --rm -v `pwd`/service-api/:/app/ composer:${COMPOSER_VERSION} composer outdated

# use make api-composer-why PACKAGE=symfony\/validator
.PHONY: api-composer-why
api-composer-why:
	@test -n "$(PACKAGE)" || { echo "Usage: make $@ PACKAGE=vendor\/package"; exit 1; }
	@docker run --rm -v `pwd`/service-api/:/app/ composer:${COMPOSER_VERSION} composer why $(PACKAGE)

.PHONY: pdf-composer-install
pdf-composer-install:
	@docker compose run -T --rm composer-pdf install --prefer-dist --no-interaction --no-scripts

# ----- Composer admin ----- #
.PHONY: admin-composer-install
admin-composer-install:
	@docker compose run -T --rm composer-admin install --prefer-dist --no-interaction --no-scripts

# use make admin-composer-update PACKAGE=symfony\/validator\:v5.4.43
.PHONY: admin-composer-update
admin-composer-update:
	@docker run --rm -v `pwd`/service-admin/:/app/ composer:${COMPOSER_VERSION} composer update $(PACKAGE) --prefer-dist --no-interaction --no-scripts

# Usage: make admin-composer-require PACKAGE=vendor\/package
# For a version constraint: make admin-composer-require PACKAGE=vendor\/package\:^1.0
.PHONY: admin-composer-require
admin-composer-require:
	@test -n "$(PACKAGE)" || { echo "Usage: make $@ PACKAGE=vendor\/package"; exit 1; }
	@docker compose run --rm composer-admin require $(PACKAGE)

# ----- Composer pdf ----- #
# use make pdf-composer-update PACKAGE=symfony\/validator\:v5.4.43
.PHONY: pdf-composer-update
pdf-composer-update:
	@docker run --rm -v `pwd`/service-pdf/:/app/ composer:${COMPOSER_VERSION} composer update $(PACKAGE) --prefer-dist --no-interaction --no-scripts

# use make pdf-composer-why PACKAGE=symfony\/validator
.PHONY: pdf-composer-why
pdf-composer-why:
	@test -n "$(PACKAGE)" || { echo "Usage: make $@ PACKAGE=vendor\/package"; exit 1; }
	@docker run --rm -v `pwd`/service-pdf/:/app/ composer:${COMPOSER_VERSION} composer why $(PACKAGE)

# ------- Composer shared ----- #
.PHONY: shared-composer-install
shared-composer-install:
	@docker compose run -T --rm composer-shared install --prefer-dist --no-interaction --no-scripts

# use make shared-composer-update PACKAGE=phpunit\/phpunit
.PHONY: shared-composer-update
shared-composer-update:
	@docker run --rm -v `pwd`/shared/:/app/ composer:${COMPOSER_VERSION} composer update $(PACKAGE) --prefer-dist --no-interaction --no-scripts

.PHONY: all-composer-install
all-composer-install:
	${MAKE} -j front-composer-install pdf-composer-install api-composer-install admin-composer-install shared-composer-install

.PHONY: dc-up
dc-up: all-composer-install ecrlogin
	$(info ${YELLOW}exporting secrets from aws secrets manager. you will be prompted for a password${RESET})
	@export OPG_LPA_FRONT_GOV_PAY_KEY=${GOVPAY}; \
	export OPG_LPA_API_NOTIFY_API_KEY=${NOTIFY}; \
	export OPG_LPA_FRONT_OS_PLACES_HUB_LICENSE_KEY=${ORDNANCESURVEY} ; \
	export OPG_LPA_COMMON_APP_VERSION=${APP_VERSION}; \
	docker compose build --build-arg ENABLE_XDEBUG=0 front-app admin-app api-app pdf-app mock-cognito; \
	docker compose up -d --remove-orphans
	@${MAKE} dc-restart-web
	$(info ${YELLOW}starting asset watcher for service-front...${RESET})
	docker compose run --rm npm-front install
	docker compose run --rm npm-front run watch

.PHONY: dc-up-debug
dc-up-debug: all-composer-install ecrlogin
	$(info ${YELLOW}exporting secrets from aws secrets manager. you will be prompted for a password${RESET})
	@export OPG_LPA_FRONT_GOV_PAY_KEY=${GOVPAY}; \
	export OPG_LPA_API_NOTIFY_API_KEY=${NOTIFY}; \
	export OPG_LPA_FRONT_OS_PLACES_HUB_LICENSE_KEY=${ORDNANCESURVEY} ; \
	export OPG_LPA_COMMON_APP_VERSION=${APP_VERSION}; \
	docker compose build front-app admin-app api-app pdf-app mock-cognito; \
	docker compose up -d --remove-orphans
	@${MAKE} dc-restart-web
	$(info ${YELLOW}starting asset watcher for service-front...${RESET})
	docker compose run --rm npm-front install
	docker compose run --rm npm-front run watch

.PHONY: dc-build
dc-build:
	@COMPOSE_DOCKER_CLI_BUILD=1 DOCKER_BUILDKIT=1 docker compose build

# remove docker containers, volumes, images left by existing system, rebuild everything
# with no-cache
.PHONY: dc-build-clean
dc-build-clean:
	@${MAKE} dc-down
	@docker system prune -f --volumes; \
	docker rmi lpa-pdf-app || true; \
	docker rmi lpa-admin-web || true; \
	docker rmi lpa-admin-app || true; \
	docker rmi lpa-api-web || true; \
	docker rmi lpa-api-app || true; \
	docker rmi lpa-front-web || true; \
	docker rmi lpa-front-app || true; \
	docker rmi seeding || true; \
	docker rmi gateway || true; \
	docker rmi mocksirius || true; \
	rm -fr ./service-front/node_modules/parse-json/vendor; \
	rm -fr ./service-front/public/assets/v2/js/vendor; \
	rm -fr ./service-front/vendor; \
	rm -fr ./service-pdf/vendor; \
	COMPOSE_DOCKER_CLI_BUILD=1 DOCKER_BUILDKIT=1 docker compose build --no-cache

# Use after Dockerfile changes or when env vars aren't being picked up.
.PHONY: reset-admin
reset-admin:
	docker compose up -d --force-recreate --renew-anon-volumes admin-app
	@${MAKE} dc-restart-web

# Use after Dockerfile changes or when env vars aren't being picked up.
.PHONY: reset-front-app
reset-front-app:
	docker compose up -d --force-recreate --renew-anon-volumes front-app
	@${MAKE} dc-restart-web

# Use after Dockerfile changes or when env vars aren't being picked up.
.PHONY: reset-api-app
reset-api-app:
	docker compose up -d --force-recreate --renew-anon-volumes api-app
	@${MAKE} dc-restart-web

# To account for DNS changes, we need to restart the web containers so that nginx picks up the new IP addresses. This is particularly relevant when using docker-desktop on MacOS, where the IP address of the host can change.
.PHONY: dc-restart-web
dc-restart-web:
	@echo "Restarting web containers to refresh nginx DNS..."
	@docker compose restart front-web api-web admin-web
	@echo "Waiting for api-web (http://localhost:7001)..."
	@for i in $$(seq 1 30); do \
		if curl -s -o /dev/null --max-time 2 http://localhost:7001/; then \
			echo "  api-web OK"; break; \
		fi; \
		if [ $$i -eq 30 ]; then echo "  api-web did not become available"; exit 1; fi; \
		sleep 1; \
	done
	@echo "Restarting front-ssl/admin-ssl"
	@docker compose restart front-ssl admin-ssl
	@echo "Waiting for front-web (https://localhost:7002)..."
	@for i in $$(seq 1 30); do \
		if curl -sk -o /dev/null --max-time 2 https://localhost:7002/; then \
			echo "  front-web OK"; break; \
		fi; \
		if [ $$i -eq 30 ]; then echo "  front-web did not become available"; exit 1; fi; \
		sleep 1; \
	done
	@echo "Waiting for admin-web (https://localhost:7003)..."
	@for i in $$(seq 1 30); do \
		if curl -sk -o /dev/null --max-time 2 https://localhost:7003/; then \
			echo "  admin-web OK"; break; \
		fi; \
		if [ $$i -eq 30 ]; then echo "  admin-web did not become available"; exit 1; fi; \
		sleep 1; \
	done
	@echo "All web containers are available."

.PHONY: dc-down
dc-down:
	@docker compose down --remove-orphans

.PHONY: dc-front-unit-tests
dc-front-unit-tests:
ifdef TESTFILE
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/service-front/build/coverage:/app/build/coverage front-app-test vendor/bin/phpunit $(TESTFILE)
else
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/service-front/build/coverage:/app/build/coverage front-app-test vendor/bin/phpunit
endif

.PHONY: dc-admin-unit-tests
dc-admin-unit-tests:
ifdef TESTFILE
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/service-admin/build/coverage:/app/build/coverage admin-app-test /app/vendor/bin/phpunit $(TESTFILE)
else
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/service-admin/build/coverage:/app/build/coverage admin-app-test /app/vendor/bin/phpunit
endif

.PHONY: dc-api-unit-tests
dc-api-unit-tests:
ifdef TESTFILE
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/service-api/build/coverage:/app/build/coverage api-app-test /app/vendor/bin/phpunit $(TESTFILE)
else
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/service-api/build/coverage:/app/build/coverage api-app-test /app/vendor/bin/phpunit
endif

.PHONY: dc-pdf-unit-tests
dc-pdf-unit-tests:
ifdef TESTFILE
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/service-pdf/build/coverage:/app/build/coverage pdf-app-test /app/vendor/bin/phpunit $(TESTFILE)
else
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/service-pdf/build/coverage:/app/build/coverage pdf-app-test /app/vendor/bin/phpunit
endif

.PHONY: dc-shared-unit-tests
dc-shared-unit-tests:
ifdef TESTFILE
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/shared/build/coverage:/app/build/coverage shared-test /shared/vendor/bin/phpunit $(TESTFILE)
else
	@docker compose -f docker-compose.yml -f docker-compose.local.yml run --rm --env XDEBUG_MODE=coverage --no-deps -v `pwd`/shared/build/coverage:/app/build/coverage shared-test /shared/vendor/bin/phpunit /shared/module/MakeShared/tests
endif

.PHONY: dc-unit-tests
dc-unit-tests: dc-front-unit-tests dc-admin-unit-tests dc-api-unit-tests dc-pdf-unit-tests dc-shared-unit-tests

.PHONY: dc-front-psalm
dc-front-psalm:
	@docker compose run --build --rm --no-deps front-app-test vendor/bin/psalm --no-cache --force-jit

.PHONY: dc-admin-psalm
dc-admin-psalm:
	@docker compose run --build --rm --no-deps admin-app-test vendor/bin/psalm --no-cache --force-jit

.PHONY: dc-api-psalm
dc-api-psalm:
	@docker compose run --build --rm --no-deps api-app-test vendor/bin/psalm --no-cache --force-jit

.PHONY: dc-pdf-psalm
dc-pdf-psalm:
	@docker compose run --build --rm --no-deps pdf-app-test vendor/bin/psalm --no-cache --force-jit

.PHONY: dc-shared-psalm
dc-shared-psalm:
	@docker compose run --build --rm --no-deps shared-test vendor/bin/psalm --no-cache --force-jit

.PHONY: dc-psalm
dc-psalm: dc-front-psalm dc-admin-psalm dc-api-psalm dc-pdf-psalm dc-shared-psalm

# Reset ownership of node_modules if it was previously written by Docker (which runs as root),
# which would cause npm ci to fail with EACCES permission errors. Only runs if the owner is wrong
# to avoid an unnecessary sudo prompt.
.PHONY: npm-install
npm-install:
	@if [ -d node_modules ] && [ "$$(stat -f '%u' node_modules)" != "$$(id -u)" ]; then sudo chown -R $$(id -u):$$(id -g) node_modules; fi
	npm ci --ignore-scripts

# Creates a local virtualenv with the python-api-client dependencies so cy.exec() calls work when
# running cypress open locally. The Docker-based cypress image installs these via apt instead.
.PHONY: python-api-venv
python-api-venv:
	@UV_PROJECT_ENVIRONMENT=$(CURDIR)/venv uv sync --locked --directory tests/python-api-client

.PHONY: _cypress-prepare-dirs
_cypress-prepare-dirs:
	mkdir -p cypress/screenshots cypress/regressions/diff cypress/regressions/baseline cypress/downloads
	chmod -R a+w cypress/screenshots cypress/regressions cypress/downloads

.PHONY: cypress-open
cypress-open: npm-install python-api-venv
	CYPRESS_userNumber=`python3 cypress/user_number.py` CYPRESS_baseUrl="https://localhost:7002" \
		CYPRESS_adminUrl="https://localhost:7003" ./node_modules/.bin/cypress open \
		--project ./ -x stepDefinitions="cypress/e2e/common/*.js"

# Provide name of the spec file (assuming it is in cypress/e2e/) e.g. cypress-run-spec SPEC=Admin.feature
# Note that -e is an argument to docker compose run (setting env vars in the container) and -x is an argument to cypress run
# (exposing cucumber-preprocessor config overrides), so these need to be positioned exactly as they are
.PHONY: cypress-run-spec
cypress-run-spec: _cypress-prepare-dirs
	@test -n "${SPEC}" || { echo "Usage: make $@ SPEC=<Name>.feature"; exit 1; }
	docker compose run --rm -v $(CURDIR)/cypress/screenshots:/app/cypress/screenshots -e CYPRESS_userNumber=`python3 cypress/user_number.py` -e CYPRESS_screenshotOnRunFailure=true cypress --spec cypress/e2e/${SPEC} -x stepDefinitions="/app/cypress/e2e/common/*.js"

# Runs the locust load tests headless against the local stack (same invocation as .github/workflows/locust_tests.yml).
# Override with e.g. make locust-run LOCUST_USERS=10 LOCUST_RUN_TIME=5m LOCUST_FRONT_URL=https://localhost:7002
# Must run from within locust/ as it looks for the activation_emails dir relative to there.
LOCUST_USERS ?= 5
LOCUST_RUN_TIME ?= 2m
LOCUST_FRONT_URL ?= https://localhost:7002
.PHONY: locust-run
locust-run:
	uv sync --locked --directory locust
	cd locust && DISABLE_SSL_VERIFY=True uv run --no-project locust --headless -f ./locustfile.py -r 1 \
		--host $(LOCUST_FRONT_URL) -u $(LOCUST_USERS) --run-time $(LOCUST_RUN_TIME)

# Env vars to control seeding and running k6 loadtests
LOADTEST_HOST ?= https://front-ssl
LOADTEST_INSECURE ?= true
LOADTEST_USERS ?= 10
LOADTEST_LPAS ?= 0
LOADTEST_USER_BATCH ?= 10
LOADTEST_VUS ?= 10
LOADTEST_HOLD ?= 5m
LOADTEST_SCRIPT ?= dashboard_lay.js

# Required before running k6 load tests (see loadtest-run)
.PHONY: loadtest-seed
loadtest-seed:
	@mkdir -p loadtest-data
	docker compose run --rm loadtest-seed seed_users.mjs --host $(LOADTEST_HOST) --users $(LOADTEST_USERS) --lpas $(LOADTEST_LPAS) \
		--batch $(LOADTEST_USER_BATCH) --out /loadtest-data/users.json $(if $(filter true,$(LOADTEST_INSECURE)),--insecure)

# Runs a k6 load test script with LOADTEST_VUS virtual users. The summary is written to loadtest-results/.
.PHONY: loadtest-run
loadtest-run:
	@mkdir -p loadtest-results
	docker compose run --rm k6 run -e HOST=$(LOADTEST_HOST) -e VUS=$(LOADTEST_VUS) -e HOLD=$(LOADTEST_HOLD) \
		-e INSECURE=$(LOADTEST_INSECURE) --summary-export=/results/$(basename $(LOADTEST_SCRIPT))-$(LOADTEST_VUS)vu.json $(LOADTEST_SCRIPT)

# This should be used in the form : make cypress-run-tags tags=@Signup. This is mainly used by CI, its normally more convenient locally to use cypress-run-spec
# Note that -e is an argument to docker compose run (setting env vars in the container) and -x is an argument to cypress run
# (exposing cucumber-preprocessor config overrides), so these need to be positioned exactly as they are
.PHONY: cypress-run-tags
cypress-run-tags: _cypress-prepare-dirs
	@test -n "${tags}" || { echo "Usage: make $@ tags=@Tag"; exit 1; }
	docker compose run --rm -v $(CURDIR)/cypress/screenshots:/app/cypress/screenshots -e CYPRESS_userNumber=`python3 cypress/user_number.py` -e CYPRESS_screenshotOnRunFailure=true cypress --headless --config video=false -x stepDefinitions="/app/cypress/e2e/common/*.js",filterSpecs="true",GLOB="cypress/e2e/**/*.feature",tags="${tags}"

# Creates and runs stitched test suites for visual regression testing.
.PHONY: cypress-run-stitched-suites
cypress-run-stitched-suites: _cypress-prepare-dirs
	@pushd cypress && python3 stitch.py && popd
	$(info ${YELLOW}exporting secrets from aws secrets manager. you will be prompted for a password${RESET})
	@export OPG_LPA_API_NOTIFY_API_KEY=${NOTIFY}; \
	CYPRESS_userNumber=`python3 cypress/user_number.py` && \
	docker compose run --rm -v $${PWD}/cypress/screenshots:/app/cypress/screenshots -v $${PWD}/cypress/regressions:/app/cypress/regressions -e CYPRESS_userNumber=$$CYPRESS_userNumber -e CYPRESS_NO_COMMAND_LOG=1 -e CYPRESS_numTestsKeptInMemory=1 -e CYPRESS_screenshotOnRunFailure=true cypress --headless --config video=false --expose visualRegressionEnabled=true -e CI="True" -x stepDefinitions="/app/cypress/e2e/common/*.js",filterSpecs="true",GLOB="cypress/e2e/**/*.feature",tags="@Signup" && \
	docker compose run --rm -v $${PWD}/cypress/screenshots:/app/cypress/screenshots -v $${PWD}/cypress/regressions:/app/cypress/regressions -e CYPRESS_userNumber=$$CYPRESS_userNumber -e CYPRESS_NO_COMMAND_LOG=1 -e CYPRESS_numTestsKeptInMemory=1 -e CYPRESS_screenshotOnRunFailure=true cypress --headless --config video=false --expose visualRegressionEnabled=true -e CI="True" -x stepDefinitions="/app/cypress/e2e/common/*.js",filterSpecs="true",GLOB="cypress/e2e/**/*.feature",tags="@StitchedHW or @StitchedPF or @StitchedClone"

# Runs the "remaining" cypress tests, split into three groups of feature files. The groups are read from the
# suite_name jobs in .github/workflows/cypress_remaining_tests.yml (the single source of truth) by scripts/cypress-partion-check.
CYPRESS_REMAINING_1_SPECS = $(shell cd scripts/cypress-partion-check && go run . specs "Remaining 1")
CYPRESS_REMAINING_2_SPECS = $(shell cd scripts/cypress-partion-check && go run . specs "Remaining 2")
CYPRESS_REMAINING_3_SPECS = $(shell cd scripts/cypress-partion-check && go run . specs "Remaining 3")

# Required for use in subcommands below
comma := ,
space := $(subst ,, )

.PHONY: cypress-run-remaining cypress-run-remaining-1 cypress-run-remaining-2 cypress-run-remaining-3 _cypress-run-specs
cypress-run-remaining: cypress-run-remaining-1 cypress-run-remaining-2 cypress-run-remaining-3

cypress-run-remaining-1:
	@${MAKE} _cypress-run-specs SPECS="$(CYPRESS_REMAINING_1_SPECS)"

cypress-run-remaining-2:
	@${MAKE} _cypress-run-specs SPECS="$(CYPRESS_REMAINING_2_SPECS)"

cypress-run-remaining-3:
	@${MAKE} _cypress-run-specs SPECS="$(CYPRESS_REMAINING_3_SPECS)"

_cypress-run-specs: _cypress-prepare-dirs
	@test -n "${SPECS}" || { echo "Usage: make $@ SPECS='A.feature B.feature'"; exit 1; }
	docker compose run --rm -v $(CURDIR)/cypress/screenshots:/app/cypress/screenshots -e CYPRESS_userNumber=`python3 cypress/user_number.py` -e CYPRESS_screenshotOnRunFailure=true cypress --headless --config video=false --spec "$(subst $(space),$(comma),$(addprefix cypress/e2e/,${SPECS}))" -x stepDefinitions="/app/cypress/e2e/common/*.js"

.PHONY: cypress-update-baselines-hw cypress-update-baselines-pf cypress-update-baselines-clone
cypress-update-baselines-hw: _cypress-stitch
	@${MAKE} _cypress-run-baseline-suite SUITE_TAG=@StitchedHW

cypress-update-baselines-pf: _cypress-stitch
	@${MAKE} _cypress-run-baseline-suite SUITE_TAG=@StitchedPF

cypress-update-baselines-clone: _cypress-stitch
	@${MAKE} _cypress-run-baseline-suite SUITE_TAG=@StitchedClone

.PHONY: _cypress-stitch
_cypress-stitch:
	@pushd cypress && python3 stitch.py && popd

# Internal helper - runs the baseline cypress commands without stitching. Expects SUITE_TAG to be set.
.PHONY: _cypress-run-baseline-suite
_cypress-run-baseline-suite: _cypress-prepare-dirs
	$(info ${YELLOW}exporting secrets from aws secrets manager. you will be prompted for a password${RESET})
	@export OPG_LPA_API_NOTIFY_API_KEY=${NOTIFY}; \
	CYPRESS_userNumber=`python3 cypress/user_number.py` && \
	docker compose run --rm -v $${PWD}/cypress/screenshots:/app/cypress/screenshots -v $${PWD}/cypress/regressions:/app/cypress/regressions -e CYPRESS_userNumber=$$CYPRESS_userNumber -e CYPRESS_NO_COMMAND_LOG=1 -e CYPRESS_numTestsKeptInMemory=1 -e CYPRESS_screenshotOnRunFailure=true cypress --headless --config video=false --expose updateBaseline=true,visualRegressionEnabled=true -e CI="True" -x stepDefinitions="/app/cypress/e2e/common/*.js",filterSpecs="true",GLOB="cypress/e2e/**/*.feature",tags="@Signup" && \
	docker compose run --rm -v $${PWD}/cypress/screenshots:/app/cypress/screenshots -v $${PWD}/cypress/regressions:/app/cypress/regressions -e CYPRESS_userNumber=$$CYPRESS_userNumber -e CYPRESS_NO_COMMAND_LOG=1 -e CYPRESS_numTestsKeptInMemory=1 -e CYPRESS_screenshotOnRunFailure=true cypress --headless --config video=false --expose updateBaseline=true,visualRegressionEnabled=true -e CI="True" -x stepDefinitions="/app/cypress/e2e/common/*.js",filterSpecs="true",GLOB="cypress/e2e/**/*.feature",tags="${SUITE_TAG}"

# Replicates CI cypress runs locally to ensure visual regression test baseline images use the same user to keep
# consistent page dimensions and LPA data for each stitched suite.
.PHONY: cypress-update-all-baselines
cypress-update-all-baselines: _cypress-stitch
	@${MAKE} _cypress-run-baseline-suite SUITE_TAG=@StitchedHW
	@${MAKE} _cypress-run-baseline-suite SUITE_TAG=@StitchedPF
	@${MAKE} _cypress-run-baseline-suite SUITE_TAG=@StitchedClone

.PHONY: dc-phpcs-fix
dc-phpcs-fix:
	docker compose build phpcs
	docker compose run --rm --no-deps -q phpcs

.PHONY: dc-phpcs-check
dc-phpcs-check:
	mkdir -p phpcs/output && chmod a+w phpcs/output
	docker compose build phpcs
	docker compose run --rm --no-deps --entrypoint "./vendor/bin/phpcs --standard=/app/config/phpcs.xml.dist" phpcs --basepath=/app --report=full --report-checkstyle=/app/output/phpcs-report.xml

.PHONY: dc-clear-cache
dc-clear-cache:
	docker compose exec admin-app rm -f /tmp/config-cache-opg-lpa-admin.php
	docker compose exec front-app rm -f /tmp/config-cache.php
	docker compose exec front-app rm -rf /tmp/twig_cache
	docker compose exec api-app rm -f /app/tmp/config-cache-opg-lpa-api.php

.PHONY: dc-account-cleanup
# Add DRY_RUN=1 to log what would happen without deleting, flagging or emailing anything.
dc-account-cleanup:
	@docker compose exec api-app sh -c 'export OPG_LPA_API_NOTIFY_API_KEY="$${OPG_LPA_API_NOTIFY_API_KEY:-${DUMMY_NOTIFY}}"; php /app/vendor/bin/laminas service-api:account-cleanup $(if ${DRY_RUN},--dry-run); echo "exit code: $$?"'

.PHONY: dc-deletion-log-cleanup
dc-deletion-log-cleanup:
	@docker compose exec api-app sh -c 'export OPG_LPA_API_NOTIFY_API_KEY="$${OPG_LPA_API_NOTIFY_API_KEY:-${DUMMY_NOTIFY}}"; php /app/vendor/bin/laminas service-api:deletion-log-cleanup; echo "exit code: $$?"'

dc-mop-up-payments:
	@curl -s -o /dev/null -w "Seeded mock-pay abandoned payment: HTTP %{http_code}\n" -X POST -d 'action=fail' \
		http://localhost:4547/card_details/abandoned-payment-gateway-ref
	@docker compose exec api-app sh -c 'export OPG_LPA_API_GOV_PAY_KEY="$${OPG_LPA_API_GOV_PAY_KEY:-${DUMMY_PAY}}"; php /app/vendor/bin/laminas service-api:mop-up-payments $(if ${DRY_RUN},--dry-run); echo "exit code: $$?"'

dc-shared-space-invite-cleanup:
	@docker compose exec api-app sh -c ' php /app/vendor/bin/laminas service-api:shared-space-invite-cleanup; echo "exit code: $$?"'

# Run one-off jobs as an api-cron ECS task in a development-account environment.
# Needs aws-vault (profile below); production/preproduction are refused by the script.
AWS_CLEANUP_PROFILE ?= moj-lpa-dev
AWS_RUN_CRON_TASK = aws-vault exec ${AWS_CLEANUP_PROFILE} -- ./scripts/run_api_cron_task.sh "${ENV}"

# Sends warning emails and deletes expired accounts unless DRY_RUN=1 is given.
# Usage: make aws-account-cleanup ENV=<workspace> [DRY_RUN=1]
.PHONY: aws-account-cleanup
aws-account-cleanup:
	@test -n "${ENV}" || { echo "Usage: make aws-account-cleanup ENV=<workspace>"; exit 1; }
	@${AWS_RUN_CRON_TASK} php /app/vendor/bin/laminas service-api:account-cleanup $(if ${DRY_RUN},--dry-run)

# Usage: make aws-age-user-login ENV=<workspace> EMAIL=<email> [INTERVAL='8 months 3 weeks 5 days']
.PHONY: aws-age-user-login
aws-age-user-login:
	@test -n "${ENV}" -a -n "${EMAIL}" || { echo "Usage: make $@ ENV=<workspace> EMAIL=<email> [INTERVAL='8 months 3 weeks 5 days']"; exit 1; }
	@${AWS_RUN_CRON_TASK} php -r "$$(cat scripts/age_user_login.php.script)" '$(or ${INTERVAL},8 months 3 weeks 5 days)' '${EMAIL}'

# Usage: make age-user-login EMAIL=<email> [INTERVAL='8 months 3 weeks 5 days']
.PHONY: age-user-login
age-user-login:
	@test -n "${EMAIL}" || { echo "Usage: make $@ EMAIL=<email> [INTERVAL='8 months 3 weeks 5 days']"; exit 1; }
	@SQL="UPDATE users SET last_login = now() - :'interval'::interval WHERE identity = :'email' OR one_login_email = :'email';"; \
	docker compose exec -T postgres psql --username=lpauser --dbname=lpadb --set=interval='$(or ${INTERVAL},8 months 3 weeks 5 days)' --set=email='${EMAIL}' <<< "$$SQL"

# Inserts deletion_log rows older than the 3 year retention period, so that service-api:deletion-log-cleanup has something to delete.
# Usage: make dc-create-expired-deletion-logs [COUNT=10]
.PHONY: dc-create-expired-deletion-logs
dc-create-expired-deletion-logs:
	@SQL="INSERT INTO deletion_log (identity_hash, type, reason, \"loggedAt\") SELECT encode(sha512(convert_to('expired-log-test-' || n || '@example.com', 'UTF8')), 'hex'), 'account-deleted', 'expired-log-test', now() - interval '3 years 1 day' - (n || ' days')::interval FROM generate_series(1, $(or ${COUNT},10)) AS n;"; \
	docker compose exec -T postgres psql --username=lpauser --dbname=lpadb --set=count='$(or ${COUNT},10)' <<< "$$SQL"
	@echo "Created $(or ${COUNT},10) logs. Search for these emails in admin: expired-log-test-N@example.com (N = 1 to $(or ${COUNT},10))"

# Re-run the non-live seeding scripts against the running dev stack, truncating
# and re-populating the test users/applications/feedback/deletion-log tables.
.PHONY: dc-reseed
dc-reseed:
	@docker compose run --rm seeding
	@${MAKE} dc-restart-web

.PHONY: update-secrets-baseline
update-secrets-baseline:
	detect-secrets scan --baseline .secrets.baseline

.PHONY: psql
psql:
	@docker exec -it lpa-postgres psql --username=lpauser --dbname=lpadb --pset=expanded=auto

block-ips-tests: ##@unit-tests Run the unit tests for IP blocking lambda.
	docker compose -f docker-compose.commands.yml up block-ips-tests --build
