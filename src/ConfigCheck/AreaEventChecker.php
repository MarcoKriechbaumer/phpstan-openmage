<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

/**
 * Finds observers that are declared in an area scope (<frontend>,
 * <adminhtml>) for events that are dispatched before that area's events are
 * loaded. Such observers never fire, silently.
 *
 * Mage_Core_Model_App::run() loads only the global events part before
 * dispatching the front controller. Area events are loaded later, in
 * Mage_Core_Controller_Varien_Action::preDispatch() via
 * Mage::app()->loadArea(). Everything Mage_Core_Controller_Varien_Front::init()
 * dispatches happens before that, which is why core (Mage_Cms) registers its
 * router observer under <global><events>.
 */
final class AreaEventChecker
{
    /**
     * Dispatched in Mage_Core_Controller_Varien_Front::init(), before any
     * controller action has loaded its area.
     */
    private const EARLY_EVENTS = [
        'controller_front_init_before',
        'controller_front_init_routers',
    ];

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

        foreach (['frontend', 'adminhtml'] as $area) {
            foreach (self::EARLY_EVENTS as $event) {
                $query = sprintf('/config/%s/events/%s/observers/*', $area, $event);
                foreach ($xpath->query($query) ?: [] as $observer) {
                    if (!$observer instanceof \DOMElement) {
                        continue;
                    }

                    $findings[] = new ConfigClassFinding(
                        $filePath,
                        $observer->getLineNo(),
                        $event,
                        'areaEvent',
                        sprintf(
                            'observer "%s" is declared under <%s>, but this event fires before area events are loaded, so it never runs. Declare it under <global><events>.',
                            $observer->nodeName,
                            $area
                        ),
                    );
                }
            }
        }

        return $findings;
    }
}
