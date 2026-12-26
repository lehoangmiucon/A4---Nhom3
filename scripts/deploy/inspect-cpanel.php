<?php

// Read-only hosting inspection. Does not read .env contents, alter cron or deploy.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

$home = rtrim((string) getenv('HOME'), '/');
if ($home === '' || ! is_dir($home)) {
    fwrite(STDERR, "Run this file from the cPanel Terminal account.\n");
    exit(1);
}
$app = $home.'/public_html';
$result = ['php' => PHP_VERSION, 'php_binary' => PHP_BINARY, 'home' => $home,
    'app_candidate' => $app, 'document_root' => null, 'proc_open' => is_callable('proc_open'),
    'cron_not_configured_by_this_check' => true];
foreach (['curl', 'json', 'Phar', 'pdo_mysql', 'gd', 'mbstring', 'fileinfo', 'openssl'] as $extension) {
    $result['extensions'][$extension] = extension_loaded($extension);
}
foreach (['artisan', 'index.php', 'public/index.php', 'public', 'storage', 'public/storage', '.env'] as $relative) {
    $path = $app.'/'.$relative;
    $result['paths'][$relative] = ['exists' => file_exists($path), 'symlink' => is_link($path),
        'realpath' => realpath($path) ?: null];
}
$result['free_disk_bytes'] = disk_free_space($home);
$uapi = '/usr/local/cpanel/bin/uapi';
if (is_callable('proc_open') && is_executable($uapi)) {
    $process = proc_open([$uapi, '--output=json', 'DomainInfo', 'single_domain_data', 'domain=helpdesk.io.vn'],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (is_resource($process)) {
        fclose($pipes[0]);
        $data = json_decode(stream_get_contents($pipes[1], 2097152), true);
        fclose($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        proc_close($process);
        $result['document_root'] = $data['result']['data']['documentroot'] ?? null;
    }
}
if (extension_loaded('curl')) {
    $request = curl_init('https://api.github.com/repos/lehoangmiucon/A4---Nhom3');
    curl_setopt_array($request, [CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_TIMEOUT => 15,
        CURLOPT_USERAGENT => 'Helpdesk-cPanel-Readiness/1', CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_WRITEFUNCTION => fn ($handle, $chunk) => strlen($chunk)]);
    $success = curl_exec($request);
    $result['github_https_status'] = $success === false ? 0 : curl_getinfo($request, CURLINFO_HTTP_CODE);
    curl_close($request);
}
foreach (['php', 'php_binary', 'home', 'app_candidate', 'document_root', 'proc_open', 'free_disk_bytes', 'github_https_status'] as $key) {
    $value = $result[$key] ?? 'unknown';
    echo $key.'='.(is_bool($value) ? ($value ? 'yes' : 'no') : $value)."\n";
}
echo 'extensions='.json_encode($result['extensions'], JSON_THROW_ON_ERROR)."\n";
foreach ($result['paths'] as $name => $path) {
    echo $name.'='.($path['exists'] ? $path['realpath'] : 'missing').($path['symlink'] ? ' [symlink]' : '')."\n";
}
echo "website_changed=no; cron_changed=no; env_contents_read=no\n";
