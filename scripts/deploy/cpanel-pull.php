<?php

// Install outside public_html and invoke with PHP CLI from cPanel Cron Jobs.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

final class HelpdeskCpanelPull
{
    private string $root;
    private Closure $get;
    private Closure $download;
    private Closure $activate;

    public function __construct(private array $config, ?callable $get = null, ?callable $download = null, ?callable $activate = null)
    {
        $root = realpath($config['root'] ?? '');
        $public = realpath($config['public_root'] ?? '');
        $url = parse_url($config['url'] ?? '');
        if (! $root || ! $public || ! is_file($root.'/.helpdesk-deploy-root')
            || $root === $public || str_starts_with($root, $public.DIRECTORY_SEPARATOR)
            || ! preg_match('~\A[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+\z~', $config['repository'] ?? '')
            || ! is_array($url) || ($url['scheme'] ?? '') !== 'https' || empty($url['host'])
            || isset($url['user']) || isset($url['pass']) || isset($url['query']) || isset($url['fragment'])) {
            throw new RuntimeException('Private deployment configuration is invalid.');
        }
        $this->root = $root;
        $this->get = Closure::fromCallable($get ?? self::getHttps(...));
        $this->download = Closure::fromCallable($download ?? self::downloadHttps(...));
        $this->activate = Closure::fromCallable($activate ?? $this->activateRelease(...));
    }

    public function run(): array
    {
        if (is_file($this->root.'/PAUSED')) {
            return ['status' => 'paused'];
        }
        if (is_link($this->root.'/.pull.lock')) {
            throw new RuntimeException('Unexpected lock symlink.');
        }
        $lock = fopen($this->root.'/.pull.lock', 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            return ['status' => 'busy'];
        }
        try {
            return $this->pull();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function pull(): array
    {
        $repository = $this->config['repository'];
        $releases = json_decode(($this->get)('https://api.github.com/repos/'.$repository.'/releases?per_page=30', 2097152), true, 512, JSON_THROW_ON_ERROR);
        if (! is_array($releases) || ! array_is_list($releases)) {
            throw new RuntimeException('GitHub release list is invalid.');
        }
        $candidates = [];
        foreach ($releases as $item) {
            if (! ($item['draft'] ?? true) && preg_match('/\Ahelpdesk-deploy-([a-f0-9]{40})-([0-9]{1,17})-([0-9]{1,6})\z/', $item['tag_name'] ?? '', $match)) {
                $candidates[] = ['revision' => $match[1], 'run' => (int) $match[2], 'attempt' => (int) $match[3], 'tag' => $match[0]];
            }
        }
        usort($candidates, fn ($a, $b) => [$b['run'], $b['attempt']] <=> [$a['run'], $a['attempt']]);
        $candidate = $candidates[0] ?? null;
        if (! $candidate) {
            return ['status' => 'idle'];
        }
        $stateFile = $this->root.'/state.json';
        if (is_link($stateFile)) {
            throw new RuntimeException('Unexpected state symlink.');
        }
        $previous = is_file($stateFile) ? json_decode(file_get_contents($stateFile), true, 512, JSON_THROW_ON_ERROR) : [];
        if (isset($previous['run'], $previous['attempt'])
            && [$previous['run'], $previous['attempt']] >= [$candidate['run'], $candidate['attempt']]) {
            return ['status' => 'idle', 'last_status' => $previous['status']];
        }
        $release = substr($candidate['tag'], strlen('helpdesk-deploy-'));
        $base = 'https://github.com/'.$repository.'/releases/download/'.$candidate['tag'];
        $manifest = json_decode(($this->get)($base.'/manifest.json', 16384), true, 512, JSON_THROW_ON_ERROR);
        if (($manifest['schema'] ?? null) !== 1 || ($manifest['release'] ?? null) !== $release
            || ($manifest['revision'] ?? null) !== $candidate['revision']
            || ! preg_match('/\A[a-f0-9]{64}\z/', $manifest['sha256'] ?? '')) {
            throw new RuntimeException('Release manifest is invalid.');
        }
        foreach (['incoming', 'logs'] as $directory) {
            $path = $this->root.'/'.$directory;
            if (is_link($path)) {
                throw new RuntimeException('Unexpected private directory symlink.');
            }
            if (! is_dir($path) && ! mkdir($path, 0750)) {
                throw new RuntimeException('Cannot create private deployment directory.');
            }
        }
        $archive = $this->root.'/incoming/'.$release.'.tar.gz';
        $temporary = $archive.'.part';
        if (is_link($archive) || is_link($temporary)) {
            throw new RuntimeException('Unexpected archive symlink.');
        }
        try {
            ($this->download)($base.'/helpdesk.tar.gz', $temporary, 536870912);
            if (! hash_equals($manifest['sha256'], hash_file('sha256', $temporary))) {
                throw new RuntimeException('Archive checksum mismatch.');
            }
            $this->verifyArchive($temporary, $manifest);
            if (! rename($temporary, $archive)) {
                throw new RuntimeException('Cannot stage verified archive.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
        $state = ['release' => $release, 'revision' => $candidate['revision'], 'run' => $candidate['run'],
            'attempt' => $candidate['attempt'], 'status' => 'running', 'updated_at' => gmdate(DATE_ATOM)];
        $this->writeState($state);
        try {
            $status = ($this->activate)($manifest) === 0 ? 'succeeded' : 'failed';
        } catch (Throwable $error) {
            $status = 'failed';
        }
        $state['status'] = $status;
        $state['updated_at'] = gmdate(DATE_ATOM);
        $this->writeState($state);
        return ['status' => $status, 'release' => $release];
    }

    private function verifyArchive(string $file, array $manifest): void
    {
        // PharData accepts compressed tar by content, including the temporary .part suffix.
        $tar = new PharData($file);
        $prefix = 'phar://'.str_replace('\\', '/', realpath($file)).'/';
        foreach (new RecursiveIteratorIterator($tar) as $item) {
            $name = substr(str_replace('\\', '/', $item->getPathname()), strlen($prefix));
            $parts = explode('/', $name);
            if ($item->isLink() || ! $item->isFile() || in_array('..', $parts, true)
                || ! in_array($parts[0], ['app', 'bootstrap', 'config', 'database', 'lang', 'public', 'resources', 'routes', 'vendor', 'scripts', 'artisan', 'composer.json', 'composer.lock'], true)
                || in_array('auth.json', $parts, true)
                || count(array_filter($parts, fn ($part) => str_starts_with($part, '.env'))) > 0
                || ($parts[0] === 'bootstrap' && ($parts[1] ?? '') === 'cache')
                || ($parts[0] === 'database' && ! in_array($parts[1] ?? '', ['migrations', 'factories', 'seeders'], true))
                || ($parts[0] === 'public' && in_array($parts[1] ?? '', ['storage', 'upload', 'uploads', 'avatars', 'attachments', 'hot'], true))) {
                throw new RuntimeException('Archive contains an unexpected path.');
            }
        }
        foreach (['artisan', 'vendor/autoload.php', 'bootstrap/app.php', 'public/index.php', 'public/deployment.json'] as $required) {
            if (! isset($tar[$required])) {
                throw new RuntimeException('Archive is missing a runtime file.');
            }
        }
        $metadata = json_decode($tar['public/deployment.json']->getContent(), true, 512, JSON_THROW_ON_ERROR);
        if (($metadata['revision'] ?? null) !== $manifest['revision'] || ($metadata['release'] ?? null) !== $manifest['release']) {
            throw new RuntimeException('Archive revision/release differs from manifest.');
        }
    }

    private function writeState(array $state): void
    {
        $temporary = $this->root.'/.state.tmp';
        if (is_link($temporary)) {
            throw new RuntimeException('Unexpected state symlink.');
        }
        if (file_put_contents($temporary, json_encode($state, JSON_THROW_ON_ERROR)."\n", LOCK_EX) === false
            || ! rename($temporary, $this->root.'/state.json')) {
            throw new RuntimeException('Cannot persist deployment state.');
        }
    }

    private function activateRelease(array $manifest): int
    {
        $script = $this->root.'/bin/activate.sh';
        if (! is_file($script) || is_link($script) || ! is_callable('proc_open')) {
            throw new RuntimeException('Install the trusted activation script and enable proc_open first.');
        }
        $log = fopen($this->root.'/logs/'.$manifest['release'].'.log', 'ab');
        $command = ['/bin/bash', $script, $this->root, $manifest['release'], $manifest['sha256'],
            $this->config['url'], $this->config['php'] ?? PHP_BINARY, $this->config['mysqldump'] ?? 'mysqldump', $manifest['revision'],
            rtrim($this->config['public_root'], '/').'/public'];
        $process = proc_open($command, [0 => ['pipe', 'r'], 1 => $log, 2 => $log], $pipes);
        if (! is_resource($process)) {
            fclose($log);
            throw new RuntimeException('Cannot start activation process.');
        }
        fclose($pipes[0]);
        $status = proc_close($process);
        fclose($log);
        return $status;
    }

    public static function getHttps(string $url, int $limit): string
    {
        $body = '';
        self::request($url, $limit, function (string $chunk) use (&$body): int {
            $body .= $chunk;
            return strlen($chunk);
        });
        return $body;
    }

    public static function downloadHttps(string $url, string $destination, int $limit): void
    {
        $file = fopen($destination, 'wb');
        if (! $file) {
            throw new RuntimeException('Cannot stage download.');
        }
        try {
            self::request($url, $limit, fn ($chunk) => fwrite($file, $chunk));
        } finally {
            fclose($file);
        }
    }

    private static function request(string $url, int $limit, callable $write): void
    {
        $curl = curl_init($url);
        $received = 0;
        curl_setopt_array($curl, [CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 180,
            CURLOPT_USERAGENT => 'Helpdesk-cPanel-Deploy/1', CURLOPT_FAILONERROR => true,
            CURLOPT_WRITEFUNCTION => function ($handle, $chunk) use (&$received, $limit, $write): int {
                $received += strlen($chunk);
                return $received <= $limit ? $write($chunk) : 0;
            }]);
        try {
            if (curl_exec($curl) === false || curl_getinfo($curl, CURLINFO_HTTP_CODE) !== 200) {
                throw new RuntimeException('GitHub HTTPS download failed or rate limit reached.');
            }
        } finally {
            curl_close($curl);
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $configuration = json_decode(file_get_contents($argv[1] ?? dirname(__DIR__).'/deploy.json'), true, 512, JSON_THROW_ON_ERROR);
        $result = (new HelpdeskCpanelPull($configuration))->run();
        echo json_encode($result, JSON_THROW_ON_ERROR)."\n";
        exit($result['status'] === 'failed' ? 1 : 0);
    } catch (Throwable $error) {
        fwrite(STDERR, "Pull deployment stopped: ".$error->getMessage()."\n");
        exit(1);
    }
}
