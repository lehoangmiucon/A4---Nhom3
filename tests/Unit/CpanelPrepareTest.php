<?php

use PHPUnit\Framework\TestCase;

final class CpanelPrepareTest extends TestCase
{
    private string $home;
    private array $files;
    private array $hashes;

    protected function setUp(): void
    {
        require_once dirname(__DIR__, 2).'/scripts/deploy/prepare-cpanel.php';
        $this->home = sys_get_temp_dir().'/helpdesk-prepare-'.bin2hex(random_bytes(8));
        mkdir($this->home.'/public_html/public', 0755, true);
        mkdir($this->home.'/public_html/storage');
        file_put_contents($this->home.'/public_html/artisan', 'fixture');
        file_put_contents($this->home.'/public_html/.env', 'APP_KEY=fixture-only');
        file_put_contents($this->home.'/public_html/.htaccess', 'original rewrite');
        $this->files = ['cpanel-pull.php' => '<?php echo "fixture";', 'remote.sh' => '#!/bin/bash'];
        $this->hashes = array_map(fn ($body) => hash('sha256', $body), $this->files);
    }

    public function test_preparation_stays_paused_and_does_not_move_site_or_data(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('Native symlink privileges unavailable; runs on Ubuntu CI.');
        }
        $result = helpdeskPrepareCpanel($this->home, str_repeat('a', 40), $this->files, $this->hashes);
        $root = $this->home.'/helpdesk-deploy';
        self::assertSame('prepared_paused', $result['status']);
        self::assertFileExists($root.'/PAUSED');
        self::assertFileExists($root.'/bin/cpanel-pull.php');
        self::assertSame($this->home.'/public_html/storage', readlink($root.'/shared/storage'));
        self::assertSame('APP_KEY=fixture-only', file_get_contents($this->home.'/public_html/.env'));
        self::assertSame('original rewrite', file_get_contents($this->home.'/public_html/.htaccess'));
        self::assertDirectoryExists($this->home.'/public_html/public');
        self::assertFalse(is_link($this->home.'/public_html/public'));
        self::assertFileDoesNotExist($root.'/current');
        self::assertFileDoesNotExist($root.'/state.json');
        self::assertSame(0600, fileperms($root.'/deploy.json') & 0777);
        self::assertSame(0700, fileperms($root.'/bin') & 0777);
        self::assertSame(0711, fileperms($root) & 0777);
    }

    public function test_wrong_component_hash_cannot_install_or_modify_website(): void
    {
        $this->files['remote.sh'] .= 'tampered';
        try {
            helpdeskPrepareCpanel($this->home, str_repeat('a', 40), $this->files, $this->hashes);
            self::fail('Unverified component accepted');
        } catch (RuntimeException $error) {
            self::assertDirectoryDoesNotExist($this->home.'/helpdesk-deploy');
            self::assertSame('original rewrite', file_get_contents($this->home.'/public_html/.htaccess'));
        }
    }

    public function test_existing_active_installation_is_not_paused_or_overwritten(): void
    {
        mkdir($this->home.'/helpdesk-deploy');
        file_put_contents($this->home.'/helpdesk-deploy/owner-note', 'keep');
        try {
            helpdeskPrepareCpanel($this->home, str_repeat('a', 40), $this->files, $this->hashes);
            self::fail('Unrelated/active directory accepted');
        } catch (RuntimeException $error) {
            self::assertSame('keep', file_get_contents($this->home.'/helpdesk-deploy/owner-note'));
            self::assertFileDoesNotExist($this->home.'/helpdesk-deploy/PAUSED');
        }
    }

    protected function tearDown(): void
    {
        if (! isset($this->home)) {
            return;
        }
        $path = realpath($this->home);
        $base = realpath(sys_get_temp_dir());
        if (! $path || ! $base || ! str_starts_with($path, $base.DIRECTORY_SEPARATOR.'helpdesk-prepare-')) {
            throw new RuntimeException('Refusing unsafe fixture cleanup');
        }
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($entries as $entry) {
            $entry->isDir() && ! $entry->isLink() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }
        rmdir($path);
    }
}
