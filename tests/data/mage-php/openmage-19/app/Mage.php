<?php

// Excerpt of OpenMage 19.4.0 app/Mage.php.
final class Mage
{
    public static function getOpenMageVersionInfo()
    {
        return array(
            'major'     => '19',
            'minor'     => '4',
            'patch'     => '0',
            'stability' => '', // beta,alpha,rc
            'number'    => '', // 1,2,3,0.3.7,x.7.z.92 @see https://semver.org/#spec-item-9
        );
    }
}
