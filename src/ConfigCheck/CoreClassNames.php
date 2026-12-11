<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Resolves "group/name" references to class names the way
 * Mage_Core_Model_Config::getGroupedClassName() does, for the three class
 * types of the factory: "model", "block" and "helper".
 */
final class CoreClassNames
{
    /**
     * Group class prefixes of the core modules of an installation, read from
     * /config/global/{models,blocks,helpers}/<group>/class of the
     * etc/config.xml of every module under app/code/core.
     *
     * @param 'model'|'block'|'helper' $type
     * @return array<string, string> lower-cased group => class prefix
     */
    public static function prefixes(string $magentoRoot, string $type): array
    {
        $prefixes = [];
        foreach (glob($magentoRoot . '/app/code/core/*/*/etc/config.xml') ?: [] as $file) {
            $xpath = self::load($file);
            foreach ($xpath?->query('/config/global/' . $type . 's/*/class') ?: [] as $node) {
                if ($node instanceof \DOMElement && $node->parentNode instanceof \DOMElement) {
                    $prefixes[strtolower($node->parentNode->nodeName)] = trim($node->textContent);
                }
            }
        }

        return $prefixes;
    }

    /**
     * Class core builds for "group/name": the group's class prefix, or
     * Mage_<Group>_<Type> without one, plus the name.
     *
     * @param 'model'|'block'|'helper' $type
     * @param array<string, string> $prefixes lower-cased group => class prefix
     */
    public static function resolve(string $type, string $group, string $name, array $prefixes): string
    {
        $prefix = $prefixes[strtolower($group)] ?? self::ucWords('mage_' . $group . '_' . $type);

        return $prefix . '_' . self::ucWords($name);
    }

    /** Mage's uc_words(): "event_observer" => "Event_Observer". */
    public static function ucWords(string $value): string
    {
        return str_replace(' ', '_', ucwords(str_replace('_', ' ', $value)));
    }

    public static function load(string $filePath): ?\DOMXPath
    {
        $dom = new \DOMDocument();

        $previousSetting = libxml_use_internal_errors(true);
        $loaded = @$dom->load($filePath);
        libxml_clear_errors();
        libxml_use_internal_errors($previousSetting);

        return $loaded ? new \DOMXPath($dom) : null;
    }
}
