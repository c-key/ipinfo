<?php

declare(strict_types=1);

namespace IpInfo\Tests;

use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

trait TemporaryDirectory
{
    private string $directory;
    private string $previous;

    #[Before]
    protected function createDirectory(): void
    {
        $this->directory = sys_get_temp_dir() . '/ipinfo-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        // Mutation tests break paths on purpose. Such files must not end up in the repository.
        $this->previous = (string) getcwd();
        chdir($this->directory);
    }

    #[After]
    protected function removeDirectory(): void
    {
        chdir($this->previous);
        array_map(unlink(...), glob($this->directory . '/*') ?: []);
        rmdir($this->directory);
    }
}
