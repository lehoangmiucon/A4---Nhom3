<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$defaults = null;
$output = null;
$created = false;
$failed = false;
$destination = $argv[1] ?? '';
try {
    $release = dirname(__DIR__, 2);
    require $release.'/vendor/autoload.php';
    $app = require $release.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $connection = Illuminate\Support\Facades\DB::connection()->getConfig();
    if (! $app->environment('production') || ! in_array($connection['driver'], ['mysql', 'mariadb'], true)) {
        throw new RuntimeException('Unsupported backup environment.');
    }
    $directory = realpath(dirname($destination));
    $privateDirectory = realpath(dirname($release, 2).'/backups');
    if (! $directory || $directory !== $privateDirectory || is_link($destination)
        || ! preg_match('/\A[a-f0-9]{40}-[0-9]+-[0-9]+\.sql\z/', basename($destination))) {
        throw new RuntimeException('Backup destination must be in the dedicated private backup directory.');
    }

    $output = fopen($destination, 'xb');
    if ($output === false) {
        throw new RuntimeException('Cannot create backup.');
    }
    $created = true;
    chmod($destination, 0600);
    $defaults = tempnam($directory, '.mysql-');
    if ($defaults === false) {
        throw new RuntimeException('Cannot create private client configuration.');
    }
    chmod($defaults, 0600);
    $quote = fn ($value) => '"'.str_replace(
        ['\\', '"', "\n", "\r"], ['\\\\', '\\"', '\\n', '\\r'], (string) $value
    ).'"';
    $options = "[client]\n";
    foreach (['host' => 'host', 'port' => 'port', 'username' => 'user', 'password' => 'password',
        'unix_socket' => 'socket', 'charset' => 'default-character-set'] as $key => $option) {
        if (isset($connection[$key]) && $connection[$key] !== '') {
            $options .= $option.'='.$quote($connection[$key])."\n";
        }
    }
    // A verified database TLS CA, when configured, also applies to the dump client.
    $ca = $connection['options'][PDO::MYSQL_ATTR_SSL_CA] ?? null;
    if ($ca) {
        $options .= 'ssl-ca='.$quote($ca)."\n";
    }
    file_put_contents($defaults, $options);
    $command = [$argv[2] ?? 'mysqldump', '--defaults-extra-file='.$defaults,
        '--single-transaction', '--quick', '--skip-lock-tables', '--no-tablespaces', '--hex-blob',
        '--databases', $connection['database']];
    $process = proc_open($command, [0 => ['pipe', 'r'], 1 => $output, 2 => ['pipe', 'w']], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start database backup.');
    }
    fclose($pipes[0]);
    // Consume diagnostics but never echo credentials or database details into CI logs.
    stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $status = proc_close($process);
    fclose($output);
    $output = null;
    clearstatcache(true, $destination);
    if ($status !== 0 || filesize($destination) < 100) {
        throw new RuntimeException('Database backup failed.');
    }
    fwrite(STDOUT, "Private database backup completed.\n");
} catch (Throwable $error) {
    $failed = true;
    if (is_resource($output)) {
        fclose($output);
    }
    // Never remove an existing backup if creation with 'xb' failed.
    if ($created && is_file($destination)) {
        unlink($destination);
    }
    fwrite(STDERR, "Database backup failed; deployment will stop before migrations. Check the private server configuration and dump-client permissions.\n");
} finally {
    if (is_string($defaults) && is_file($defaults)) {
        unlink($defaults);
    }
}
exit($failed ? 1 : 0);
