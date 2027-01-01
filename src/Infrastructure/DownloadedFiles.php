<?php

declare(strict_types=1);

namespace IpInfo\Infrastructure;

use IpInfo\Application\DataFiles;

/** Tells whether cron still updates the files. */
final readonly class DownloadedFiles implements DataFiles
{
    /** @param array<string, array{file: string, days: int}> $files with the age at which each file is outdated */
    public function __construct(private array $files)
    {
    }

    public function status(int $now): array
    {
        return array_map(static function (array $file) use ($now): array {
            $time = is_file($file['file']) ? (int) filemtime($file['file']) : null;
            return ['time' => $time, 'current' => $time !== null && $time >= $now - $file['days'] * 86_400];
        }, $this->files);
    }
}
