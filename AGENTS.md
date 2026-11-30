# AGENTS.md

TYPO3 extension `px_dbmigrator` (Composer: `portrino/px_dbmigrator`).
It provides the console command `migration:migrateall`, which executes
pending migration files (`*.sql`, `*.typo3`, `*.sh`) from a configured
folder once per installation, so data changes can be shipped through git.

## Support matrix

TYPO3 13.4 and 14 on PHP 8.2–8.5. Every change must work on all of them:

- No syntax newer than PHP 8.2: e.g. no `new Foo()->bar()` without
  parentheses (8.4), no typed class constants (8.3). Don't raise the PHP sets
  in `Build/rector.php` while 8.2 is supported.
- Only public TYPO3 API. Check the class docblock for `@internal` in the core
  sources of each version under `.Build/<version>/vendor/typo3/`.
- The `ExtEmConfRector` constraints in `Build/rector.php`, `require` in
  `composer.json`, `constraints` in `ext_emconf.php` and the compatibility
  table in the README must match the support matrix.

## How it works

- `MigrateCommand` (`migration:migrateall`, registered in
  `Configuration/Services.yaml`, not schedulable: migrations belong into the
  deployment, not into a scheduler task) reads the extension settings
  `migrationFolderPath` (relative to `Environment::getPublicPath()`; empty,
  the template default, means `<project>/migrations` so migrations stay out
  of a separate web root; a stored former default `migrations` is
  deliberately not reinterpreted, existing files would be ignored),
  `mysqlBinaryPath` and `typo3BinaryPath` (`ext_conf_template.txt`).
  `typo3BinaryPath` replaced `typo3cmsBinaryPath`, which is still read as a
  fallback. Keep the new setting's template default empty: TYPO3 merges
  template defaults into the existing configuration, so a non-empty default
  would overrule a configured legacy value.
- Files run in filename order (`SortableDirectoryIterator`, plain `strcmp`,
  so `10.sql` sorts before `2.sql`; the README recommends timestamp
  prefixes). Directories are skipped.
- Per file type:
  - `sql`: piped into the `mysql` binary with the credentials of the
    `Default` connection; any output line containing `ERROR` counts as failure.
  - `typo3` and its former name `typo3cms` (keep supporting it: the
    registry key contains the extension, so renamed files would run again):
    every non-empty line not starting with `#` or `//` is passed
    as arguments to the TYPO3 CLI binary, run from the public path (so
    relative binary paths resolve from there); non-zero exit status fails.
    Default binary: `<project>/vendor/bin/typo3` (Composer) or
    `<public>/typo3/sysext/core/bin/typo3` (classic). The former template
    default `./vendor/bin/typo3` counts as not configured.
  - `sh`: run with `/usr/bin/env sh` from the public path.
  - Any other extension is not executed but still recorded as done.
- State lives in `sys_registry`, namespace `PxDbmigrator`, key
  `migrationStatus:<basename>` (`tstamp`, `success`). The run stops at the
  first failing file and doesn't record it, so it runs again next time.
  Migrations only go forward, there is no rollback.
- Name, description and `schedulable: false` live only in the
  `Services.yaml` tag. Don't switch to `#[AsCommand]` while v13 is
  supported: TYPO3 13 registers attribute commands as schedulable, the
  opt-out `#[AsNonSchedulableCommand]` only exists since v14. Once v13 is
  dropped, use `#[AsCommand]` plus `#[AsNonSchedulableCommand]` and remove
  the tag.
- `updateObsoleteRegistryNamespace()` renames the legacy namespace
  `Appzap\Migrator` (from the forked `typo3-migrator`) on every run. Keep it,
  old installations depend on it.
- `exec()`/`shell_exec()` are allowed only in the three `migrate*File()`
  methods (`disallowedFunctionCalls` in `Build/phpstan.neon`). Executing
  shell commands is the purpose of the extension, but keep it confined
  there; extending that list needs a reason.

## Workflow

DDEV (typo3-multi-version-extension add-on) with one Composer instance per
TYPO3 version in `.Build/13`, `.Build/14`; tools and the extension's own dev
dependencies live in `.Build/vendor` (`ddev composer install` at the root).

- `ddev start`, `ddev install all` (set up the instances),
  `ddev 13 typo3 migration:migrateall`, `ddev all <cmd>`.
- `ddev composer ci`: static checks (composer normalize, JSON/YAML/TypoScript
  lint, PHP lint, PHP-CS-Fixer with the TYPO3 coding standard, Rector dry
  run, PHPStan level 8 with strict, deprecation, disallowed-calls and
  type-coverage rules). `ddev composer fix:php:cs` fixes code style,
  `ddev composer fix:php:rector` applies Rector.
- The CI (`.github/workflows/ci.yml`) runs `composer ci:static` on PHP 8.2,
  8.3, 8.4 and 8.5. `composer.lock` isn't committed.
- PHPStan: fix the cause, don't suppress or baseline errors.
- Overrides for the add-on (extension key, TYPO3 versions) belong in
  `.ddev/docker-compose.zz-project.yaml` and `.ddev/.setup/project.sh`, not
  in add-on-managed (`#ddev-generated`) files.

## Testing

PHPUnit 11 with `typo3/testing-framework` and `konradmichalik/ttt`. Every
change needs a test that calls the code the way a caller would.

- `Tests/Unit` (`Build/phpunit.xml.dist`): code without TYPO3 bootstrap,
  e.g. `SortableDirectoryIterator` on a temp directory.
- `Tests/Functional` (`Build/phpunit-functional.xml.dist`): `MigrateCommand`
  through the `CommandRegistry` and `CommandTester` against a real database
  and the real `mysql` binary. The DB defaults are DDEV's (`db`, `root`/`root`);
  set `typo3Database*` env vars to use another database.
- `ddev test [13|14|all] [phpunit options]` runs both suites inside every
  add-on instance (`.Build/<version>`), so against each supported TYPO3
  version. `ADDITIONAL_PACKAGES` in `.ddev/.setup/project.sh` installs the test tools
  there.
  `ddev composer test` runs them at the root, against the one TYPO3 version
  in `.Build/vendor`.
- `Build/tests-bootstrap.php` serves both setups: in the instances this
  package is a path dependency, so it registers the `Tests` namespace itself.
- The functional test instance is shared by all tests of a class: clean up
  files in `setUp()`. Set `TYPO3_CONF_VARS` with `#[WithTypo3ConfVars]`
  (applied after `setUp()`, restored even on failure), not by hand.
- The command `chdir()`s into the public path; `MigrateCommandTest` restores
  the working directory in `tearDown()`.
- `Tests/Acceptance` only holds the add-on's site package fixture.

## Releases

- SemVer. Keep `version` in `ext_emconf.php` and `extra.typo3/cms.version`
  in `composer.json` in sync with the tag. Don't put a top-level `version`
  into composer.json, Packagist takes it from the tag.
- `ext_emconf.php` is still needed for v13 classic mode and the TER upload.
  TYPO3 v14 ignores it as long as `composer.json` has
  `extra.typo3/cms.version` and `extra.typo3/cms.Package.providesPackages`
  (deprecation #108345). `providesPackages` stays an empty object `{}`; Fractor
  skips composer.json because its printer would drop it. v14 takes the
  extension title from the `composer.json` description, before ` - `.
- Release targets: Packagist (`portrino/px_dbmigrator`), TER (extension key
  `px_dbmigrator`, uploaded by `.github/workflows/publish.yml` on every pushed
  tag). `composer prepare-release` strips the dev files.

## Git

Commit subject prefixes `[FEATURE]`, `[TASK]`, `[BUGFIX]`, `[CLEANUP]`
(changes without functional effect), following the TYPO3 commit message rules
(https://docs.typo3.org/m/typo3/guide-contributionworkflow/main/en-us/Appendix/CommitMessage.html):
imperative subject, capitalized after the prefix, under 52 chars if possible,
never over 72; body wrapped at 72 explaining what and why. TYPO3-Core-only
footers (`Resolves:`, `Releases:`, `Change-Id:`) don't apply.

Keep commit bodies short (a few lines): the publish workflow uses the
message of the tagged commit as the release description in the TER.
