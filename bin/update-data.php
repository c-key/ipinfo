<?php

declare(strict_types=1);

// Cron runs this every hour. It downloads only what is due, see docs/hosting.md.

use IpInfo\Infrastructure\DataUpdate;

require dirname(__DIR__) . '/vendor/autoload.php';

$directory = dirname(__DIR__) . '/data/lists';
if (!is_dir($directory)) {
    mkdir($directory, 0700, true);
}
$lock = fopen("$directory/lock", 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    fwrite(STDERR, "Another update is running or $directory is not writable.\n");
    exit(1);
}
$context = stream_context_create(['http' => ['timeout' => 30]]);
$token = dirname(__DIR__) . '/data/ip2proxy-token';
$update = new DataUpdate(
    $directory,
    static fn (string $url, string $file): bool => @copy($url, $file, $context),
    is_file($token) ? trim((string) file_get_contents($token)) : null,
);
$failed = false;
foreach ($update->run(time()) as $name => $error) {
    // Cron mails every output, therefore success is silent.
    if ($error !== null) {
        fwrite(STDERR, "$name: $error\n");
        $failed = true;
    }
}
exit($failed ? 1 : 0);
