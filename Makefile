# Shortcuts over tools/ and tests/e2e/. Engine: CONTAINER_ENGINE (docker by default; see tools/lib.sh).
# zip, unzip and msgfmt run in a container (tools/package.Dockerfile): only the engine is needed.
.PHONY: build test analyse package e2e tools tools-update clean

build:      ## unit tests + static analysis + zip
	tools/build.sh

test:       ## lint + PHPUnit (PHP 8.2, 8.4, 8.5)
	tools/check.sh

analyse:    ## PHPStan against the GLPI 11.0.13 and 12.0.2 source
	tools/phpstan.sh

package:    ## the zip only, no tests or analysis
	tools/package.sh

e2e:        ## everything above + e2e with GLPI 11 and 12 + Samba AD
	tools/build.sh --e2e

tools:      ## downloads PHPUnit (11.5 series) and PHPStan (pinned version and hash)
	tools/fetch-tools.sh

tools-update: ## downloads PHPUnit again to pick up the latest 11.5.x
	tools/fetch-tools.sh --update

clean:
	rm -rf dist .cache .phpunit.cache
	-tests/e2e/down.sh
