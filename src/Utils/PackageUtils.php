<?php

namespace Perfbase\SDK\Utils;

use Composer\InstalledVersions;

class PackageUtils
{
    /**
     * What is reported when nobody knows the version
     */
    public const UNKNOWN_VERSION = 'unknown';

    /**
     * Get the version of an installed package, such as `1.10.0`
     *
     * Composer knows which release it installed, so no release has to carry its
     * own number. Without Composer 2 there is nobody to ask.
     *
     * @param string $package
     * @return string
     */
    public static function getInstalledVersion(string $package): string
    {
        try {
            if (!class_exists(InstalledVersions::class)) {
                return self::UNKNOWN_VERSION;
            }

            $version = InstalledVersions::getPrettyVersion($package);
        } catch (\Throwable $e) {
            return self::UNKNOWN_VERSION;
        }

        // It goes into a header, and a branch can have any name.
        if ($version === null || preg_match('/^v?([0-9A-Za-z][0-9A-Za-z.\-+_\/]{0,63})$/D', $version, $matches) !== 1) {
            return self::UNKNOWN_VERSION;
        }

        return $matches[1];
    }
}
