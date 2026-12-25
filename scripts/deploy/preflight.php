<?php

// CLI only. No HTTP deployment endpoint is installed.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

try {
    $release = dirname(__DIR__, 2);
    require $release.'/vendor/autoload.php';
    $app = require $release.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (! $app->environment('production') || config('app.debug') || ! config('app.key')) {
        throw new RuntimeException('Production environment, debug=false and the existing APP_KEY are required.');
    }
    if (rtrim((string) config('app.url'), '/') !== rtrim($argv[1] ?? '', '/')) {
        throw new RuntimeException('APP_URL differs from DEPLOY_URL.');
    }
    if (! in_array(config('database.default'), ['mysql', 'mariadb'], true)) {
        throw new RuntimeException('This deployment supports MySQL/MariaDB production databases.');
    }
    Illuminate\Support\Facades\DB::connection()->getPdo();
    if (! is_writable(storage_path()) || ! is_writable($release.'/bootstrap/cache')) {
        throw new RuntimeException('Storage and bootstrap/cache must be writable by PHP.');
    }
    fwrite(STDOUT, "Production preflight passed.\n");
} catch (Throwable $error) {
    // PDO/provider exceptions can contain connection details; keep them out of Actions logs.
    fwrite(STDERR, "Production preflight failed. Check PHP requirements, production .env, database, URL and filesystem permissions on the server.\n");
    exit(1);
}
