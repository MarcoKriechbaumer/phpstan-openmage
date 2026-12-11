<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Model class names of one installation: the model group prefixes of the
 * core modules plus those declared in the scanned config.xml files
 * (/config/global/models/<group>/class), and the model rewrites declared there
 * (/config/global/models/<group>/rewrite/<name>). Built once per run from all
 * scanned files, since extension groups and rewrites live in other modules'
 * config.xml than the observer that uses them.
 */
final class InstallationClassMap
{
    /**
     * @param array<string, string> $modelPrefixes lower-cased model group => class prefix
     * @param array<string, string> $modelRewrites lower-cased "group/name" => class
     */
    public function __construct(
        private readonly array $modelPrefixes,
        private readonly array $modelRewrites,
    ) {
    }

    /**
     * @param string[] $configFiles config.xml files of the local/community modules
     */
    public static function build(string $magentoRoot, array $configFiles): self
    {
        $prefixes = CoreClassNames::prefixes($magentoRoot, 'model');
        $rewrites = [];

        foreach ($configFiles as $file) {
            $xpath = CoreClassNames::load($file);
            if ($xpath === null) {
                continue;
            }

            foreach ($xpath->query('/config/global/models/*/class') ?: [] as $node) {
                if ($node instanceof \DOMElement && $node->parentNode instanceof \DOMElement && trim($node->textContent) !== '') {
                    $prefixes[strtolower($node->parentNode->nodeName)] = trim($node->textContent);
                }
            }

            foreach ($xpath->query('/config/global/models/*/rewrite/*') ?: [] as $node) {
                $group = $node->parentNode?->parentNode;
                if ($node instanceof \DOMElement && $group instanceof \DOMElement && trim($node->textContent) !== '') {
                    $rewrites[strtolower($group->nodeName . '/' . $node->nodeName)] = trim($node->textContent);
                }
            }
        }

        return new self($prefixes, $rewrites);
    }

    /**
     * Class Mage::getModel() instantiates: a rewrite of "group/name" if one is
     * declared, else the group's class prefix plus the name. A value without
     * "/" is a class name already.
     */
    public function resolveModel(string $class): string
    {
        if (!str_contains($class, '/')) {
            return $class;
        }

        return $this->modelRewrites[strtolower($class)] ?? ObserverChecker::resolveClass($class, $this->modelPrefixes);
    }
}
