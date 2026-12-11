<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage\ConfigCheck;

use CoreCommerce\PHPStanOpenMage\OpenMageVersion;

/**
 * Prints the findings of check-config-classes and check-templates. With a
 * known installed version, findings whose note names a newer release come
 * last, as the ones that only break on upgrade.
 */
final class FindingOutput
{
    /**
     * @param ConfigClassFinding[] $findings
     */
    public static function json(array $findings, ?string $installedVersion): string
    {
        return json_encode(
            array_map(static fn (ConfigClassFinding $finding): array => [
                'file' => $finding->file,
                'line' => $finding->line,
                'value' => $finding->value,
                'kind' => $finding->kind,
                'note' => $finding->note,
                'upgrade' => OpenMageVersion::breaksOnUpgradeTo($finding->note, $installedVersion),
            ], array_values($findings)),
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
        ) . "\n";
    }

    /**
     * @param ConfigClassFinding[] $findings
     */
    public static function text(array $findings, ?string $installedVersion): string
    {
        $now = '';
        $upgrade = '';
        $upgradeCount = 0;
        foreach ($findings as $finding) {
            $release = OpenMageVersion::breaksOnUpgradeTo($finding->note, $installedVersion);
            if ($release === null) {
                $now .= $finding . "\n";
                continue;
            }

            $upgrade .= $finding . "\n";
            $upgradeCount++;
        }

        if ($upgrade === '') {
            return $now;
        }

        return ($now === '' ? '' : $now . "\n")
            . sprintf("%d of them only break on upgrade, the installed OpenMage %s is older than the release named:\n", $upgradeCount, $installedVersion)
            . $upgrade;
    }

    /**
     * The installed version from --installed-version or app/Mage.php, with a
     * line saying where it came from.
     *
     * @return array{?string, string}
     */
    public static function installedVersion(?string $option, string $magentoRoot): array
    {
        if ($option !== null) {
            return [$option, "OpenMage version {$option} (--installed-version).\n"];
        }

        $detected = OpenMageVersion::detect($magentoRoot);

        return $detected === null
            ? [null, "OpenMage version unknown (no readable app/Mage.php), findings are not split by release.\n"]
            : [$detected, "OpenMage version {$detected} (app/Mage.php).\n"];
    }
}
