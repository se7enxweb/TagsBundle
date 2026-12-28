<?php

declare(strict_types=1);

namespace Netgen\TagsBundle;

/**
 * Version class for Netgen Tags Bundle.
 */
class Version
{
    public const VERSION_ID = 30000;
    public const MAJOR_VERSION = 3;
    public const MINOR_VERSION = 0;
    public const RELEASE_VERSION = 0;
    public const EXTRA_VERSION = '';

    public const RELEASE = self::MAJOR_VERSION . '.' . self::MINOR_VERSION . '.' . self::RELEASE_VERSION . self::EXTRA_VERSION;

    public static function VERSION(): string
    {
        return static::RELEASE;
    }

    public static function apiVersion(): string
    {
        return static::RELEASE;
    }
}
