<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

use Nette\Neon\Neon;

/**
 * Reads the config/*.neon registries directly,
 * independently of PHPStan's own (internally-scoped, not publicly usable)
 * Neon parser. Uses nette/neon directly - the same library PHPStan bundles
 * internally, just as a regular, explicit dependency here instead of relying
 * on an implementation detail of another package.
 */
final class RegistryLoader
{
    /**
     * @return array{removedClasses: array<string, string>, removedAliases: array<string, string>, removedMethods: array<string, string>, removedEvents: array<string, string>, deprecatedNodes: array<string, string>}
     */
    public static function load(string $packageRoot): array
    {
        return [
            'removedClasses' => self::_loadParameter($packageRoot . '/config/removed-classes.neon', 'removedClasses'),
            'removedAliases' => self::_loadParameter($packageRoot . '/config/deprecations.neon', 'removedAliases'),
            'removedMethods' => self::_loadParameter($packageRoot . '/config/removed-methods.neon', 'removedMethods'),
            'removedEvents' => self::_loadParameter($packageRoot . '/config/removed-events.neon', 'removedEvents'),
            'deprecatedNodes' => self::_loadParameter($packageRoot . '/config/deprecated-nodes.neon', 'deprecatedNodes'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function _loadParameter(string $file, string $key): array
    {
        if (!is_file($file)) {
            return [];
        }

        $data = Neon::decode((string) file_get_contents($file));

        return $data['parameters']['openmage'][$key] ?? [];
    }
}
