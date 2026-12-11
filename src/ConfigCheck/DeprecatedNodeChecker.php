<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Finds <rewrite> and <entities> declared under the pre-1.6 name of a core
 * resource group (<global><models><salesrule_mysql4>).
 *
 * Until OpenMage 20.16.0 each core resource group carried a <deprecatedNode>
 * naming its old group, and Mage_Core_Model_Config::getGroupedClassName() and
 * Mage_Core_Model_Resource::getEntity() honoured rewrites and table
 * definitions under the old name. OpenMage 20.17.0 removed that (magento-lts
 * PR #5327): such a rewrite is ignored, the core class runs instead, and such
 * a table definition is ignored too. Nothing is logged.
 *
 * An entry that is also declared under the current group name, in the same
 * file or any other scanned config.xml (Magento merges them all), is not
 * reported: the old one is a harmless leftover of that fix.
 */
final class DeprecatedNodeChecker
{
    /**
     * @param array<string, string> $deprecatedNodes old node name => current node name
     * @param array<string, true> $declared "group/section/name" entries of all scanned files, see declared()
     */
    public function __construct(
        private readonly array $deprecatedNodes,
        private readonly array $declared = [],
    ) {
    }

    /**
     * Every <rewrite> and <entities> entry under /config/global/models of the
     * given files, as "group/section/name".
     *
     * @param string[] $filePaths
     * @return array<string, true>
     */
    public static function declared(array $filePaths): array
    {
        $declared = [];
        foreach ($filePaths as $filePath) {
            $xpath = CoreClassNames::load($filePath);
            foreach ($xpath?->query('/config/global/models/*/rewrite/* | /config/global/models/*/entities/*') ?: [] as $entry) {
                $section = $entry->parentNode;
                $group = $section?->parentNode;
                if ($entry instanceof \DOMElement && $group instanceof \DOMElement) {
                    $declared[$group->nodeName . '/' . $section->nodeName . '/' . $entry->nodeName] = true;
                }
            }
        }

        return $declared;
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

        $xpath = new \DOMXPath($dom);
        $declared = $this->declared + self::declared([$filePath]);
        $findings = [];

        foreach ($xpath->query('/config/global/models/*') ?: [] as $group) {
            if (!$group instanceof \DOMElement || !isset($this->deprecatedNodes[$group->nodeName])) {
                continue;
            }

            $current = $this->deprecatedNodes[$group->nodeName];

            foreach (['rewrite', 'entities'] as $section) {
                foreach ($xpath->query($section . '/*', $group) ?: [] as $child) {
                    if (!$child instanceof \DOMElement || isset($declared[$current . '/' . $section . '/' . $child->nodeName])) {
                        continue;
                    }

                    $findings[] = new ConfigClassFinding(
                        $filePath,
                        $child->getLineNo(),
                        sprintf('%s/%s', $group->nodeName, $child->nodeName),
                        'deprecatedNode',
                        sprintf(
                            'the <%s> %s under <%s> has been ignored since OpenMage 20.17.0, core runs its own. Move it to <%s>.',
                            $child->nodeName,
                            $section === 'rewrite' ? 'rewrite' : 'entity (table) definition',
                            $group->nodeName,
                            $current
                        ),
                    );
                }
            }
        }

        return $findings;
    }
}
