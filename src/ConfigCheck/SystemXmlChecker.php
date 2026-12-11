<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Finds references to removed core classes in a module's etc/system.xml (kind
 * "systemXmlClass"):
 *
 *   <source_model>   model type, may carry a "::method" suffix
 *   <backend_model>  model type, on fields
 *   <frontend_model> block type, on sections, groups and fields
 *
 * A value with a "/" is a "group/name" alias, resolved like
 * Mage_Core_Model_Config::getGroupedClassName() does; one without is a literal
 * class name. It is matched against the removed classes (case-insensitive) and,
 * as alias, against the removed aliases.
 *
 * Core builds the admin configuration page from these nodes
 * (Mage_Adminhtml_Block_System_Config_Form, Mage_Adminhtml_Block_System_Config_Edit)
 * and throws when one of the classes is gone, so the section cannot be opened.
 */
final class SystemXmlChecker
{
    /** Node name => factory type used to resolve its value. */
    private const NODES = [
        'source_model' => 'model',
        'backend_model' => 'model',
        'frontend_model' => 'block',
    ];

    /**
     * @param array<string, string> $removedClasses class => replacement note
     * @param array<string, string> $removedAliases factory alias => replacement note
     * @param array<string, array<string, string>> $prefixes type ("model", "block") => lower-cased group => class prefix
     */
    public function __construct(
        private readonly array $removedClasses,
        private readonly array $removedAliases,
        private readonly array $prefixes = [],
    ) {
    }

    /**
     * Class prefixes of the core modules of an installation, for models and blocks.
     *
     * @return array<string, array<string, string>>
     */
    public static function corePrefixes(string $magentoRoot): array
    {
        return [
            'model' => CoreClassNames::prefixes($magentoRoot, 'model'),
            'block' => CoreClassNames::prefixes($magentoRoot, 'block'),
        ];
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

        $removedClasses = array_change_key_case($this->removedClasses);
        $removedAliases = array_change_key_case($this->removedAliases);
        $findings = [];

        foreach (self::NODES as $nodeName => $type) {
            foreach ($xpath->query('/config/sections//' . $nodeName) ?: [] as $node) {
                if (!$node instanceof \DOMElement) {
                    continue;
                }

                $value = trim($node->textContent);
                if ($value === '') {
                    continue;
                }

                // Only source_model takes a "::method" suffix, core splits it off before the lookup.
                $reference = $nodeName === 'source_model' ? (string) preg_replace('/::[^:]+$/', '', $value) : $value;

                $note = null;
                $class = $reference;
                if (str_contains($reference, '/')) {
                    $note = $removedAliases[strtolower($reference)] ?? null;
                    [$group, $name] = explode('/', $reference, 2);
                    $class = CoreClassNames::resolve($type, $group, $name, $this->prefixes[$type] ?? []);
                }

                $note ??= $removedClasses[strtolower($class)] ?? null;
                if ($note === null) {
                    continue;
                }

                $findings[] = new ConfigClassFinding(
                    $filePath,
                    $node->getLineNo(),
                    $value,
                    'systemXmlClass',
                    sprintf('%s of %s is %s, which no longer exists. %s', $nodeName, self::_path($node), $class, $note),
                );
            }
        }

        usort($findings, static fn (ConfigClassFinding $a, ConfigClassFinding $b): int => $a->line <=> $b->line);

        return $findings;
    }

    /**
     * "section/group/field" of the node, without the "groups" / "fields"
     * containers between them.
     */
    private static function _path(\DOMElement $node): string
    {
        $names = [];
        for ($parent = $node->parentNode; $parent instanceof \DOMElement && $parent->nodeName !== 'sections'; $parent = $parent->parentNode) {
            $names[] = $parent->nodeName;
        }

        $path = [];
        foreach (array_reverse($names) as $index => $name) {
            if ($index % 2 === 0) {
                $path[] = $name;
            }
        }

        return implode('/', $path);
    }
}
