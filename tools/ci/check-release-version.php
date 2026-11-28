<?php

declare(strict_types=1);

use JOOservices\Dto\Core\PackageInfo;

require dirname(__DIR__, 2) . '/src/Core/PackageInfo.php';

$tag = $argv[1] ?? '';
$expected = 'v' . PackageInfo::VERSION;

if ($tag !== $expected) {
    fwrite(STDERR, "Release tag {$tag} does not match package version {$expected}.\n");
    exit(1);
}

echo "Release version matches package metadata: {$tag}\n";
