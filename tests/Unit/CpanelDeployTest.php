<?php

use PHPUnit\Framework\TestCase;

final class CpanelDeployTest extends TestCase
{
    private string $fixture;
    private string $root;
    private array $configuration;
    private array $responses = [];
    private int $activations = 0;
    private int $activationStatus = 0;
    private string $revision;
    private string $release;

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2).'/scripts/deploy/cpanel-pull.php';
        $this->fixture = sys_get_temp_dir().'/helpdesk-pull-'.bin2hex(random_bytes(8));
        $this->root = $this->fixture.'/deploy';
        mkdir($this->root, 0750, true);
        mkdir($this->fixture.'/public_html');
        touch($this->root.'/.helpdesk-deploy-root');
        $this->configuration = [
            'root' => $this->root, 'public_root' => $this->fixture.'/public_html',
            'repository' => 'team/helpdesk', 'url' => 'https://helpdesk.example.test',
            'php' => PHP_BINARY, 'mysqldump' => 'mysqldump',
        ];
        $this->revision = str_repeat('a', 40);
        $this->release = $this->revision.'-123-1';
        $tar = new PharData($this->fixture.'/fixture.tar');
        foreach (['artisan', 'vendor/autoload.php', 'bootstrap/app.php', 'public/index.php'] as $file) {
            $tar->addFromString($file, 'fixture');
        }
        $tar->addFromString('public/deployment.json', json_encode([
            'revision' => $this->revision, 'release' => $this->release,
        ]));
        $tar->compress(Phar::GZ);
        unset($tar);
        $archive = file_get_contents($this->fixture.'/fixture.tar.gz');
        $tag = 'helpdesk-deploy-'.$this->release;
        $base = 'https://github.com/team/helpdesk/releases/download/'.$tag;
        $this->responses = [
            'https://api.github.com/repos/team/helpdesk/releases?per_page=30' => json_encode([
                ['tag_name' => $tag, 'draft' => false],
            ]),
            $base.'/manifest.json' => json_encode([
                'schema' => 1, 'release' => $this->release, 'revision' => $this->revision,
                'sha256' => hash('sha256', $archive),
            ]),
            $base.'/helpdesk.tar.gz' => $archive,
        ];
    }

    private function runPull(): array
    {
        $get = function (string $url, int $limit): string {
            $body = $this->responses[$url] ?? throw new RuntimeException('Unexpected request');
            if (strlen($body) > $limit) {
                throw new RuntimeException('Response too large');
            }
            return $body;
        };
        $download = function (string $url, string $destination, int $limit) use ($get): void {
            file_put_contents($destination, $get($url, $limit));
        };
        $activate = function (): int {
            $this->activations++;
            return $this->activationStatus;
        };
        return (new HelpdeskCpanelPull($this->configuration, $get, $download, $activate))->run();
    }

    public function test_paused_installation_does_not_call_github_or_activate(): void
    {
        touch($this->root.'/PAUSED');
        $this->responses = [];
        self::assertSame('paused', $this->runPull()['status']);
        self::assertSame(0, $this->activations);
    }

    public function test_verified_release_activates_once_and_keeps_private_state(): void
    {
        self::assertSame('succeeded', $this->runPull()['status']);
        self::assertSame('idle', $this->runPull()['status']);
        self::assertSame(1, $this->activations);
        self::assertFileExists($this->root.'/state.json');
        self::assertFileDoesNotExist($this->fixture.'/public_html/state.json');
    }

    public function test_bad_checksum_never_activates(): void
    {
        foreach ($this->responses as $url => $body) {
            if (str_ends_with($url, '/helpdesk.tar.gz')) {
                $this->responses[$url] = $body.'tampered';
            }
        }
        try {
            $this->runPull();
            self::fail('Bad checksum accepted');
        } catch (RuntimeException $error) {
            self::assertSame(0, $this->activations);
            self::assertFileDoesNotExist($this->root.'/state.json');
        }
    }

    public function test_manifest_cannot_override_paths_or_select_another_revision(): void
    {
        foreach ($this->responses as $url => $body) {
            if (str_ends_with($url, '/manifest.json')) {
                $manifest = json_decode($body, true);
                $manifest['release'] = '../../public_html/index.php';
                $this->responses[$url] = json_encode($manifest);
            }
        }
        $this->expectException(RuntimeException::class);
        $this->runPull();
    }

    public function test_failed_activation_is_not_automatically_retried(): void
    {
        $this->activationStatus = 1;
        self::assertSame('failed', $this->runPull()['status']);
        self::assertSame('idle', $this->runPull()['status']);
        self::assertSame(1, $this->activations);
    }

    public function test_an_older_build_cannot_replace_a_newer_attempt(): void
    {
        file_put_contents($this->root.'/state.json', json_encode(['run' => 124, 'attempt' => 1, 'status' => 'succeeded']));
        self::assertSame('idle', $this->runPull()['status']);
        self::assertSame(0, $this->activations);
    }

    public function test_archive_metadata_must_match_the_published_run(): void
    {
        $bad = new PharData($this->fixture.'/wrong.tar');
        foreach (['artisan', 'vendor/autoload.php', 'bootstrap/app.php', 'public/index.php'] as $name) {
            $bad->addFromString($name, 'fixture');
        }
        $bad->addFromString('public/deployment.json', json_encode(['revision' => $this->revision, 'release' => $this->revision.'-122-1']));
        $bad->compress(Phar::GZ);
        unset($bad);
        $bytes = file_get_contents($this->fixture.'/wrong.tar.gz');
        foreach ($this->responses as $url => $body) {
            if (str_ends_with($url, '/helpdesk.tar.gz')) {
                $this->responses[$url] = $bytes;
            } elseif (str_ends_with($url, '/manifest.json')) {
                $manifest = json_decode($body, true);
                $manifest['sha256'] = hash('sha256', $bytes);
                $this->responses[$url] = json_encode($manifest);
            }
        }
        $this->expectException(RuntimeException::class);
        $this->runPull();
    }

    public function test_drafts_and_unrelated_releases_are_ignored(): void
    {
        $this->responses['https://api.github.com/repos/team/helpdesk/releases?per_page=30'] = json_encode([
            ['tag_name' => 'v1.0.0', 'draft' => false],
            ['tag_name' => 'helpdesk-deploy-'.$this->release, 'draft' => true],
        ]);
        self::assertSame('idle', $this->runPull()['status']);
        self::assertSame(0, $this->activations);
    }

    public function test_private_deploy_root_must_not_be_under_public_html(): void
    {
        mkdir($this->fixture.'/public_html/deploy');
        touch($this->fixture.'/public_html/deploy/.helpdesk-deploy-root');
        $this->configuration['root'] = $this->fixture.'/public_html/deploy';
        $this->expectException(RuntimeException::class);
        $this->runPull();
    }

    protected function tearDown(): void
    {
        if (! isset($this->fixture)) {
            return;
        }
        $path = realpath($this->fixture);
        $temporary = realpath(sys_get_temp_dir());
        if (! $path || ! $temporary || ! str_starts_with($path, $temporary.DIRECTORY_SEPARATOR.'helpdesk-pull-')) {
            throw new RuntimeException('Refusing unsafe test cleanup');
        }
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($items as $item) {
            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }
}
