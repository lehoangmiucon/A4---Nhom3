<?php

// CLI bridge for voice-knowledge-web.mjs. Keep one SQLite :memory: connection
// across browser requests, with a fresh web guard and the browser's cookies.
use App\Models\Building;
use App\Models\Campus;
use App\Models\Category;
use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing') {
    exit(1);
}
require 'vendor/autoload.php';
$fixture = new class('browser') extends Tests\TestCase {};
$app = $fixture->createApplication(); // rejects any database other than in-memory SQLite
Notification::fake();
Http::fake(['*/auth_tokens' => Http::response(['name' => 'auth_tokens/test'])]);
config(['services.gemini.key' => 'test-only', 'services.chat_assistant' => 'gemini']);
if (Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]) !== 0) {
    throw new RuntimeException(Artisan::output());
}
$campus = Campus::firstOrFail();
$building = Building::create(['code' => 'H', 'name' => 'Dãy H', 'campus_id' => $campus->id]);
$room = $building->rooms()->create(['code' => 'H302', 'name' => 'Phòng H302']);
if (getenv('KB_PARTIAL_INVENTORY') === '1') {
    $projector = Category::create(['name' => 'Máy chiếu', 'color' => '#112233']);
    $room->equipment()->create(['name' => 'Epson H302', 'category_id' => $projector->id, 'status' => 'active']);
}
User::factory()->create(['email' => 'student@example.test', 'role' => 'student']);
$admin = User::factory()->create(['email' => 'admin@example.test', 'role' => 'admin', 'is_system_admin' => true]);
$admin->campuses()->attach($campus);
$app['env'] = 'integration'; // enable native CSRF checks
$kernel = $app->make(Kernel::class);
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    Auth::forgetGuards();
    Auth::shouldUse('web');
    $app['session.store']->flush();
    $cookies = [];
    foreach (explode(';', $input['headers']['cookie'] ?? '') as $pair) {
        if (str_contains($pair, '=')) {
            [$name, $value] = explode('=', trim($pair), 2);
            $cookies[$name] = rawurldecode($value);
        }
    }
    $request = Request::create(config('app.url').$input['url'], $input['method'], [], $cookies, [], [], $input['body']);
    $request->headers->add($input['headers']);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    echo json_encode([
        'status' => $response->getStatusCode(),
        'contentType' => $response->headers->get('Content-Type'),
        'cookies' => array_map('strval', $response->headers->getCookies()),
        'body' => base64_encode($response->getContent()),
    ], JSON_THROW_ON_ERROR).PHP_EOL;
}
