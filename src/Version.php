<?php

declare(strict_types=1);

namespace Pathly;

final class Version
{
    public const STRING = '0.2.0'; // x-release-please-version

    public const USER_AGENT = 'pathly-sdk-php/' . self::STRING;
}
