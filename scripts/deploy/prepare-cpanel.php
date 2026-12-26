<?php

// One-time private preparation only. Does not switch public, run migrations or add cron.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

const HELPDESK_CI_COMPONENTS = [
    'cpanel-pull.php' => '4898a3f8fa0e199812a8fd14e1992fc98fccdcc106e00ed879656ee951c3bddb',
    'remote.sh' => 'e0a7e876f5d23725a59cdd2371ca617ed456add1d3cb2ee8be3b5e9d430e4f97',
];

function helpdeskPrepareCpanel(string $home, string $source, array $files, array $expected = HELPDESK_CI_COMPONENTS): array
{
    if (! preg_match('/\A[a-f0-9]{40}\z/', $source)) {
        throw new RuntimeException('Expected a full reviewed source commit.');
    }
    foreach (['cpanel-pull.php', 'remote.sh'] as $name) {
        if (! isset($files[$name], $expected[$name]) || ! hash_equals($expected[$name], hash('sha256', $files[$name]))) {
            throw new RuntimeException('Component checksum mismatch: '.$name);
        }
    }
    $home = realpath($home);
    $app = $home ? $home.'/public_html' : '';
    if (! $home || ! is_file($app.'/artisan') || ! is_file($app.'/.env') || ! is_dir($app.'/storage') || ! is_dir($app.'/public')) {
        throw new RuntimeException('Expected the inspected Laravel layout in HOME/public_html.');
    }
    $root = $home.'/helpdesk-deploy';
    $marker = "helpdesk-cpanel-deploy-v1\n";
    if (is_link($root) || (file_exists($root) && (! is_dir($root)
        || ! is_file($root.'/.helpdesk-deploy-root') || file_get_contents($root.'/.helpdesk-deploy-root') !== $marker
        || ! is_file($root.'/PAUSED') || file_exists($root.'/state.json')))) {
        throw new RuntimeException('Deployment directory already exists and is unrelated or active; nothing was overwritten.');
    }
    $oldMask = umask(0077);
    $lock = null;
    try {
        $directory = function (string $path, int $mode): void {
            if (is_link($path) || (file_exists($path) && ! is_dir($path))) {
                throw new RuntimeException('Unexpected private directory type.');
            }
            if (! is_dir($path) && ! mkdir($path, $mode)) {
                throw new RuntimeException('Cannot create deployment directory.');
            }
            if (! chmod($path, $mode)) {
                throw new RuntimeException('Cannot set private directory permissions.');
            }
        };
        $write = function (string $path, string $bytes): void {
            if (is_link($path) || (file_exists($path) && (! is_file($path) || file_get_contents($path) !== $bytes))) {
                throw new RuntimeException('Existing private file differs; nothing was overwritten.');
            }
            if (! file_exists($path) && file_put_contents($path, $bytes, LOCK_EX) === false) {
                throw new RuntimeException('Cannot write private component.');
            }
            chmod($path, 0600);
        };
        $directory($root, 0711);
        $lock = fopen($root.'/.pull.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Deployment worker is busy; no installation attempted.');
        }
        $write($root.'/.helpdesk-deploy-root', $marker);
        if (! is_file($root.'/PAUSED')) {
            $write($root.'/PAUSED', "Prepared only; remove after hosting and cron review.\n");
        }
        foreach (['bin', 'logs', 'backups', 'incoming'] as $name) {
            $directory($root.'/'.$name, 0700);
        }
        foreach (['releases', 'shared'] as $name) {
            $directory($root.'/'.$name, 0711);
        }
        $write($root.'/bin/cpanel-pull.php', $files['cpanel-pull.php']);
        $write($root.'/bin/activate.sh', $files['remote.sh']);
        foreach (['.env', 'storage'] as $name) {
            $link = $root.'/shared/'.$name;
            if (is_link($link)) {
                if (readlink($link) !== $app.'/'.$name) {
                    throw new RuntimeException('Shared link points to a different location.');
                }
            } elseif (file_exists($link) || ! symlink($app.'/'.$name, $link)) {
                throw new RuntimeException('Cannot create the expected shared reference.');
            }
        }
        $config = ['root' => $root, 'public_root' => $app, 'repository' => 'lehoangmiucon/A4---Nhom3',
            'url' => 'https://helpdesk.io.vn', 'php' => PHP_BINARY, 'mysqldump' => '/bin/mysqldump'];
        $write($root.'/deploy.json', json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
        $command = escapeshellarg(PHP_BINARY).' '.escapeshellarg($root.'/bin/cpanel-pull.php').' '.escapeshellarg($root.'/deploy.json');
        return ['status' => 'prepared_paused', 'root' => $root, 'worker_command' => $command,
            'cron_command' => $command.' >> '.escapeshellarg($root.'/logs/cron.log').' 2>&1',
            'website_changed' => false, 'database_changed' => false, 'cron_changed' => false, 'env_contents_read' => false];
    } finally {
        if (is_resource($lock)) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        umask($oldMask);
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $source = $argv[1] ?? '';
        if (PHP_VERSION_ID < 80200 || ! preg_match('/\A[a-f0-9]{40}\z/', $source) || ! is_callable('proc_open') || ! extension_loaded('curl')) {
            throw new RuntimeException('Expected PHP 8.2+, curl, proc_open and the reviewed source commit.');
        }
        $files = [];
        foreach (HELPDESK_CI_COMPONENTS as $name => $checksum) {
            $url = 'https://api.github.com/repos/lehoangmiucon/A4---Nhom3/contents/scripts/deploy/'.$name.'?ref='.$source;
            $curl = curl_init($url);
            $body = '';
            curl_setopt_array($curl, [CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 40,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_HTTPHEADER => ['Accept: application/vnd.github.raw+json'], CURLOPT_USERAGENT => 'Helpdesk-cPanel-Prepare/1',
                CURLOPT_FAILONERROR => true, CURLOPT_WRITEFUNCTION => function ($handle, $chunk) use (&$body): int {
                    if (strlen($body) + strlen($chunk) > 1048576) {
                        return 0;
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                }]);
            try {
                if (curl_exec($curl) === false || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200) {
                    throw new RuntimeException('Component download failed; no website change.');
                }
            } finally {
                curl_close($curl);
            }
            $files[$name] = $body;
        }
        $result = helpdeskPrepareCpanel((string) getenv('HOME'), $source, $files);
        $root = $result['root'];
        $process = proc_open([PHP_BINARY, $root.'/bin/cpanel-pull.php', $root.'/deploy.json'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (! is_resource($process)) {
            throw new RuntimeException('Private setup is paused; worker check could not start.');
        }
        fclose($pipes[0]);
        $check = json_decode(stream_get_contents($pipes[1], 16384), true);
        fclose($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $status = proc_close($process);
        if ($status !== 0 || ($check['status'] ?? '') !== 'paused') {
            throw new RuntimeException('Private setup remains paused; worker validation did not pass.');
        }
        $result['worker_status'] = 'paused';
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    } catch (Throwable $error) {
        fwrite(STDERR, 'Preparation stopped: '.$error->getMessage()."\n");
        exit(1);
    }
}
