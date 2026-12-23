<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends \Illuminate\Foundation\Testing\TestCase
{
    public function createApplication()
    {
        $app = require __DIR__.'/../bootstrap/app.php';
        // Refuse to run database tests against any on-disk or live database.
        $app->afterBootstrapping(LoadConfiguration::class, function ($app) {
            if ($app['config']->get('database.default') !== 'sqlite'
                || $app['config']->get('database.connections.sqlite.database') !== ':memory:'
                || $app['config']->get('database.connections.sqlite.url')) {
                throw new \LogicException('Tests require SQLite :memory:.');
            }
        });
        $app->make(Kernel::class)->bootstrap();
        Http::preventStrayRequests();
        $app['config']->set([
            'services.fcm.credentials' => null,
            'services.gemini.key' => null,
            'services.openai.key' => null,
            'services.helpdesk_ai.provider' => 'openai',
            'mail.default' => 'array',
            'filesystems.disks.repair-evidence.root' => storage_path('framework/testing/disks/repair-evidence'),
            'filesystems.disks.public.root' => storage_path('framework/testing/disks/public'),
            'filesystems.disks.local.root' => storage_path('framework/testing/disks/local'),
        ]);

        return $app;
    }

    protected function setUpTraits()
    {
        // An empty in-memory connection only needs migrations, never a schema wipe.
        if (in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)
            && ! RefreshDatabaseState::$migrated) {
            $kernel = $this->app->make(Kernel::class);
            if ($kernel->call('migrate', ['--database' => 'sqlite', '--force' => true]) !== 0) {
                throw new \RuntimeException($kernel->output());
            }
            $kernel->setArtisan(null);
            RefreshDatabaseState::$inMemoryConnections = ['sqlite' => $this->app['db']->connection('sqlite')->getPdo()];
            RefreshDatabaseState::$migrated = true;
        }

        return parent::setUpTraits();
    }
}
