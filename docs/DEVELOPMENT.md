# Development

How to build, test and package the plugin. For the user-facing description see the [README](../README.md).

## Container engine

Tests, analysis and e2e run in containers, with no PHP installed on the machine. The engine is the
`docker` command **by default, with no detection at all**. To use Podman (because there is no `docker`
wrapper, or because it is outside `PATH`) export `CONTAINER_ENGINE` once, with a single command or a
full path:

```
export CONTAINER_ENGINE=podman                    # or the full path: /path/to/podman
```

## Full build

From the sources: unit tests, static analysis, packaging and, optionally, e2e. It stops at the first
step that fails, so nothing is packaged with red tests or analysis.

```
make                 # PHPUnit (PHP 8.2, 8.4, 8.5) + PHPStan (GLPI 11 and 12) + zip   = tools/build.sh
make e2e             # the above + e2e on GLPI 11 and 12 using the zip                = tools/build.sh --e2e
make test            # lint and PHPUnit only
make analyse         # PHPStan only
make package         # the zip only
```

Only the engine is needed: `zip`, `unzip` and `msgfmt` also run in a container (image built from
`tools/package.Dockerfile` on first use). `tools/build.sh` options: `--skip-tests`, `--skip-analysis`,
`--versions "8.2"`.

The result is `dist/ldappwdreminder-<version>.zip` (plus its `.sha256`). The version comes from
`LDAPPWDREMINDER_VERSION` in `setup.php`. The zip is **reproducible** (same sources, same hash) and
holds only what GLPI needs inside `plugins/ldappwdreminder/`: `setup.php`, `hook.php`, `src/`,
`front/`, `locales/` (with the `.mo` files compiled from the `.po`), `README.md`, `README.es.md`,
`CHANGELOG.md`, `logo.png` and `docs/`. It has no `tests/`, `tools/` or anything from git.

## Unit tests (PHPUnit)

No Composer: PHPUnit and PHPStan run as **PHARs**. `tools/fetch-tools.sh` downloads them to
`.cache/tools/`:

- **PHPUnit, floating 11.5 series:** the latest 11.5.x, with no pinned hash. `tools/fetch-tools.sh
  --update` refreshes it; the resolved version is in `.cache/tools/phpunit.version`.
- **PHPStan, pinned** by version and SHA-256 in the script.

The tests live in `tests/Unit/` and cover the pure logic (FILETIME, window, anti-duplicate policy,
LDAP parsing, theme palette and template), without booting GLPI. They run on PHP 8.2, 8.4 and 8.5; the
LDAP-escaping ones are skipped if the image has no `ext-ldap`. `tests/bootstrap.php` brings its own
PSR-4 autoloader.

## Static analysis (PHPStan)

`tools/phpstan.sh` analyses the plugin at **level 8 against the real source code of GLPI 11.0.13 and
12.0.2** (it downloads their `src/` to `.cache/` the first time). That way it catches calls to APIs
missing in one of the two versions: for example, `DBmysql::insertOrDie()` passes against 11 and fails
against 12. The plugin is only valid if it passes against both.

## End-to-end tests (tests only, never production)

`make e2e` tests **the zip**, not the repo tree. It starts the **official images** GLPI 11.0.13
(port 8011) and 12.0.2 (port 8012), MariaDB 11.8.x and a Samba AD DC container with test accounts, and
checks on each GLPI: installation, simulation, real sending (queue, alerts, tags, PHP log),
anti-duplicates, running from the web and from the image's CLI worker, uninstall and reinstall. It
exits non-zero if anything fails and removes the environment when done (`KEEP=1` keeps it).

Each test account exercises one path: in window with email, in window without email, outside the
window (FGPP), no expiry, disabled, "change now" (`pwdLastSet=0`) and one that does not exist in GLPI.

To work with the environment by hand:

```
tests/e2e/up.sh          # containers and network (PLUGIN_DIR=<folder> to mount another version)
tests/e2e/provision.sh   # AD accounts, LDAP directory, user import, plugin install
tests/e2e/down.sh        # removes everything
```

Web login: `glpi` / `glpi`, choosing *GLPI internal database* as the source.

The differences between GLPI 11 and 12 found during development are in
[GLPI-11-vs-12.md](GLPI-11-vs-12.md).
How the expiration is computed, how users are matched and how the task runs (web, CLI and
containers) is in [INTERNALS.md](INTERNALS.md).

Translations are in `locales/` (`.po`; the `.mo` files are compiled when packaging). To recompile by
hand: `msgfmt -o locales/ca_ES.mo locales/ca_ES.po`.
