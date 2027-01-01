<?php

declare(strict_types=1);

namespace IpInfo\Application;

interface DataFiles
{
    /** @return array<string, array{time: int|null, current: bool}> by name of the list or database */
    public function status(int $now): array;
}
