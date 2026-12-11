<?php

declare(strict_types=1);

namespace CoreCommerce\PHPStanOpenMage;

/**
 * The OpenMage version of an installation and the release a registry note
 * names, to tell findings that break the installed shop from findings that
 * only break once it is upgraded.
 */
final class OpenMageVersion
{
    /**
     * Version from app/Mage.php: getOpenMageVersionInfo() of OpenMage (the
     * block of the branch getOpenMageMajorVersion() returns, 20.x files also
     * carry the 19.x numbers), else getVersionInfo() of Magento 1 ("1.9.4.5").
     * Read as text, nothing of the shop is executed. Null when there is no
     * readable app/Mage.php.
     */
    public static function detect(string $magentoRoot): ?string
    {
        $source = @file_get_contents($magentoRoot . '/app/Mage.php');
        if ($source === false) {
            return null;
        }

        $triple = "'major'\s*=>\s*'(\d+)',\s*'minor'\s*=>\s*'(\d+)',\s*'patch'\s*=>\s*'(\d+)'";
        if (preg_match('/function getOpenMageVersionInfo\(\).*?\n    }/s', $source, $body) === 1
            && preg_match_all('/' . $triple . '/', $body[0], $versions, PREG_SET_ORDER) > 0
        ) {
            $major = preg_match('/function getOpenMageMajorVersion\(\)[^{]*\{\s*return (\d+);/', $source, $match) === 1
                ? $match[1]
                : $versions[0][1];
            foreach ($versions as $version) {
                if ($version[1] === $major) {
                    return $version[1] . '.' . $version[2] . '.' . $version[3];
                }
            }

            return $versions[0][1] . '.' . $versions[0][2] . '.' . $versions[0][3];
        }

        if (preg_match(
            "/function getVersionInfo\(\).*?'major'\s*=>\s*'(\d+)',\s*'minor'\s*=>\s*'(\d+)',\s*'revision'\s*=>\s*'(\d+)',\s*'patch'\s*=>\s*'(\d+)'/s",
            $source,
            $match,
        ) === 1) {
            return $match[1] . '.' . $match[2] . '.' . $match[3] . '.' . $match[4];
        }

        return null;
    }

    /**
     * The release a registry note or finding message names as the one that
     * removed something ("Removed in 20.17.0.", "ignored since OpenMage
     * 20.17.0"). Null when it names none.
     */
    public static function removedIn(string $text): ?string
    {
        return preg_match('/\b(?:[Rr]emoved in|ignored since OpenMage) (\d+\.\d+\.\d+)\b/', $text, $match) === 1
            ? $match[1]
            : null;
    }

    /**
     * The release a finding starts to break in, when that is newer than the
     * installed version; null when it breaks the installed shop already (or
     * either version is unknown).
     */
    public static function breaksOnUpgradeTo(string $text, ?string $installedVersion): ?string
    {
        $removedIn = self::removedIn($text);
        if ($installedVersion === null || $removedIn === null) {
            return null;
        }

        return version_compare($removedIn, $installedVersion, '>') ? $removedIn : null;
    }

    public static function isValid(string $version): bool
    {
        return preg_match('/^\d+(\.\d+){1,3}$/', $version) === 1;
    }
}
