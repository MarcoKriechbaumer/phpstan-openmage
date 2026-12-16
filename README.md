# phpstan-openmage

[![CI](https://github.com/MarcoKriechbaumer/phpstan-openmage/actions/workflows/ci.yml/badge.svg)](https://github.com/MarcoKriechbaumer/phpstan-openmage/actions/workflows/ci.yml)
[![License: OSL-3.0](https://img.shields.io/badge/license-OSL--3.0-blue.svg)](LICENSE)
[![PHP >=8.1](https://img.shields.io/badge/php-%3E%3D8.1-777bb4.svg)](composer.json)

Static checks for OpenMage / Magento 1 code: PHPStan rules plus three
command line scripts. Run them on every change, locally or in CI, before
anything is deployed.

Magento 1 code fails quietly. An observer for an event core no longer fires
is never called, a method OpenMage removed only crashes when that line runs,
and since OpenMage 20.17.0 a class rewrite under an old `*_mysql4` node is
ignored without a message. Generic PHPStan misses most of this: it does not
know which core code OpenMage removed and never reads `config.xml` or `.phtml`
templates.

For everyday development (features, fixes, every merge request) the rules
report N+1 loads, SQL built by interpolation, frontend actions that write to
the database without any guard, raw adapter access outside resource models
and hardcoded store IDs.

For OpenMage upgrades they report references to the 1053 classes and 157
methods OpenMage removed between 19.4.0 and 20.19.6. Two scripts check what
PHPStan cannot see: `bin/check-config-classes` for observers, cron jobs and
rewrites in `config.xml` and `system.xml` that point to removed code or never
fire, `bin/check-templates` for removed methods in `.phtml` templates. Both
read the installed version from `app/Mage.php` and tell findings that are
broken now from those that only break on upgrade.

`bin/openmage-report` turns all findings into one readable HTML report, see
[below](#binopenmage-report-a-readable-report).

## Installation

```bash
composer require --dev corecommerce/phpstan-openmage
```

With [`phpstan/extension-installer`](https://github.com/phpstan/extension-installer)
the rules are loaded automatically. Without it, include them in your own
`phpstan.neon`:

```neon
includes:
    - vendor/corecommerce/phpstan-openmage/extension.neon
```

### Magento core on the analysis path

OpenMage core is not a Composer dependency of a module, so PHPStan reports
every `Mage_*` class as unknown unless you add core to its scan path, e.g.:

```neon
parameters:
    scanFiles:
        - /path/to/openmage/app/Mage.php
    scanDirectories:
        - /path/to/openmage/app/code/core
        - /path/to/openmage/lib
        - /path/to/openmage/vendor/shardj/zf1-future/library
```

In CI, a shallow clone of the OpenMage release you target
(`git clone --depth 1 --branch v20.19.6 https://github.com/OpenMage/magento-lts.git`
plus `composer install --no-dev --no-plugins --no-scripts` in it for
zf1-future) is enough for these paths. For real return
types behind factory aliases (`Mage::getModel('catalog/product')`), combine
this package with
[`macopedia/phpstan-magento1`](https://github.com/macopedia/phpstan-magento1).
The two do not overlap: that package teaches PHPStan how Magento 1 works,
this one adds OpenMage-specific rules on top. Note that its bootstrap loads
the shop's classes for real through Magento's autoloader: on a shop with
code that is incompatible with PHP 8 or OpenMage 20 (a method signature that
no longer matches core, an abstract method left unimplemented), the PHPStan
workers die with a fatal error and the result is empty. Fix or exclude that
code, or run without it.

### Project overrides and shims

When you analyse a shop rather than a single module, also scan its own
overrides of core classes and its compatibility shims, usually everything
under `app/code/local/Mage`. Otherwise `openmage.removedClass` and
`openmage.removedMethod` report code that works in this shop.

```neon
parameters:
    scanDirectories:
        - app/code/local/Mage
    excludePaths:
        analyse:
            - app/code/local/Mage
```

Note the `analyse:` key: a plain `excludePaths` list excludes the files from
scanning as well, so PHPStan would not see the shims at all.

Two more things to exclude when you analyse a whole shop:

- **Code that no longer parses.** Old bundled libraries (TCPDF copies in
  `app/code/local` are a common case) still use PHP 5 syntax such as
  `$string{0}`. PHPStan stops with parse errors and reports the run as
  incomplete. That code cannot run on PHP 8 either, so exclude it from
  analysis.
- **Test code.** PHPUnit tests that ship inside modules (`Test/` or `tests/`
  directories) set up fixtures with raw SQL and loops on purpose, which
  `openmage.directSqlOutsideResource` and `openmage.loadInLoop` report.

```neon
parameters:
    excludePaths:
        analyse:
            - app/code/local/tcpdf
            - app/code/*/*/*/Test/*
            - app/code/*/*/*/tests/*
```

## Running it locally, in CI and for AI coding agents

All three tools are plain command line programs. PHPStan exits non-zero when
it reports errors, `check-config-classes` and `check-templates` exit with 1
on findings, so each of them can fail a build. On a shop with known findings,
record them in a baseline first (PHPStan's own `--generate-baseline`, and
"Baselines for the two scripts in CI" below), so only new findings fail.

A GitHub Actions job for a shop repository (any other CI runs the same
commands):

```yaml
- run: composer install --no-progress
- run: vendor/bin/phpstan analyse --no-progress
- run: vendor/bin/check-config-classes . --baseline=check-config-classes.baseline.json
- run: vendor/bin/check-templates . --baseline=check-templates.baseline.json
```

The same commands make a quality gate for AI coding agents. The checks give
the same result on every run, so an agent can run them after each change and
fix what they report before it hands the code back. Put the instruction in
the file your agent reads (`AGENTS.md`, `CLAUDE.md` or similar):

```text
After changing PHP, XML or .phtml files, run:
  vendor/bin/phpstan analyse --no-progress --error-format=raw
  vendor/bin/check-config-classes .
  vendor/bin/check-templates .
Fix every new finding before you finish. Do not add findings to a baseline
or to ignoreErrors to make a check pass.
```

## Rules

| Identifier                          | What it finds                                                                  | Status |
|-------------------------------------|--------------------------------------------------------------------------------|--------|
| `openmage.loadInLoop`               | Entity `load($id)` inside a loop (classic N+1)                                 | active |
| `openmage.removedClass`             | Any reference to a removed core class (`new`, `extends`, `implements`, static calls, constants, `instanceof`, `catch`, type declarations) | active, 1053 entries (19.4.0 -> 20.19.6) |
| `openmage.removedMethod`            | Call to a method removed from a core class (e.g. `addMinimalPrice()`)           | active, 157 entries (19.4.0 -> 20.19.6) |
| `openmage.hardcodedStoreId`         | Literal, non-zero store ID in store-scope calls                                | active |
| `openmage.directSqlOutsideResource` | Raw adapter call (`query`, `fetch*`, `prepare`, writes) outside a resource model | active, opinionated (see below) |
| `openmage.interpolatedSql`          | SQL or a select condition built by interpolating / concatenating non-constant values instead of binding them | active, everywhere incl. resource models |
| `openmage.unguardedFrontendWrite`   | Frontend controller action that writes to the database without form key, login check or `preDispatch()` guard | active, heuristic |
| `openmage.removedAlias`             | `Mage::getModel('...')` etc. with a removed factory alias                       | opt-in: no shipped entries, fires only for aliases you add (see below) |

Every rule and every single registry entry can be switched off, see
"Turning rules or entries off".

### Registry status in detail

**`removedClasses`** holds 1053 entries: every class and interface of
`app/code/core`, `lib/Varien` and `lib/Mage` that OpenMage removed between
`v19.4.0` and `v20.19.6`. They were generated by walking the source trees
release by release along the 20.x line (`tools/update-registries.sh
--rebuild`), so each entry names the release that dropped it, and classes
that a later release added back are left out. Empty classes that only
extended another class were compatibility shims and name their replacement;
the rest (mostly whole removed modules such as XmlConnect or the Authorize.Net
Direct Post integration) have no drop-in replacement.

`Zend_*` classes are left out on purpose: OpenMage deleted its own overrides
of them, but ZF1 itself still ships via `shardj/zf1-future`, so the classes
keep existing.

**`removedAliases`** (factory aliases such as `'catalog/product'`) is empty.
These aliases live in Magento's XML configuration (`<class>` nodes in
`config.xml`), not in the PHP class path, so a file diff like the one above
cannot find them. That would need its own diff over the
`<global><models>` / `<global><blocks>` / `<global><helpers>` nodes of the
`config.xml` files between two versions. Until then `openmage.removedAlias`
only fires for aliases you add yourself (see "Extending the registries").

The registries can be regenerated for another version range or extended by
hand, see CONTRIBUTING.md.

### Automatic updates

`.github/workflows/update-registries.yml` checks OpenMage's tags once a day.
For a new release it appends the classes, methods and events that release
removed to `config/removed-classes.neon`, `config/removed-methods.neon` and
`config/removed-events.neon` (each note says `Removed in X.`), updates the
entry counts and the version in this README, adds a CHANGELOG entry and opens
a pull request. It also stops with an error if the release changes
which events `Mage_Core_Controller_Varien_Front::init()` dispatches, since
the dead-observer check in `bin/check-config-classes` depends on that list.
The same script runs locally: `tools/update-registries.sh [tag]`.

The workflow opens the pull request with the `REGISTRY_PR_TOKEN` secret, a
fine-grained PAT with Contents and Pull requests write access to this repo.
Without it, the default `GITHUB_TOKEN` is used, which requires "Allow GitHub
Actions to create and approve pull requests" in the repo settings and does
not trigger CI on the pull request.

### `openmage.removedClass` in detail

A class that PHPStan can still resolve is not reported, because the project
ships it itself. The typical case is a compatibility shim in
`app/code/local`, e.g. `Mage_Core_Model_Mysql4_Abstract` re-added so that
third-party modules keep working on 20.17.0 and later. Put those shims on
PHPStan's scan path (see "Project overrides and shims" above), otherwise
every module that extends them is reported. A class that still resolves
from OpenMage's own directories (`app/code/core`, `lib/Varien`, `lib/Mage`)
is reported anyway: the core on the scan path is older than the release that
removed it, so the reference works today and breaks on upgrade. The note
names that release, see "Broken now or on upgrade" below.

### `openmage.loadInLoop` in detail

Only `load()` calls with at least one argument are reported: entity loads
always take an id, while `Varien_Data_Collection::load()` is normally called
without one. `foreach`, `for`, `while` and `do`-`while` loops are covered,
including the conditions that run on every pass (`while ($row =
$stmt->fetch())` style loops over a raw result are a common place for these
calls). The iterated expression of a `foreach` and the init part of a `for`
run once and are not reported. Each call is reported by its innermost loop
only, and closures, functions and classes declared inside a loop body are
not descended into.

A `load()` that only runs when a lookup map has no entry is a fallback and
is not reported: the else branch of
`isset($map[$id]) ? $map[$id] : ...->load($id)` (also with
`array_key_exists()` and as `if (isset($map[$id])) { ... } else { ... }`)
and the right side of `$map[$id] ?? ...->load($id)`. A `load()` that fills
the map (`if (!isset($cache[$id])) { $cache[$id] = ...->load($id); }`) is
still reported: without a batch load before the loop it runs once per id.

### `openmage.removedMethod` in detail

`config/removed-methods.neon` holds 157 `Class::method` entries generated with
`tools/generate-removed-methods.php` from the v19.4.0 and v20.19.6 source
trees (`app/code/core`, `lib/Varien`, `lib/Mage`). Only public and protected,
non-magic methods of classes that exist in both versions count. A method
that moved to a parent class or trait is not "removed", and neither is one
that moved down to a subclass: `Varien_Object::getOrigData()` now lives in
`Mage_Core_Model_Abstract`, but values typed as `Varien_Object` (e.g.
`$event->getDataObject()`) are models at runtime, so reporting it would mostly
produce false positives. Classes whose hierarchy leaves the scanned tree are
skipped rather than guessed. Every note names the release that removed the
method (`Removed in 20.17.0.`, plus `was deprecated: ...` when the method had
a `@deprecated` tag), found like the removed classes by comparing v19.4.0 with
each 20.x release in turn. Example:
`Mage_Catalog_Model_Resource_Product_Collection::addMinimalPrice()` and
`addFinalPrice()` are gone, `addPriceData()` replaces both.

A call is reported when the receiver type is (or extends) the registry class
and no longer has the method, so an entry you add yourself for a method that
moved down the hierarchy only fires on receivers that really lost it. Without
core on the analysis path only an exact class-name match (e.g. from a `@var`
tag) is reported. Receivers typed as `mixed` are never reported by method name
alone, so untyped `Mage::getModel()` results are only covered if something
resolves their type.

A project that re-adds a removed method through a local override of the core
class (`app/code/local/Mage/Core/Block/Abstract.php` declaring `htmlEscape()`)
needs that override on the scan path as well, see "Project overrides and
shims". If PHPStan still picks the core copy of the class, switch the entry
off as described in "Turning rules or entries off".

A method the receiver still has is reported when the installed core itself
still declares it on the registry class: the core on the scan path predates
its removal, so the call breaks on upgrade. A subclass or local override that
declares the method keeps it quiet.

### `openmage.hardcodedStoreId` in detail

Covers instance calls (`Mage::app()->getStore(3)`,
`$store->setCurrentStore(3)`) as well as the static shortcuts
(`Mage::getStoreConfig('path', 3)`, `Mage::getStoreConfigFlag('path', 3)`).
These are two different AST node types (`MethodCall` vs. `StaticCall`), so
there are two rule classes (`HardcodedStoreIdRule` and
`HardcodedStoreIdStaticCallRule`) sharing one message trait. `0`
(default/admin scope) is deliberately not reported.

### `openmage.directSqlOutsideResource` in detail, known limitation

OpenMage does not load core classes through Composer, so PHPStan usually
cannot resolve the full hierarchy of `Mage_Core_Model_Resource_Db_Abstract`
and friends. The rule therefore falls back to a naming convention: a class
counts as "resource-like" (and is exempt) if its own name or a reflectable
parent name contains `_Resource_`, ends with `_Resource`, or contains
`Resource_Db_Abstract`, `Resource_Db_Collection_Abstract` or
`Varien_Data_Collection_Db`.

The receiver is checked too: when PHPStan knows its class and that class is
not a `Zend_Db_*` / `Varien_Db_*` / `Magento_Db_*` class or `PDO` (e.g.
`DOMXPath::query()` or an HTTP client), the call is not reported. When the
receiver type is unknown, the method name alone decides for `query()` and
the `fetch*()` methods. `prepare()`, `exec()` and the writes (`insert*()`,
`update()`, `delete()`) are model methods too, so they are only reported on
a receiver PHPStan knows to be an adapter or `PDO`. `Mage_Core_Model_Resource::getConnection()`
returns `false|Varien_Db_Adapter_Interface`; the `false` is ignored for this
check. A prepared statement
with bound values is safer than an interpolated query, but it is still
direct SQL outside a resource model. Fetches on a statement are not
reported separately.

The rule is opinionated: raw adapter calls in helpers, observers or import
scripts are common in third-party modules and not always wrong. Run it on
your own code, or switch it off (see "Turning rules or entries off") if it
does not fit your project.

`Mage.php` types `Mage::getSingleton()` and `Mage::getModel()` as
`false|Mage_Core_Model_Abstract|object`, so the connection in

```php
$connection = Mage::getSingleton('core/resource')->getConnection('core_write');
$connection->update($table, $bind, $where);
```

would be untyped and the `update()` invisible. The package therefore
resolves the one alias `core/resource` to `Mage_Core_Model_Resource` itself
(`CoreResourceFactoryReturnTypeExtension`). Other aliases are left to
`macopedia/phpstan-magento1`, see "Magento core on the analysis path".

Standalone entry scripts that bootstrap their own autoloader and use plain
`PDO` instead of `Mage::app()` (a lightweight endpoint next to `index.php`
that calls a class under `app/code/local`) cannot use resource models at all, so the finding cannot
be fixed there. Ignore it for those classes:

```neon
parameters:
    ignoreErrors:
        -
            identifier: openmage.directSqlOutsideResource
            path: app/code/local/Vendor/Module/Model/Standalone.php
```

### `openmage.interpolatedSql` in detail

Reported when the SQL handed to `query()`, `exec()`, `prepare()` or a
`fetch*()` method, the condition of `where()` / `orWhere()` / `having()` /
`orHaving()`, the join condition of `join*()`, or the string `$where` of an
adapter's `update()` / `delete()` is put together from a non-constant value:

```php
$read->fetchAll("SELECT * FROM foo WHERE entity_id = {$productId}");    // reported
$select->where('a.store_id = ' . $storeId);                             // reported
$read->fetchAll('SELECT * FROM foo WHERE entity_id = ?', [$productId]); // bound: fine
$select->where('a.store_id = ?', $storeId);                             // bound: fine
```

This is where SQL injection happens, so it has its own identifier and is
reported inside resource models as well. When the SQL is a local variable,
the expressions assigned to it in the same function are followed
(`$sql = '...'; $sql .= ' AND ' . $x; $adapter->query($sql);`).

A part counts as safe when PHPStan knows it is a constant, a number or a
numeric string (`(int) $id`, an `int` parameter, a class constant), or when
it is `quote()` / `quoteInto()` / `quoteIdentifier()`, a table name helper
(`getTable()`, `getTableName()`, `getMainTable()`, ...), an adapter SQL
builder (`getCheckSql()`, `getConcatSql()`, ...), a select used as a
subquery, or `implode()` over values of a safe type
(`implode(',', array_map('intval', $ids))`). Everything else is reported,
including ids read from the database and table aliases held in variables:
the rule cannot tell them from request input. Review the findings in this
order: values that come from the request first.

### `openmage.unguardedFrontendWrite` in detail

Every frontend route is public: anyone can call it, crawlers follow links to
it, and another site can trigger it in a visitor's browser (CSRF). The rule
reports actions (`*Action()` methods) of `Mage_Core_Controller_Front_Action`
subclasses that write to the database without any guard. A write is
`save()` / `delete()` without arguments (models), an adapter `insert*()` /
`update()` / `delete()`, or `query()` / `exec()` with SQL that starts with
`INSERT`, `UPDATE`, `DELETE`, `REPLACE`, `TRUNCATE`, `ALTER`, `DROP` or
`CREATE`. A guard is a call to `_validateFormKey()`, `isLoggedIn()` or
`authenticate()` in the same action, or a `preDispatch()` declared by the
controller or a parent outside `Mage_Core_Controller_*` (e.g. extending
`Mage_Customer_AccountController`). Each action is reported once, at its
first write.

Only calls directly in the action method count, for writes and guards
alike: a write in a model or helper called from the action is not seen, and
neither is a guard there. Admin controllers
(`Mage_Adminhtml_Controller_Action`) are not checked. Payment gateway
callbacks legitimately write without a form key; check that they verify the
gateway's signature and ignore them:

```neon
parameters:
    ignoreErrors:
        -
            identifier: openmage.unguardedFrontendWrite
            message: '#Vendor_Payment_CallbackController::notifyAction\(\)#'
```

The parent classes have to be resolvable, so OpenMage core must be on the
scan path.

## `bin/check-config-classes`: checking config.xml

PHPStan only ever sees PHP AST, never XML. An observer that still points to
a removed class stops firing, with no PHP error that any of the rules
above could see. For that there is a standalone script (not a PHPStan rule)
that uses the same registries:

```bash
vendor/bin/check-config-classes /path/to/magento
```

By default it checks `app/code/local/*/*/etc/config.xml` and
`app/code/community/*/*/etc/config.xml` (override with `--code-pools=`) for
**observer declarations** (`<observers><name><class>...</class></name></observers>`,
anywhere under global/frontend/adminhtml/crontab). Depending on whether the
value contains a `/` it is checked either as an alias (against
`removedAliases`) or as a class name (against `removedClasses`).

```bash
vendor/bin/check-config-classes /var/www/magento --format=json
```

Exit code 0 = nothing found, 1 = findings or usage error, so it can be used
in CI directly.

Every finding has a kind (`kind` in the JSON, `check.<kind>` in
`openmage-report`), each described in a section below:

| Kind | Finds |
|---|---|
| `class`, `alias` | Observers pointing to a removed core class or factory alias |
| `removedEvent`, `removedObserverMethod` | Observers for events core no longer dispatches, or whose core method was removed |
| `missingObserverMethod` | Observers whose method does not exist on their own class |
| `cronClass`, `cronMethod` | Cron jobs whose model or method was removed |
| `deadRewrite` | Rewrites of removed core classes |
| `deprecatedNode` | Rewrites and table definitions under a pre-1.6 resource group name |
| `systemXmlClass` | `source_model`, `backend_model`, `frontend_model` in system.xml pointing to removed classes |
| `areaEvent` | Front controller init observers declared in an area scope |
| `adminRouter` | Modules with their own admin frontName |

`bin/check-templates` adds `templateMethod` for `.phtml` files.

**Deliberately not covered:** model/block/helper group definitions
(`<models><group><class>`) hold a class *prefix*, not a class name, so they
can never match a registry entry. Layout XML `type="alias"` block
declarations throw a visible fatal when rendered, so they are not a silent
failure like a dead observer. The extension's own replacement class of a
rewrite is not checked here either: its `extends Mage_Removed_Class` is in
its PHP file and already covered by `openmage.removedClass`. What a rewrite
points *at* is a different matter, see the next section.

### Rewrites of removed core classes

`<global><models|blocks|helpers><group><rewrite><name>` replaces the class
core builds for `group/name`. If OpenMage removed that core class (it is in
`config/removed-classes.neon`), core never asks for `group/name` any more, so
the rewrite is dead and the extension's class silently never runs. Example:
`<catalog><rewrite><convert_adapter_catalog>` rewrites
`Mage_Catalog_Model_Convert_Adapter_Catalog`, removed in 20.19.4.

The script reports it as `deadRewrite` at the line of the rewrite node, with
the removed core class, the registry note and the replacement class that no
longer runs. The core class is resolved like
`Mage_Core_Model_Config::getGroupedClassName()`: the group's `<class>` prefix
from the core modules' `config.xml` of the scanned installation, or
`Mage_<Group>_Model` / `_Block` / `_Helper` without one, plus the name.
Rewrites outside `<global>` are not used by core and are ignored. If you
rewrite the class on purpose because a package brings it back, put the
finding in the baseline.

### Models in system.xml

The script also scans `app/code/<pool>/*/*/etc/system.xml` (same
`--code-pools`) for `<source_model>`, `<backend_model>` and
`<frontend_model>` that point to a class OpenMage removed (`systemXmlClass`).
They are read on sections, groups and fields wherever core reads them:
`source_model` and `backend_model` on fields, `frontend_model` (a block) on
sections, groups and fields. A value with a `/` is a `group/name` alias
(model type for `source_model` / `backend_model`, block type for
`frontend_model`) resolved like `getGroupedClassName()` through the core
prefixes of the scanned installation, one without is a literal class name,
which core accepts too. A `::method` suffix on `source_model`
(`paypal/config::getApiAuthenticationMethods`) is cut off before the lookup.
The value is matched against `config/removed-classes.neon` and
`removedAliases`, and reported at the line of the node.

Unlike a dead observer this is not silent. `Mage_Adminhtml_Block_System_Config_Form`
builds every field of the section when the page is opened: a missing
`source_model` throws "Source model ... is not found", a missing
`backend_model` throws "Invalid config field backend model" (also in
`Mage_Adminhtml_Model_Config_Data::save()`, so the section cannot be saved
either), and a missing `frontend_model` ends in a PHP error (`new` of an unknown
class, or `initForm()` on `false` for a section). The whole System > Configuration section of
the module is unusable, so it is reported as `fatal` in `bin/openmage-report`.
Other nodes of system.xml (`clone_model`, `comment` models) are not checked.

### Observers for removed events and methods

Two more ways for an observer to stop running without an error:

- **Removed events** (`removedEvent`): the observer listens to an event core
  no longer dispatches, listed in `config/removed-events.neon`. OpenMage has
  no marker for removed events, so `tools/generate-removed-events.php`
  compares the `dispatchEvent()` calls of v19.4.0 and v20.19.6 and only lists
  an event when 20.19.6 has no trace of it at all: no literal dispatch, no
  built event name that matches (`$this->_eventPrefix . '_prepare_form'`), no
  string literal holding it. Most events that look removed in a plain text
  diff were only reformatted or moved to `_eventPrefix`. The four that are
  really gone belong to modules OpenMage removed (Poll, Sendfriend,
  XmlConnect). Each note starts with the release that stopped dispatching the
  event (`Removed in 20.0.0.`); a note you write by hand should do the same.
  Poll and Sendfriend can be reinstalled as packages
  (`openmage/module-mage-poll`, `openmage/module-mage-sendfriend`); if you
  did that, put these findings in the baseline.
- **Removed observer methods** (`removedObserverMethod`): the observer's
  `<class>` is a core class (or a `group/name` alias resolving to one) and
  its `<method>` is in `config/removed-methods.neon`.
  `Mage_Core_Model_App::_callObserverMethod()` skips a missing method
  silently, outside developer mode. Aliases are resolved through the core
  modules' `<global><models>` prefixes of the scanned installation, rewrites
  are not followed.

Observers with `<type>disabled</type>` are skipped in both cases.

### Observers whose method does not exist

An observer in a local or community `config.xml` whose `<method>` is not
declared on the observer's own class (`missingObserverMethod`). A typo or a
refactor leaves it dead without an error:
`Mage_Core_Model_App::_callObserverMethod()` skips a missing method outside
developer mode and only throws in developer mode.

The `<class>` is a literal class name or a `group/name` alias. Aliases are
resolved with the model group prefixes of the core modules and of all scanned
local/community `config.xml` files, and model rewrites declared there
(`<global><models><group><rewrite>`) are followed, as
`getGroupedClassName()` does. The class must resolve to a file under
`app/code/local` or `app/code/community` (`Foo_Bar_Model_Observer` to
`Foo/Bar/Model/Observer.php`, local first); core classes are covered by the
removed observer methods check above. The method is looked up in that file and
along its `extends` chain (local, community, core, `lib/`), case-insensitively,
with a regex over the source without comments, not a parser. The observer is
skipped without a finding whenever the answer is uncertain: the class or a
parent cannot be found as a file (Composer, an unknown parent), or a class in
the chain uses a trait. A `__call()` does not keep the observer alive: core
checks it with `method_exists()`, which ignores `__call()`. Observers with
`<type>disabled</type>` are skipped.

### Cron jobs for removed models and methods

A cron job in `<crontab><jobs><job_code><run><model>group/name::method</model>`
is reported when it can never run:

- **Removed model** (`cronClass`): the alias is in the `removedAliases`
  registry, or it resolves to a class in `config/removed-classes.neon`.
- **Removed method** (`cronMethod`): the alias resolves to a core class and
  the method is in `config/removed-methods.neon`.

At runtime `Mage_Cron_Model_Observer::_processJob()` throws "Invalid callback"
when `Mage::getModel()` returns false or the method is missing. The exception
is caught: the job never runs and every scheduled run ends as status `error`
in `cron_schedule`, with the message in its `messages` column. Nothing is
logged to a file and nothing shows in the admin except that table, so a dead
job usually goes unnoticed. Both `<crontab>` and `<default><crontab>` are
read. Core accepts only the `group/name::method` form, a literal class name
fails there already, so it is not checked. Aliases are resolved like for
observers, rewrites are not followed.

### Dead area-scoped observers

The script also reports observers for `controller_front_init_before` and
`controller_front_init_routers` that are declared under `<frontend>` or
`<adminhtml>` instead of `<global>`. `Mage_Core_Model_App::run()` loads only
the global events before the front controller initialises its routers; area
events are loaded later in `Mage_Core_Controller_Varien_Action::preDispatch()`.
A custom router registered in an area scope therefore never runs, silently
(`areaEvent`). Core does it right: `Mage_Cms` registers its router under `<global><events>`.

### Own admin routers

Modules that declare their own admin frontName
(`<admin><routers><foo><args><frontName>`) are reported as well
(`adminRouter`).
`Mage_Core_Controller_Varien_Router_Admin::addModule()` accepts such a route
only while "Admin routing compatibility mode for extensions"
(`admin/security/extensions_compatibility_mode`) is enabled, a setting core
itself labels as increasing the risk of automated attacks: the module's admin
controllers stay reachable under their own URL, outside a custom admin path.
Without the mode, the module's admin pages are gone. The finding names the
`<adminhtml><args><modules>` entry that adds the controllers to the core
admin router instead.

### Rewrites under the old resource group names

OpenMage 20.17.0 removed the `<deprecatedNode>` support. Until 20.16.0, 42
core resource groups carried it, e.g. `<salesrule_resource>` with
`<deprecatedNode>salesrule_mysql4</deprecatedNode>`, and core honoured
`<rewrite>` and `<entities>` declared under the old pre-1.6 name
(`config/deprecated-nodes.neon` lists all 42 pairs). Since 20.17.0 both are
ignored without a message: the core class runs instead of the extension's
rewrite, and the table definition is gone. The script reports every child of `<global><models><old>/<rewrite>`
and `<entities>` where `<old>` is such a name, with the new group name to move
it to (`deprecatedNode`). Shops on 20.16 or older should run it before the
upgrade. Other settings under the old node, a bare `<class>` for example, are
not reported. Neither is an entry also declared under the current name, in
the same or another module: keeping both is how many modules were fixed for
20.17.0 while still supporting older releases.

## `bin/check-templates`: removed methods in templates

`openmage.removedMethod` cannot see `.phtml` templates: PHPStan does not
analyse them by default, and `$this` is untyped there. Yet that is where
`$this->htmlEscape()` and `$this->urlEscape()` live, and where they fail
worst. `Mage_Core_Block_Template::fetchView()` catches the error, so outside
developer mode the block renders empty and nothing is logged unless
`dev/log/active` is on. The script reports these calls as `templateMethod`.

```bash
vendor/bin/check-templates /path/to/magento [--format=json]
```

It scans every `.phtml` under `app/design` for `$this->method(...)` and
`...helper(...)->method(...)` (both `Mage::helper()` and `$this->helper()`)
and checks the method against the entries of `config/removed-methods.neon`
for `Mage_Core_Block_Abstract`, `Mage_Core_Block_Template` and
`Mage_Core_Helper_Abstract`. Every template block and helper extends these,
so a method removed there is gone everywhere. Methods that the installation
re-adds through a local override of the base class
(`app/code/local/Mage/Core/Block/Abstract.php` declaring `htmlEscape()`, a
common compatibility fix) are not reported. Other receivers
(`$this->getChild('x')->...`, `$product->...`) are left out, since their class
is unknown without type information.

Exit code 0 = nothing found, 1 = findings or usage error.

## Baselines for the two scripts in CI

On an existing shop both scripts usually start with findings that will not be
fixed right away (own admin routers of many modules, for example). Like
PHPStan's baseline, record them once and let CI fail only on new ones:

```bash
vendor/bin/check-config-classes . --generate-baseline=check-config-classes.baseline.json
vendor/bin/check-templates . --generate-baseline=check-templates.baseline.json

# in CI
vendor/bin/check-config-classes . --baseline=check-config-classes.baseline.json
vendor/bin/check-templates . --baseline=check-templates.baseline.json
```

Entries match by file (relative to the Magento root), kind and value with a
count, not by line number, so edits elsewhere in a file do not break the
match. A baseline entry that no longer matches fails the run too: after a
fix, regenerate the baseline so the fixed problem cannot come back unnoticed.

## Broken now or on upgrade

The registry notes name the release that removed a class, method or event
("Removed in 20.17.0."). On a shop that still runs an older release, part of
the findings work today and only break once it is upgraded. Both scripts and
the report tell the two apart:

- `check-config-classes` and `check-templates` read the installed version
  from `app/Mage.php` (`--installed-version=20.16.0` overrides it). Findings
  of a newer release come last, under "only break on upgrade"; in JSON their
  `upgrade` field holds that release. Both kinds count for the exit code.
- `openmage-report` does the same from `--root` (or `--installed-version`):
  `report.html` gets a "Broken now / Only on upgrade" filter and a "from
  20.17.0" badge, `findings.csv` an `upgrade` column, the terminal a count.
- `openmage.removedClass` and `openmage.removedMethod` report classes and
  methods the older core on the scan path still has (see above), so a shop
  analysed with its own core sees what the upgrade breaks.

Analysing against the core of the release you plan to upgrade to remains the
other way: then every finding is broken on that release.

## `bin/openmage-report`: a readable report

PHPStan's own output lists findings file by file. On a whole shop with
hundreds of them, `openmage-report` turns PHPStan's JSON into something to
work through:

```bash
vendor/bin/phpstan analyse --error-format=json > phpstan-result.json
vendor/bin/check-config-classes . --format=json > check-config.json
vendor/bin/check-templates . --format=json > check-templates.json

vendor/bin/openmage-report phpstan-result.json --root=. \
    --check=check-config.json --check=check-templates.json
```

It writes three files to the current directory (`--out=<dir>` for another):

- `report.html`: one self-contained page, no internet needed. Findings are
  grouped by rule, most urgent first, under five categories (security,
  fatal, bug, performance, architecture), with the code line of each
  finding. Filter by category, rule, owner (the vendor from
  `app/code/<pool>/<Vendor>/`) and context (admin, frontend or shared, cron
  / CLI, setup script), or search. A click on a row shows the full message.
  The browser's Print gives a PDF.
- `findings.csv`: the data, for spreadsheets and as the baseline of a later
  run.
- `REPORT.md`: the same as plain text.

![report.html of a demo shop: findings grouped by rule under category cards, with filters, search and new findings marked](docs/report-example.png)

The terminal gets an overview per category and rule with the vendors that
have the most findings, here for the same demo shop run with `--baseline`:

```text
Example shop  2026-12-03 19:17
                                    total  new-gone  most findings
SECURITY
  unguardedFrontendWrite                3        +1  Acme 2, Vendorx 1
  interpolatedSql                       3        +1  Acme 2, Example 1
FATAL
  removedMethod                         1         =  Example 1
BUG
  variable.undefined                    1         =  Vendorx 1
PERFORMANCE
  loadInLoop                            2        -1  Acme 1, Example 1
ARCHITECTURE
  directSqlOutsideResource              2         =  Acme 2
  + 1 findings in 1 inactive modules, not counted

Compared with prev.csv: 2 new, 1 gone
  +1 unguardedFrontendWrite
      local/Acme/Newsletter/controllers/IndexController.php:27  $this->_getQuote()->setCouponCode($code)->save();
  +1 interpolatedSql
      local/Acme/Catalog/Model/Resource/Product.php:91  $select->where('e.entity_id IN (' . implode(',', $ids) . ')');
  -1 loadInLoop
      local/Acme/Catalog/Block/Category/View.php:52  $category = Mage::getModel('catalog/category')->load($id);
```

Besides the `openmage.*` findings, the report includes the few generic
PHPStan findings that are real bugs often enough to read each one
(`variable.undefined`, `arguments.count`, `class.notFound` on `extends` /
`implements`, `staticMethod.notFound` on `parent::`). Findings in modules
switched off in `app/etc/modules` (`<active>false</active>`) are listed
separately and not counted. PHPStan's paths may come from a container
(`/shop/app/...`); everything before `app/` is cut, and `--root` is where
the code lines are read.

**Comparing runs.** `--baseline=<old findings.csv>` marks new findings in
`report.html` ("only new" filter), lists the gone ones, and prints new and
gone per rule on the terminal (the first five each, `--all` for every one).
Findings match by rule, file and code line, so line numbers shifted by
edits elsewhere do not count as a change. To compare each run with the
previous one, rename `findings.csv` before the run and pass it:

```bash
[ -f findings.csv ] && mv findings.csv findings.prev.csv
# ... phpstan analyse ...
vendor/bin/openmage-report phpstan-result.json --root=. --baseline=findings.prev.csv
```

The report time follows `TZ` (e.g. `-e TZ=Europe/Berlin` for a container).

## Turning rules or entries off

Every finding carries its rule identifier, so PHPStan's own `ignoreErrors`
switches off a whole rule or, combined with a message pattern, single
registry entries:

```neon
parameters:
    ignoreErrors:
        # a whole rule
        -
            identifier: openmage.directSqlOutsideResource
        # one registry entry, e.g. a method your project re-adds
        -
            identifier: openmage.removedMethod
            message: '#Mage_Core_Block_Abstract::htmlEscape\(\)#'
            reportUnmatched: false
```

A removed method in third-party code that the shop fixes through a
`config.xml` rewrite of the calling class stays reported: PHPStan analyses
the original file and does not know about rewrites. Ignore it by path:

```neon
parameters:
    ignoreErrors:
        -
            identifier: openmage.removedMethod
            path: app/code/community/Vendor/Module/Model/Thing.php
```

## Extending the registries

`config/removed-classes.neon` ships with 1053 entries and
`config/removed-methods.neon` with 157 entries (both 19.4.0 -> 20.19.6), see
"Registry status in detail" above. `config/deprecations.neon` (factory
aliases) is empty. Add your own entries in your project:

```neon
# your phpstan.neon
includes:
    - vendor/corecommerce/phpstan-openmage/extension.neon

parameters:
    openmage:
        removedAliases:
            'catalog/convert_adapter_product': 'Removed in 20.x. Use the ImportExport flow instead.'
        removedClasses:
            'Mage_Some_Removed_Class': 'Removed in 20.x. Use Mage_Some_Replacement instead.'
        removedMethods:
            'Mage_Some_Class::oldMethod': 'Removed in 20.x. Use newMethod() instead.'
```

Your entries are merged with the shipped ones; they do not replace them. To
drop a shipped entry, ignore its findings (see "Turning rules or entries
off").

## Development

```bash
composer install
composer test       # PHPUnit, including a RuleTestCase per rule
composer analyse    # self-check of this package with PHPStan level 8
```

CI (`.github/workflows/ci.yml`) runs PHPUnit on PHP 8.1 to 8.5, a syntax
check of the PHP, template and XML files and the PHPStan self-check.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md), especially for the format of new
registry entries and the coding style (PER Coding Style 3.0, strict_types,
one rule = one responsibility).

## License

[OSL-3.0](LICENSE), matching OpenMage core itself.

Maintained by Marco Kriechbaumer, [CoreCommerce Technologies](https://corecommerce.ge).
