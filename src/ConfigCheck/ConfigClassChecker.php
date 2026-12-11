<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Checks config.xml files for references to OpenMage core classes and
 * factory aliases that were removed - the case PHPStan's RemovedClassRule /
 * RemovedFactoryAliasRule structurally cannot catch, since PHPStan only ever
 * visits PHP source, never XML. A silently-dead observer is exactly this:
 * still declared, class no longer resolvable, no PHP file involved at all.
 *
 * Checked: observer class declarations (//observers/<name>/class), matched
 * anywhere under global/frontend/adminhtml/crontab scopes. These can be
 * written either as a literal class name or, far more commonly, as a
 * "group/alias"-style reference resolved through the same factory mechanism
 * as Mage::getModel(). Matched against removedClasses or removedAliases
 * respectively, based on whether the value contains "/".
 *
 * Not checked: model/block/helper group definitions
 * (/config/global/{models,blocks,helpers}/<group>/class). Their value is a
 * class *prefix* (e.g. Foo_Bar_Model), not a class name, so it can never
 * equal an entry of the removedClasses registry.
 *
 * Deliberately out of scope for v1: layout XML block type="alias"
 * declarations (app/design/.../layout/*.xml) are a third place aliases
 * appear, not covered here - a broken layout block reference throws a
 * visible fatal on render, so it is far less of a "silent" failure mode
 * than a dead observer, and was de-prioritized accordingly. Class rewrites
 * (/config/global/models/<group>/rewrite/<name>) are not checked here
 * either: the rewrite node names the *extension's own* replacement class,
 * and the `extends Mage_Some_Removed_Class` reference in that class's PHP
 * file is already covered by RemovedClassRule. Whether the rewritten
 * *core* class still exists is a different question, answered by
 * DeadRewriteChecker.
 */
final class ConfigClassChecker
{
    private const OBSERVER_CLASS_XPATH = '//observers/*/class';

    /**
     * @param array<string, string> $removedClasses class => replacement note
     * @param array<string, string> $removedAliases factory alias => replacement note
     */
    public function __construct(
        private readonly array $removedClasses,
        private readonly array $removedAliases,
    ) {
    }

    /**
     * @return ConfigClassFinding[]
     */
    public function checkFile(string $filePath): array
    {
        $dom = new \DOMDocument();
        $dom->preserveWhiteSpace = false;

        $previousSetting = libxml_use_internal_errors(true);
        $loaded = @$dom->load($filePath);
        libxml_clear_errors();
        libxml_use_internal_errors($previousSetting);

        if (!$loaded) {
            return [];
        }

        $xpath = new \DOMXPath($dom);
        $findings = [];

        foreach ($xpath->query(self::OBSERVER_CLASS_XPATH) ?: [] as $node) {
            if ($node instanceof \DOMNode) {
                $findings = array_merge($findings, $this->_checkNode($node, $filePath));
            }
        }

        return $findings;
    }

    /**
     * @return ConfigClassFinding[]
     */
    private function _checkNode(\DOMNode $node, string $filePath): array
    {
        $value = trim($node->textContent);
        if ($value === '') {
            return [];
        }

        $line = $node->getLineNo();

        if (str_contains($value, '/')) {
            if (!isset($this->removedAliases[$value])) {
                return [];
            }

            return [new ConfigClassFinding($filePath, $line, $value, 'alias', $this->removedAliases[$value])];
        }

        if (!isset($this->removedClasses[$value])) {
            return [];
        }

        return [new ConfigClassFinding($filePath, $line, $value, 'class', $this->removedClasses[$value])];
    }
}
