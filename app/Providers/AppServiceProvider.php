<?php

namespace App\Providers;

use App\Models\Product;
use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        $this->configureProxiesAndScheme();

        // /up also opens the database connection, so an uptime monitor or the
        // container health check notices when the app cannot reach its data.
        Event::listen(DiagnosingHealth::class, fn () => DB::connection()->getPdo());

        // Note: App\Listeners\LogAuthentication is wired to the Login, Failed
        // and Logout events by Laravel's automatic event discovery, which scans
        // app/Listeners and binds every public handle* method to the type-hint
        // of its first parameter. Registering it manually here as well binds
        // each handler twice and writes two audit rows per authentication event.

        View::composer('components.dashboard.sidebar', function ($view) {
            $view->with('productCount', Cache::remember('products.count', 60, fn () => Product::count()));
        });
    }

    /**
     * Providers boot before the request passes through the global middleware,
     * so setting the trusted proxies here takes effect for every request. It
     * is done here rather than in bootstrap/app.php because config (and so the
     * config cache) is not loaded yet when that file runs.
     */
    private function configureProxiesAndScheme(): void
    {
        $proxies = trim((string) config('app.trusted_proxies'));

        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Generated links follow APP_URL's scheme even if a proxy in front was
        // not listed above, so pages never mix http links into an https site.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceHttps();
        }
    }
}
