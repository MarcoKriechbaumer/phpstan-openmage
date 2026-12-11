<?php

// Excerpt of OpenMage 20.x app/Mage.php: the 20.x file carries the 19.x
// numbers as well.
final class Mage
{
    public static function getVersionInfo(): array
    {
        return [
            'major'     => '1',
            'minor'     => '9',
            'revision'  => '4',
            'patch'     => '5',
            'stability' => '',
            'number'    => '',
        ];
    }

    public static function getOpenMageVersionInfo(): array
    {
        if (self::getOpenMageMajorVersion() === 20) {
            return [
                'major'     => '20',
                'minor'     => '16',
                'patch'     => '0',
                'stability' => '', // beta,alpha,rc
                'number'    => '', // 1,2,3,0.3.7,x.7.z.92 @see https://semver.org/#spec-item-9
            ];
        }

        return [
            'major'     => '19',
            'minor'     => '5',
            'patch'     => '3',
            'stability' => '', // beta,alpha,rc
            'number'    => '', // 1,2,3,0.3.7,x.7.z.92 @see https://semver.org/#spec-item-9
        ];
    }

    public static function getOpenMageMajorVersion(): int
    {
        return 20;
    }
}
