<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class DeploymentHealthController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $file = public_path('deployment.json');
        $metadata = null;
        if (is_file($file) && is_readable($file) && filesize($file) <= 16384) {
            $metadata = json_decode(file_get_contents($file), true);
        }
        if (! is_array($metadata)) {
            $metadata = [];
        }
        $revision = $metadata['revision'] ?? '';
        $release = $metadata['release'] ?? '';
        $valid = is_string($revision) && is_string($release)
            && preg_match('/\A[a-f0-9]{40}\z/', $revision)
            && preg_match('/\A'.$revision.'-[0-9]{1,17}-[0-9]{1,6}\z/', $release);

        return response()->json($valid ? ['revision' => $revision, 'release' => $release] : ['status' => 'not_packaged'],
            $valid ? 200 : 503, ['Cache-Control' => 'no-store']);
    }
}
