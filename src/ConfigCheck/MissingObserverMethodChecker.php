<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Finds observers in a local/community config.xml whose <method> does not
 * exist on the observer's own class (kind "missingObserverMethod"). A typo or
 * a refactor leaves such an observer dead without an error:
 * Mage_Core_Model_App::_callObserverMethod() skips a missing method outside
 * developer mode.
 *
 * Only classes that resolve to a file under app/code/local or
 * app/code/community are checked; core classes are covered by
 * "removedObserverMethod". The method is searched in that file and along its
 * "extends" chain (local, community, core, lib). The observer is skipped,
 * with no finding, whenever the answer is uncertain: the chain leaves the
 * files that can be found (Composer, an unknown parent), or a class in it
 * uses a trait. __call() does not help: core checks the observer with
 * method_exists(), which ignores it.
 *
 * Declarations are found with a regex over the source without comments, not
 * a parser, so the checker needs nothing beyond what this package requires.
 */
final class MissingObserverMethodChecker
{
    private const OWN_POOLS = ['local', 'community'];
    private const POOLS = ['local', 'community', 'core', 'lib'];

    /** @var array<string, array{parent: ?string, source: string, opaque: bool}|null> */
    private array $classes = [];

    public function __construct(
        private readonly string $magentoRoot,
        private readonly InstallationClassMap $classMap,
    ) {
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

        $findings = [];
        foreach ($xpath->query('/config/*/events/*/observers/*') ?: [] as $observer) {
            if (!$observer instanceof \DOMElement || self::_child($observer, 'type') === 'disabled') {
                continue;
            }

            $class = self::_child($observer, 'class');
            $method = self::_child($observer, 'method');
            if ($class === null || $class === '' || $method === null || $method === '') {
                continue;
            }

            $class = $this->classMap->resolveModel($class);
            if ($this->_findFile($class, self::OWN_POOLS) === null || $this->_hasMethod($class, $method) !== false) {
                continue;
            }

            $findings[] = new ConfigClassFinding(
                $filePath,
                $observer->getLineNo(),
                $class . '::' . $method,
                'missingObserverMethod',
                sprintf(
                    'observer "%s" never runs: %s() does not exist on %s or its parents. Core skips it silently outside developer mode and throws in developer mode.',
                    $observer->nodeName,
                    $method,
                    $class,
                ),
            );
        }

        return $findings;
    }

    /**
     * True if the method is declared in the class or a parent, false if it is
     * not, null if that cannot be told.
     */
    private function _hasMethod(string $class, string $method): ?bool
    {
        $pattern = '/\bfunction\s+&?\s*' . preg_quote($method, '/') . '\s*\(/i';
        $seen = [];
        $name = $class;

        while ($name !== null) {
            // An extends loop is broken code; no verdict.
            if (isset($seen[strtolower($name)])) {
                return null;
            }

            $seen[strtolower($name)] = true;
            $info = $this->_load($name);
            if ($info === null || $info['opaque']) {
                return null;
            }

            if (preg_match($pattern, $info['source']) === 1) {
                return true;
            }

            $name = $info['parent'];
        }

        return false;
    }

    /**
     * @return array{parent: ?string, source: string, opaque: bool}|null
     */
    private function _load(string $class): ?array
    {
        $key = strtolower($class);
        if (!array_key_exists($key, $this->classes)) {
            $this->classes[$key] = $this->_parse($class);
        }

        return $this->classes[$key];
    }

    /**
     * @return array{parent: ?string, source: string, opaque: bool}|null
     */
    private function _parse(string $class): ?array
    {
        $file = $this->_findFile($class, self::POOLS);
        $code = $file === null ? false : @file_get_contents($file);
        if ($code === false) {
            return null;
        }

        $source = preg_replace(['~/\*.*?\*/~s', '~(?://|#(?!\[))[^\n]*~'], '', $code) ?? $code;
        if (preg_match('/\bclass\s+' . preg_quote($class, '/') . '\b(?:\s+extends\s+([\\\\\w]+))?/i', $source, $match) !== 1) {
            return null;
        }

        // M1 code has no namespaces, so a "use Name;" line is a trait.
        $opaque = preg_match('/^\s*use\s+[\\\\\w]+\s*[,;{]/m', $source) === 1;

        return [
            'parent' => isset($match[1]) ? ltrim($match[1], '\\') : null,
            'source' => $source,
            'opaque' => $opaque,
        ];
    }

    /**
     * @param string[] $pools code pools under app/code, or "lib"
     */
    private function _findFile(string $class, array $pools): ?string
    {
        if (preg_match('/^[A-Za-z_]\w*$/', $class) !== 1) {
            return null;
        }

        $path = str_replace('_', '/', $class) . '.php';
        foreach ($pools as $pool) {
            $file = $this->magentoRoot . ($pool === 'lib' ? '/lib/' : '/app/code/' . $pool . '/') . $path;
            if (is_file($file)) {
                return $file;
            }
        }

        return null;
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
