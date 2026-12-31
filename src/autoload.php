<?php

declare(strict_types=1);

// The web host needs no Composer because the application has no runtime packages.
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'IpInfo\\')) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, 7)) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
