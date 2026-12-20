<?php

namespace App\Providers;

use App\Http\Middleware\ThrottleWriteRequests;
use App\Support\WriteRequestLimits;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/dashboard';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('web-writes', fn (Request $request) => WriteRequestLimits::forRequest($request));

        $this->app->booted(function (): void {
            // Package routes can be registered outside both standard groups.
            // Include them in coverage after all providers have registered routes.
            foreach (Route::getRoutes() as $route) {
                $middleware = $route->middleware();
                if (! in_array('web', $middleware, true) && ! in_array('api', $middleware, true)
                    && ! in_array(ThrottleWriteRequests::class, $middleware, true)) {
                    $route->middleware(ThrottleWriteRequests::class);
                }
            }
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        $this->routes(function () {
            Route::get('/health', \App\Http\Controllers\HealthController::class)
                ->middleware('throttle:120,1')->name('system.health');
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
