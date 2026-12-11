<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Finds cron jobs in config.xml that can never run, because their
 * <crontab><jobs><job><run><model>group/name::method</model> points to
 *   - a model alias OpenMage core removed, or an alias that resolves to a
 *     removed core class (kind "cronClass"), or
 *   - a method removed from the core class it resolves to (kind "cronMethod").
 * Mage_Cron_Model_Observer::_processJob() calls Mage::getModel() and
 * method_exists(); when either fails it throws "Invalid callback", which is
 * stored in the messages column of cron_schedule (status "error") on every
 * scheduled run. Nothing else shows it.
 *
 * Core only accepts the "group/name::method" form (REGEX_RUN_MODEL), so a
 * literal class name never resolves and is not looked at here. The alias is
 * resolved like ObserverChecker does; rewrites are not followed.
 */
final class CronJobChecker
{
    /** Where core reads jobs from: crontab/jobs and default/crontab/jobs. */
    private const MODEL_XPATH = '/config/crontab/jobs/*/run/model | /config/default/crontab/jobs/*/run/model';

    private const RUN_MODEL_REGEX = '#^([a-z0-9_]+/[a-z0-9_]+)::([a-z0-9_]+)$#i';

    /**
     * @param array<string, string> $removedClasses class => note
     * @param array<string, string> $removedAliases factory alias => note
     * @param array<string, string> $removedMethods "Class::method" => note
     * @param array<string, string> $modelPrefixes lower-cased model group => class prefix
     */
    public function __construct(
        private readonly array $removedClasses,
        private readonly array $removedAliases,
        private readonly array $removedMethods,
        private readonly array $modelPrefixes = [],
    ) {
    }

    /**
     * @return ConfigClassFinding[]
     */
    public function checkFile(string $filePath): array
    {
        $dom = new \DOMDocument();

        $previousSetting = libxml_use_internal_errors(true);
        $loaded = @$dom->load($filePath);
        libxml_clear_errors();
        libxml_use_internal_errors($previousSetting);

        if (!$loaded) {
            return [];
        }

        $aliases = array_change_key_case($this->removedAliases);
        $methods = array_change_key_case($this->removedMethods);
        $findings = [];

        foreach ((new \DOMXPath($dom))->query(self::MODEL_XPATH) ?: [] as $node) {
            if (!$node instanceof \DOMElement || preg_match(self::RUN_MODEL_REGEX, trim($node->textContent), $run) !== 1) {
                continue;
            }

            $job = $node->parentNode?->parentNode;
            $jobCode = $job instanceof \DOMElement ? $job->nodeName : '';
            $line = $node->getLineNo();

            $class = ObserverChecker::resolveClass($run[1], $this->modelPrefixes);
            $note = $aliases[strtolower($run[1])] ?? $this->removedClasses[$class] ?? null;
            if ($note !== null) {
                $findings[] = new ConfigClassFinding(
                    $filePath,
                    $line,
                    $run[1],
                    'cronClass',
                    sprintf('cron job "%s" never runs. %s', $jobCode, $note),
                );
                continue;
            }

            $key = $class . '::' . $run[2];
            if (isset($methods[strtolower($key)])) {
                $findings[] = new ConfigClassFinding(
                    $filePath,
                    $line,
                    $key,
                    'cronMethod',
                    sprintf('cron job "%s" never runs. %s', $jobCode, $methods[strtolower($key)]),
                );
            }
        }

        return $findings;
    }
}
