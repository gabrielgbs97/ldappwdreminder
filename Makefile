# Atajos sobre tools/ y tests/e2e/. Motor: CONTAINER_ENGINE (docker por defecto; ver tools/lib.sh).
# Requiere además zip y msgfmt para empaquetar.
.PHONY: build test analyse package e2e tools tools-update clean

build:      ## tests unitarios + análisis estático + zip
	tools/build.sh

test:       ## lint + PHPUnit (PHP 8.2, 8.4, 8.5)
	tools/check.sh

analyse:    ## PHPStan contra el código de GLPI 11.0.13 y 12.0.2
	tools/phpstan.sh

package:    ## solo el zip, sin tests ni análisis
	tools/package.sh

e2e:        ## todo lo anterior + e2e con GLPI 11 y 12 + Samba AD
	tools/build.sh --e2e

tools:      ## descarga PHPUnit (serie 11.5) y PHPStan (versión y hash fijados)
	tools/fetch-tools.sh

tools-update: ## vuelve a descargar PHPUnit para tomar la última 11.5.x
	tools/fetch-tools.sh --update

clean:
	rm -rf dist .cache .phpunit.cache
	-tests/e2e/down.sh
