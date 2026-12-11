<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Finds modules that register their own admin frontName
 * (<admin><routers><foo><args><frontName>foo</frontName>) instead of adding
 * their controllers to the core adminhtml router.
 *
 * Mage_Core_Controller_Varien_Router_Admin::addModule() only accepts such a
 * frontName while "Admin routing compatibility mode for extensions"
 * (admin/security/extensions_compatibility_mode) is enabled, a setting core
 * itself labels as increasing the risk of automated attacks: the module's
 * admin controllers stay reachable under their own URL, outside a custom
 * admin path. With the mode off, the module's admin pages are gone. A "*"
 * route in getUrl() also resolves to the module's own route there, so links
 * to core admin controllers built with it break.
 */
final class AdminRouterChecker
{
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
        $findings = [];

        foreach ($xpath->query('/config/admin/routers/*[args/frontName]') ?: [] as $router) {
            if (!$router instanceof \DOMElement || $router->nodeName === 'adminhtml') {
                continue;
            }

            $frontName = trim((string) $xpath->evaluate('string(args/frontName)', $router));
            $module = trim((string) $xpath->evaluate('string(args/module)', $router));

            $findings[] = new ConfigClassFinding(
                $filePath,
                $router->getLineNo(),
                $router->nodeName,
                'adminRouter',
                sprintf(
                    'registers its own admin frontName "%s". It only works while "Admin routing compatibility mode for extensions" is enabled, which exposes these controllers outside a custom admin path. Add the controllers to the core router instead: <admin><routers><adminhtml><args><modules><%s before="Mage_Adminhtml">%s</%s></modules></args></adminhtml></routers></admin>.',
                    $frontName,
                    $module !== '' ? self::moduleName($module) : 'Your_Module',
                    $module !== '' ? $module : 'Your_Module_Adminhtml',
                    $module !== '' ? self::moduleName($module) : 'Your_Module',
                ),
            );
        }

        return $findings;
    }

    /**
     * "Foo_Bar_Adminhtml" -> "Foo_Bar", "Foo_Bar" stays.
     */
    private static function moduleName(string $controllerModule): string
    {
        $parts = explode('_', $controllerModule);

        return implode('_', array_slice($parts, 0, 2));
    }
}
