<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use IpInfo\Infrastructure\DownloadedFiles;
use PHPUnit\Framework\TestCase;

final class DownloadedFilesTest extends TestCase
{
    use TemporaryDirectory;

    public function testFindsMissingAndOldFiles(): void
    {
        $now = 1_800_000_000;
        touch('tor', $now - 86_400);
        touch('vpn', $now - 86_401);
        self::assertSame([
            'tor' => ['time' => $now - 86_400, 'current' => true],
            'vpn' => ['time' => $now - 86_401, 'current' => false],
            'city' => ['time' => null, 'current' => false],
        ], new DownloadedFiles([
            'tor' => ['file' => 'tor', 'days' => 1],
            'vpn' => ['file' => 'vpn', 'days' => 1],
            'city' => ['file' => 'city', 'days' => 40],
        ])->status($now));
    }
}
