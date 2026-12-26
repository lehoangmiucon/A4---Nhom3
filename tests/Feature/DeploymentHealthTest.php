<?php

namespace Tests\Feature;

use Tests\TestCase;

class DeploymentHealthTest extends TestCase
{
    private string $metadataDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->metadataDirectory = storage_path('framework/testing/deployment-health-'.bin2hex(random_bytes(8)));
        mkdir($this->metadataDirectory, 0750, true);
        $this->app->usePublicPath($this->metadataDirectory);
    }

    public function test_unbuilt_runtime_cannot_claim_deployment_success(): void
    {
        $this->getJson('/up/deployment')->assertStatus(503)->assertExactJson(['status' => 'not_packaged']);
    }

    public function test_health_reports_only_identity_from_the_running_app_directory(): void
    {
        $revision = str_repeat('a', 40);
        file_put_contents($this->metadataDirectory.'/deployment.json', json_encode([
            'revision' => $revision, 'release' => $revision.'-123-1', 'private_field' => 'must-not-leak',
        ]));
        $response = $this->getJson('/up/deployment');
        $response->assertOk()->assertExactJson(['revision' => $revision, 'release' => $revision.'-123-1']);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_invalid_identity_is_not_exposed_as_a_successful_build(): void
    {
        file_put_contents($this->metadataDirectory.'/deployment.json', '{"revision":"main","release":"not-a-build"}');
        $this->getJson('/up/deployment')->assertStatus(503)->assertExactJson(['status' => 'not_packaged']);
    }

    protected function tearDown(): void
    {
        if (isset($this->metadataDirectory)) {
            if (is_file($this->metadataDirectory.'/deployment.json')) {
                unlink($this->metadataDirectory.'/deployment.json');
            }
            rmdir($this->metadataDirectory);
        }
        parent::tearDown();
    }
}
