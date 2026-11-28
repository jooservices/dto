<?php

declare(strict_types=1);

namespace JOOservices\Dto\Core;

/**
 * Package identity and version shared by public metadata generators.
 */
final class PackageInfo
{
    public const string NAME = 'jooservices/dto';

    public const string VERSION = '4.0.0';

    public static function name(): string
    {
        return self::NAME;
    }

    public static function version(): string
    {
        return self::VERSION;
    }
}
