<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\Report;

use CoreCommerce\PHPStanOpenMage\OpenMageVersion;

/**
 * Turns PHPStan's JSON output (and optionally the JSON of check-config-classes
 * / check-templates) into report rows:
 *
 *   rule, category, owner, context, location, code, message, group
 *
 * - owner: the vendor from the path (app/code/<pool>/<Vendor>/...), or
 *   `design/<package>` for templates.
 * - context: where the code runs, guessed from the path (setup script,
 *   cron / CLI, admin, frontend or shared, other).
 * - group: `openmage` (this package's findings), `generic` (PHPStan's own
 *   findings that are real bugs often enough, see isGenericWorthALook()) or
 *   `inactive module` (any finding in a module switched off in
 *   app/etc/modules). All other generic PHPStan findings are left out.
 */
final class ReportBuilder
{
    public const GROUP_OPENMAGE = 'openmage';
    public const GROUP_GENERIC = 'generic';
    public const GROUP_INACTIVE = 'inactive module';

    /** Rule order in the report: most urgent first. */
    public const RULE_ORDER = [
        'openmage.unguardedFrontendWrite',
        'openmage.interpolatedSql',
        'check.adminRouter',
        'check.deprecatedNode',
        'openmage.removedClass',
        'openmage.removedMethod',
        'check.templateMethod',
        'check.class',
        'check.alias',
        'check.deadRewrite',
        'check.systemXmlClass',
        'openmage.removedAlias',
        'check.removedObserverMethod',
        'check.missingObserverMethod',
        'check.removedEvent',
        'check.cronClass',
        'check.cronMethod',
        'check.areaEvent',
        'openmage.hardcodedStoreId',
        'openmage.loadInLoop',
        'openmage.directSqlOutsideResource',
    ];

    public const CATEGORIES = ['security', 'fatal', 'bug', 'performance', 'architecture'];

    public const INTRO = [
        'openmage.unguardedFrontendWrite' => 'Frontend actions that write to the database without form key, login check or own preDispatch(). Every frontend route is public: read each one. Payment gateway callbacks are expected here; check that they verify the gateway signature.',
        'openmage.interpolatedSql' => 'SQL built by interpolating or concatenating values instead of binding them with ?. Where SQL injection happens: check first whether the value can come from the request.',
        'check.adminRouter' => 'Modules with their own admin frontName. They only work in the admin routing compatibility mode, which keeps their admin pages reachable outside a custom admin path.',
        'check.deprecatedNode' => 'Rewrites and table definitions under the pre-1.6 name of a core resource group (salesrule_mysql4). OpenMage 20.17.0 stopped honouring them: the core class runs instead of the rewrite, silently.',
        'openmage.removedClass' => 'References to classes OpenMage removed. Fatal error when the code runs or the class is loaded.',
        'openmage.removedMethod' => 'Calls to methods OpenMage removed. Fatal error when the line runs.',
        'check.templateMethod' => 'Templates calling block or helper methods OpenMage removed. The block renders empty in production.',
        'check.class' => 'config.xml observers pointing to removed classes. The observer silently stops firing.',
        'check.alias' => 'config.xml observers pointing to removed factory aliases. The observer silently stops firing.',
        'check.systemXmlClass' => 'system.xml source_model, backend_model or frontend_model values pointing to classes OpenMage removed. Core throws when it builds the System > Configuration page (and on save for a backend_model), so the section cannot be opened.',
        'check.deadRewrite' => 'config.xml class rewrites of core classes OpenMage removed. Core never asks for the rewritten class any more, so the replacement class silently never runs.',
        'check.removedObserverMethod' => 'config.xml observers calling a method OpenMage removed from the core class. The observer silently stops firing (an exception in developer mode).',
        'check.missingObserverMethod' => 'config.xml observers whose method does not exist on their own local/community class or its parents, usually a typo or a refactor. The observer silently never runs (an exception in developer mode).',
        'check.removedEvent' => 'config.xml observers for events OpenMage no longer dispatches. They never fire. Events of a removed module come back if that module is reinstalled as a package.',
        'check.cronClass' => 'Cron jobs whose model alias OpenMage removed. Mage::getModel() returns false, the job never runs and cron_schedule records an error on every run.',
        'check.cronMethod' => 'Cron jobs calling a method OpenMage removed from the core class. The job never runs and cron_schedule records an error on every run.',
        'check.areaEvent' => 'Observers for front controller init events declared in an area scope. They never fire.',
        'openmage.hardcodedStoreId' => 'Literal store IDs in store-scoped calls. Breaks as soon as store IDs differ between environments.',
        'openmage.loadInLoop' => 'One load() per loop pass (N+1 queries). Performance, not correctness: worth fixing where the loop is large or on a frontend path.',
        'openmage.directSqlOutsideResource' => 'Adapter calls outside a resource model. Architecture, not a bug: move the query into a resource model when the code is touched anyway.',
        'variable.undefined' => 'Undefined variables, often an Error instead of the intended exception or code path.',
        'arguments.count' => 'Calls with the wrong number of arguments.',
        'class.notFound' => 'Classes extending or implementing an unknown class or interface: fatal as soon as the class is loaded.',
        'staticMethod.notFound' => 'parent:: calls to a method the parent does not have.',
    ];

    /** @var array<string, true>|null */
    private ?array $inactiveModules = null;

    /** @var array<string, list<string>> */
    private array $fileLines = [];

    /**
     * @param ?string $installedVersion OpenMage version of the shop; findings
     *     whose message names a newer release are marked as breaking only on
     *     upgrade (row field "upgrade")
     */
    public function __construct(
        private readonly string $magentoRoot,
        public readonly ?string $installedVersion = null,
    ) {
    }

    public static function category(string $rule): string
    {
        return match ($rule) {
            'openmage.unguardedFrontendWrite', 'openmage.interpolatedSql', 'check.adminRouter' => 'security',
            'openmage.removedClass', 'openmage.removedMethod', 'class.notFound', 'staticMethod.notFound',
            'check.templateMethod', 'check.class', 'check.alias', 'openmage.removedAlias', 'check.systemXmlClass' => 'fatal',
            'variable.undefined', 'arguments.count', 'openmage.hardcodedStoreId', 'check.areaEvent',
            'check.removedEvent', 'check.removedObserverMethod', 'check.missingObserverMethod', 'check.cronClass', 'check.cronMethod',
            'check.deprecatedNode', 'check.deadRewrite' => 'bug',
            'openmage.loadInLoop' => 'performance',
            default => 'architecture',
        };
    }

    /**
     * @param array<mixed> $phpstanResult decoded `phpstan analyse --error-format=json`
     * @return list<array<string, string>>
     */
    public function fromPhpstan(array $phpstanResult): array
    {
        $rows = [];
        $files = is_array($phpstanResult['files'] ?? null) ? $phpstanResult['files'] : [];
        foreach ($files as $file => $data) {
            $path = self::relativePath((string) $file);
            $messages = is_array($data) && is_array($data['messages'] ?? null) ? $data['messages'] : [];
            foreach ($messages as $message) {
                if (!is_array($message)) {
                    continue;
                }

                $rule = (string) ($message['identifier'] ?? '');
                $line = (int) ($message['line'] ?? 0);
                $code = $this->codeLine($path, $line);
                $text = (string) ($message['message'] ?? '');
                $isOpenMage = str_starts_with($rule, 'openmage.');
                if (!$isOpenMage && !self::isGenericWorthALook($rule, $text, $code)) {
                    continue;
                }

                $rows[] = $this->row($rule, $path, $line, $code, $text, $isOpenMage ? self::GROUP_OPENMAGE : self::GROUP_GENERIC);
            }
        }

        return $rows;
    }

    /**
     * @param array<mixed> $checkResult decoded `check-config-classes` / `check-templates --format=json`
     * @return list<array<string, string>>
     */
    public function fromCheck(array $checkResult): array
    {
        $rows = [];
        foreach ($checkResult as $finding) {
            if (!is_array($finding) || !isset($finding['file'], $finding['kind'])) {
                continue;
            }

            $path = self::relativePath((string) $finding['file']);
            $value = (string) ($finding['value'] ?? '');
            $rows[] = $this->row(
                'check.' . $finding['kind'],
                $path,
                (int) ($finding['line'] ?? 0),
                $value,
                trim($value . ': ' . ($finding['note'] ?? ''), ': '),
                self::GROUP_OPENMAGE,
            );
        }

        return $rows;
    }

    /**
     * Modules with `<active>false</active>` in app/etc/modules/*.xml. Read with
     * regular expressions: the declarations are flat, and this way the report
     * runs on PHP builds without an XML extension.
     *
     * @return list<string>
     */
    public function inactiveModules(): array
    {
        if ($this->inactiveModules === null) {
            $this->inactiveModules = [];
            foreach (glob($this->magentoRoot . '/app/etc/modules/*.xml') ?: [] as $declaration) {
                $xml = (string) preg_replace('/<!--.*?-->/s', '', (string) file_get_contents($declaration));
                preg_match_all('#<([A-Za-z0-9]+_[A-Za-z0-9_]+)>(.*?)</\1>#s', $xml, $modules, PREG_SET_ORDER);
                foreach ($modules as $module) {
                    if (preg_match('#<active>\s*(false|0|off)\s*</active>#i', $module[2]) === 1) {
                        $this->inactiveModules[$module[1]] = true;
                    }
                }
            }
        }

        return array_keys($this->inactiveModules);
    }

    /**
     * PHPStan's own findings that are real bugs often enough to read each one.
     */
    public static function isGenericWorthALook(string $rule, string $message, string $code): bool
    {
        return match ($rule) {
            'variable.undefined', 'arguments.count' => true,
            'class.notFound' => preg_match('/ (extends unknown class|implements unknown interface) /', $message) === 1,
            'staticMethod.notFound' => str_contains($code, 'parent::'),
            default => false,
        };
    }

    /**
     * The path from `app/` on. PHPStan reports absolute paths, often from
     * inside a container (/shop/app/...), so the prefix is cut, not matched.
     */
    public static function relativePath(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        if (str_starts_with($file, 'app/')) {
            return $file;
        }

        $position = strpos($file, '/app/');

        return $position === false ? ltrim($file, '/') : substr($file, $position + 1);
    }

    public static function owner(string $path): string
    {
        if (preg_match('#^app/code/[^/]+/([^/]+)/#', $path, $match) === 1) {
            return $match[1];
        }

        if (preg_match('#^app/design/[^/]+/([^/]+)/#', $path, $match) === 1) {
            return 'design/' . $match[1];
        }

        return 'other';
    }

    public static function context(string $path): string
    {
        return match (true) {
            preg_match('#/(sql|data)/#', $path) === 1 => 'setup script',
            preg_match('#/(Cron|Shell)/|Cron\.php$|^shell/#i', $path) === 1 => 'cron / CLI',
            preg_match('#Adminhtml|/adminhtml/#i', $path) === 1 => 'admin',
            preg_match('#/(Observer|Block|controllers|Helper|Model)/|^app/design/frontend/#', $path) === 1 => 'frontend or shared',
            default => 'other',
        };
    }

    /**
     * @return array<string, string>
     */
    private function row(string $rule, string $path, int $line, string $code, string $message, string $group): array
    {
        $this->inactiveModules();
        $module = preg_match('#^app/code/[^/]+/([^/]+)/([^/]+)/#', $path, $match) === 1 ? $match[1] . '_' . $match[2] : null;
        if ($module !== null && isset($this->inactiveModules[$module])) {
            $group = self::GROUP_INACTIVE;
        }

        return [
            'rule' => $rule,
            'category' => self::category($rule),
            'owner' => self::owner($path),
            'context' => self::context($path),
            'location' => $path . ':' . $line,
            'code' => $code,
            'message' => $message,
            'group' => $group,
            'upgrade' => OpenMageVersion::breaksOnUpgradeTo($message, $this->installedVersion) ?? '',
        ];
    }

    private function codeLine(string $path, int $line): string
    {
        if (!isset($this->fileLines[$path])) {
            $file = $this->magentoRoot . '/' . $path;
            $this->fileLines[$path] = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES) ?: []) : [];
        }

        return trim($this->fileLines[$path][$line - 1] ?? '');
    }
}
