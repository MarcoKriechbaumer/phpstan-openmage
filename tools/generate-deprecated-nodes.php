<?php

declare(strict_types=1);

/**
 * Generates the deprecatedNodes registry (config/deprecated-nodes.neon) from
 * an OpenMage v20.16.0 source tree. The registry never changes again:
 * OpenMage removed <deprecatedNode> support in 20.17.0 (magento-lts PR
 * #5327), so v20.16.0 is the last tree that declares any.
 *
 * Usage:
 *   php tools/generate-deprecated-nodes.php <v20.16.0-root>
 *
 * Prints the neon entries (old node name => current node name) to stdout.
 */

if ($argc !== 2) {
    fwrite(STDERR, "Usage: php tools/generate-deprecated-nodes.php <v20.16.0-root>\n");
    exit(1);
}

$pairs = [];
foreach (glob(rtrim($argv[1], '/') . '/app/code/core/*/*/etc/config.xml') ?: [] as $file) {
    $dom = new DOMDocument();
    if (!@$dom->load($file)) {
        continue;
    }

    foreach ((new DOMXPath($dom))->query('/config/global/models/*[deprecatedNode]') ?: [] as $group) {
        $old = trim((string) (new DOMXPath($dom))->evaluate('string(deprecatedNode)', $group));
        $pairs[$old] = $group->nodeName;
    }
}

ksort($pairs);

foreach ($pairs as $old => $new) {
    fwrite(STDOUT, sprintf("            '%s': '%s'\n", $old, $new));
}
