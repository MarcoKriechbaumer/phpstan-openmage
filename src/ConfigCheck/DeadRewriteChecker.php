<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Finds class rewrites in config.xml whose target is a core class OpenMage
 * removed (kind "deadRewrite"):
 *
 *   <global><models|blocks|helpers><group><rewrite><name>Foo_Bar_Model_X</name>
 *
 * replaces the class core builds for "group/name". Once that core class is
 * gone, core never asks for "group/name" any more, so the rewrite is never
 * used and the extension's replacement class silently never runs.
 *
 * The rewritten class is resolved like Mage_Core_Model_Config::getGroupedClassName()
 * does: the <class> prefix of the group in the core modules' config.xml, or
 * Mage_<Group>_<Type> without one, plus the name. The extension's own class
 * is not looked at here; RemovedClassRule covers what it extends.
 */
final class DeadRewriteChecker
{
    private const TYPES = ['model', 'block', 'helper'];

    /**
     * @param array<string, string> $removedClasses class => replacement note
     * @param array<string, array<string, string>> $prefixes type ("model", "block", "helper") => lower-cased group => class prefix
     */
    public function __construct(
        private readonly array $removedClasses,
        private readonly array $prefixes = [],
    ) {
    }

    /**
     * Class prefixes of the core modules of an installation, for every type.
     *
     * @return array<string, array<string, string>>
     */
    public static function corePrefixes(string $magentoRoot): array
    {
        $prefixes = [];
        foreach (self::TYPES as $type) {
            $prefixes[$type] = CoreClassNames::prefixes($magentoRoot, $type);
        }

        return $prefixes;
    }

    /**
     * @return ConfigClassFinding[]
     */
    public function checkFile(string $filePath): array
    {
        $xpath = CoreClassNames::load($filePath);
        if ($xpath === null) {
            return [];
        }

        $removed = array_change_key_case($this->removedClasses);
        $findings = [];

        foreach (self::TYPES as $type) {
            foreach ($xpath->query('/config/global/' . $type . 's/*/rewrite/*') ?: [] as $rewrite) {
                $group = $rewrite->parentNode?->parentNode;
                if (!$rewrite instanceof \DOMElement || !$group instanceof \DOMElement) {
                    continue;
                }

                $replacement = trim($rewrite->textContent);
                if ($replacement === '') {
                    continue;
                }

                $core = CoreClassNames::resolve($type, $group->nodeName, $rewrite->nodeName, $this->prefixes[$type] ?? []);
                if (!isset($removed[strtolower($core)])) {
                    continue;
                }

                $findings[] = new ConfigClassFinding(
                    $filePath,
                    $rewrite->getLineNo(),
                    $group->nodeName . '/' . $rewrite->nodeName,
                    'deadRewrite',
                    sprintf(
                        'rewrites %s, which no longer exists. %s %s never runs.',
                        $core,
                        $removed[strtolower($core)],
                        $replacement,
                    ),
                );
            }
        }

        return $findings;
    }
}
