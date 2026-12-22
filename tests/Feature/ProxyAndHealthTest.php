<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// No RefreshDatabase here: these tests swap the default connection, and the
// health check needs nothing more than a connection that opens.

function probeRoute(): void
{
    Route::get('/_proxy-probe', fn (Request $request) => [
        'secure' => $request->isSecure(),
        'ip' => $request->ip(),
    ]);
}

/** Re-run the provider so it picks up config changed inside the test. */
function rebootAppProvider(): void
{
    (new AppServiceProvider(app()))->boot();
}

const FORWARDED_HEADERS = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'];

it('ignores X-Forwarded headers when no proxy is trusted', function () {
    probeRoute();

    $this->get('/_proxy-probe', FORWARDED_HEADERS)
        ->assertExactJson(['secure' => false, 'ip' => '127.0.0.1']);
});

it('honours X-Forwarded headers from the proxies listed in TRUSTED_PROXIES', function (string $proxies) {
    config(['app.trusted_proxies' => $proxies]);
    rebootAppProvider();
    probeRoute();

    $this->get('/_proxy-probe', FORWARDED_HEADERS)
        ->assertExactJson(['secure' => true, 'ip' => '203.0.113.9']);
})->with(['any proxy' => '*', 'listed address' => '10.0.0.1, 127.0.0.1']);

it('generates https links when APP_URL is https', function () {
    config(['app.url' => 'https://books.example.test']);
    rebootAppProvider();

    expect(route('login'))->toStartWith('https://');
});

it('marks the session cookie secure by default when APP_URL is https', function () {
    // env() reads $_SERVER first, so this stands in for APP_URL in .env.
    $saved = $_SERVER['APP_URL'] ?? null;
    $_SERVER['APP_URL'] = 'https://books.example.test';

    $config = require config_path('session.php');

    if ($saved === null) {
        unset($_SERVER['APP_URL']);
    } else {
        $_SERVER['APP_URL'] = $saved;
    }

    expect($config['secure'])->toBeTrue();
});

it('reports healthy at /up when the database is reachable', function () {
    $this->get('/up')->assertOk();
});

it('reports unhealthy at /up when the database cannot be opened', function () {
    config([
        'database.connections.unreachable' => [
            'driver' => 'sqlite',
            'database' => storage_path('framework/testing/does-not-exist.sqlite'),
            'prefix' => '',
        ],
        'database.default' => 'unreachable',
    ]);

    $this->get('/up')->assertStatus(500);
});
