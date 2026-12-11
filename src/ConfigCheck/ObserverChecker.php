<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Finds observers in config.xml that can never run, because
 *   - core no longer dispatches their event (kind "removedEvent"), or
 *   - their method was removed from the core class they point to (kind
 *     "removedObserverMethod").
 * Both fail silently: core dispatches nothing, or
 * Mage_Core_Model_App::_callObserverMethod() skips a missing method outside
 * developer mode.
 *
 * Observers with <type>disabled</type> are skipped, that is how modules
 * switch off other observers on purpose.
 *
 * The observer class is resolved like Mage_Core_Model_Config::getGroupedClassName()
 * does for models: a "group/name" alias through the <global><models><group><class>
 * prefix of the core modules, falling back to Mage_<Group>_Model. Rewrites
 * are not followed; a rewrite that re-adds a removed method is too rare to
 * guess at.
 */
final class ObserverChecker
{
    /**
     * @param array<string, string> $removedEvents event name => note
     * @param array<string, string> $removedMethods "Class::method" => note
     * @param array<string, string> $modelPrefixes lower-cased model group => class prefix
     */
    public function __construct(
        private readonly array $removedEvents,
        private readonly array $removedMethods,
        private readonly array $modelPrefixes = [],
    ) {
    }

    /**
     * Model group class prefixes of the core modules of an installation, read
     * from the etc/config.xml of every module under app/code/core.
     *
     * @return array<string, string> lower-cased group => class prefix
     */
    public static function coreModelPrefixes(string $magentoRoot): array
    {
        return CoreClassNames::prefixes($magentoRoot, 'model');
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

        $methods = array_change_key_case($this->removedMethods);
        $findings = [];

        foreach ($xpath->query('/config/*/events/*/observers/*') ?: [] as $observer) {
            if (!$observer instanceof \DOMElement || self::_child($observer, 'type') === 'disabled') {
                continue;
            }

            $eventNode = $observer->parentNode?->parentNode;
            $event = $eventNode instanceof \DOMElement ? $eventNode->nodeName : '';
            if (isset($this->removedEvents[$event])) {
                $findings[] = new ConfigClassFinding(
                    $filePath,
                    $observer->getLineNo(),
                    $event,
                    'removedEvent',
                    sprintf('observer "%s" never runs. %s', $observer->nodeName, $this->removedEvents[$event]),
                );
            }

            $class = self::_child($observer, 'class');
            $method = self::_child($observer, 'method');
            if ($class === null || $class === '' || $method === null || $method === '') {
                continue;
            }

            $key = self::resolveClass($class, $this->modelPrefixes) . '::' . $method;
            if (isset($methods[strtolower($key)])) {
                $findings[] = new ConfigClassFinding(
                    $filePath,
                    $observer->getLineNo(),
                    $key,
                    'removedObserverMethod',
                    sprintf('observer "%s" never runs. %s', $observer->nodeName, $methods[strtolower($key)]),
                );
            }
        }

        return $findings;
    }

    /**
     * Class name Mage::getModel() instantiates for a "group/name" alias; a
     * value without "/" is returned as it is.
     *
     * @param array<string, string> $modelPrefixes lower-cased model group => class prefix
     */
    public static function resolveClass(string $class, array $modelPrefixes): string
    {
        if (!str_contains($class, '/')) {
            return $class;
        }

        [$group, $name] = explode('/', $class, 2);

        return CoreClassNames::resolve('model', $group, $name, $modelPrefixes);
    }

    private static function _child(\DOMElement $element, string $name): ?string
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof \DOMElement && $child->nodeName === $name) {
                return trim($child->textContent);
            }
        }

        return null;
    }
}
