# Changelog

All notable changes to this package are documented here.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versioning follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

## [1.1.0] - 2026-12-16

### Changed
- CI also runs the tests on PHP 8.5.
- README: the intro says what the checks are for and when to run them,
  installation comes right after it, and a new section shows how to run the
  checks in CI and as a quality gate for AI coding agents.
- Registries updated to OpenMage 20.19.6: one new removed method
  (`Mage_ProductAlert_AddController::testObserverAction`), 157 methods in
  total; no new removed classes or events.
- `tools/update-registries.sh` (and with it the scheduled workflow) also
  updates the entry counts and the version in the README and adds a
  CHANGELOG entry, so the registry pull request is ready to merge.

## [1.0.0] - 2026-12-11

First release.

### PHPStan rules
- `openmage.loadInLoop`: entity `load($id)` inside `foreach`, `for`, `while`
  and `do`-`while` loops (N+1 queries), including per-pass loop conditions.
  A `load()` that is only the fallback of a lookup map is not reported.
- `openmage.removedClass`: references to core classes removed between
  OpenMage 19.4.0 and 20.19.5 (1053 entries) in `new`, `extends`,
  `implements`, static calls, constants, `instanceof`, `catch` and type
  declarations. Classes the project ships outside core (compatibility shims,
  overrides) are not reported; classes an older core on the scan path still
  has are, since they break on upgrade.
- `openmage.removedMethod`: calls to methods removed from core classes (156
  entries), with the same handling of shims and older cores.
- `openmage.removedAlias`: removed factory aliases in `Mage::getModel()` and
  friends (no shipped entries, add your own).
- `openmage.hardcodedStoreId`: literal, non-zero store IDs in store-scoped
  calls.
- `openmage.directSqlOutsideResource`: raw adapter and `PDO` calls (`query`,
  `fetch*`, `prepare`, `exec`, writes) outside resource models.
- `openmage.interpolatedSql`: SQL, select and join conditions built by
  interpolating or concatenating non-constant values instead of binding
  them, following the local variables the SQL is assembled in.
- `openmage.unguardedFrontendWrite`: frontend controller actions that write
  to the database without form key, login check or own `preDispatch()`.
- `Mage::getSingleton('core/resource')` / `Mage::getModel('core/resource')`
  are typed as `Mage_Core_Model_Resource`, so connections from it are
  recognised as adapters.
- Every registry note names the release that removed the class, method or
  event (`Removed in 20.17.0.`).

### Tools
- `bin/check-config-classes`: checks `config.xml` and `system.xml` of
  local/community modules for observers pointing to removed classes or
  aliases (`class`, `alias`), observers for events core no longer dispatches
  (`removedEvent`) or whose method was removed (`removedObserverMethod`) or
  never existed (`missingObserverMethod`), cron jobs for removed models or
  methods (`cronClass`, `cronMethod`), rewrites of removed core classes
  (`deadRewrite`), rewrites and table definitions under pre-1.6 resource
  group names ignored since 20.17.0 (`deprecatedNode`), removed source,
  backend and frontend models in `system.xml` (`systemXmlClass`), front
  controller observers in an area scope (`areaEvent`) and modules with their
  own admin frontName (`adminRouter`).
- `bin/check-templates`: calls to removed block and helper methods in
  `.phtml` templates (`templateMethod`).
- Both scripts read the installed OpenMage version from `app/Mage.php` (or
  `--installed-version=<x.y.z>`) and list findings that only break on
  upgrade separately, and support `--baseline` / `--generate-baseline` for
  CI.
- `bin/openmage-report`: turns PHPStan's JSON and the two scripts' output
  into `report.html`, `findings.csv` and `REPORT.md`, with an overview on the
  terminal, a "broken now / on upgrade" split and `--baseline` comparison
  between runs.
- Scheduled workflow and `tools/update-registries.sh` that keep the
  registries current with new OpenMage releases.

[Unreleased]: https://github.com/MarcoKriechbaumer/phpstan-openmage/compare/v1.1.0...HEAD
[1.1.0]: https://github.com/MarcoKriechbaumer/phpstan-openmage/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/MarcoKriechbaumer/phpstan-openmage/releases/tag/v1.0.0
