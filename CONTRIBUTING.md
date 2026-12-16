# Contributing

## Setup

```bash
git clone git@github.com:MarcoKriechbaumer/phpstan-openmage.git
cd phpstan-openmage
composer install
```

## Tests & analysis

```bash
composer test       # PHPUnit
composer analyse    # PHPStan level 8 self-check (own rules over src/ + tests/)
```

Both must be green before every PR; CI enforces it anyway.

## Adding a rule

1. `src/Rules/<Name>Rule.php`, one responsibility per class, implement
   `Rule<T>`, don't forget the PHPDoc generics annotation
   (`@implements Rule<T>`).
2. PHPStan only passes statement and expression nodes to rules (plus its own
   virtual nodes), not every AST child. Pick a node type that PHPStan
   actually dispatches and cover it with a test.
3. Assign a unique `identifier()` in the format `openmage.<camelCase>`.
4. Add a service entry in `extension.neon`. New parameters also need an
   entry in `parametersSchema`, otherwise PHPStan rejects the config.
5. Add a `tests/data/<name>.php` fixture (as small as possible, one clear
   trigger case plus a negative case where useful, as in
   `direct-sql-in-resource-model.php`).
6. Add `tests/Rules/<Name>RuleTest.php` using `RuleTestCase`.
7. Add the rule to the table in `README.md`.
8. Add an entry under `[Unreleased]` in `CHANGELOG.md`.

A few building blocks already exist:

- A rule that needs to see a whole method (several calls together) uses a
  collector plus a rule on `CollectedDataNode`, like
  `UnguardedFrontendWriteRule` with `src/Collectors/FrontendActionCollector.php`.
- `src/Parser/AssignedExpressionsVisitor.php` records what was assigned to
  local variables (used to see how an SQL string was built). Node visitors
  need the `phpstan.parser.richParserNodeVisitor` tag in `extension.neon`
  and, in tests, in a small config returned by `getAdditionalConfigFiles()`.
- `bin/openmage-report` lives in `src/Report/` and `resources/report.html`
  (the page; the data replaces its `/*DATA*/null` placeholder as JSON). A
  new rule gets its category in `ReportBuilder::category()`, its place in
  `RULE_ORDER` and a one-line explanation in `INTRO`.
- Tests that need core classes to be reflectable `require_once` a stub file
  from `tests/data/*-stubs.php` in `getRule()`, typed like the real class.

## Registry entries (`config/deprecations.neon`, `config/removed-classes.neon`)

`config/removed-classes.neon`, `config/removed-methods.neon` and
`config/removed-events.neon` are generated, not hand-written, and kept current by the scheduled
`update-registries` workflow (see README, "Automatic updates"). To update by
hand or for a specific release:

```bash
tools/update-registries.sh [target-tag]            # append / regenerate up to target
tools/update-registries.sh --rebuild v20.18.0      # recreate removed-classes from v19.4.0
```

The generators behind it are `tools/generate-removed-classes.php`,
`tools/generate-removed-methods.php` (both parse the source trees with
`tools/collect-classes.php`) and `tools/generate-removed-events.php`.
`tools/update-docs.php` then updates the counts and the version in
`README.md` and adds the `CHANGELOG.md` entry.

`removed-events.neon` needs a look before merging: OpenMage has no marker
for a removed event, so the generator compares the `dispatchEvent()` calls
of both trees and keeps an event as soon as the new tree has any trace of it
(a built name that matches, a string literal holding it). Check each new
entry against both trees. The note of an entry can be edited by hand (e.g.
"Renamed to `foo_bar_after` in 20.20.0, observe that instead."): the next
regeneration keeps it as long as the event stays removed, notes in the
generator's own wording are rewritten.

Use the real class name for every entry. Controllers in particular are not
named after their file path:
`app/code/core/Mage/Adminhtml/controllers/SurveyController.php` declares
`Mage_Adminhtml_SurveyController`.

`config/deprecations.neon` (factory aliases) stays empty. Those are XML
config entries (`<class>` nodes), not a file path diff, and therefore outside
what `--format=neon` can capture (see README). PRs adding a `config.xml` diff
mechanism are welcome.

## Coding style

PER Coding Style 3.0, `declare(strict_types=1)` in every file, `final class`
for rules unless there is an explicit reason for inheritance.
