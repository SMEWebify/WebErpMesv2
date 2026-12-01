<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/dashboard';

    public const WORKSHOP = '/workshop';

    public const CUSTOMER_HOME = '/customer';

    /**
     * The controller namespace for the application.
     *
     * When present, controller route declarations will automatically be prefixed with this namespace.
     *
     * @var string|null
     */
    // protected $namespace = 'App\\Http\\Controllers';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->namespace)
                ->group(base_path('routes/api.php'));

            // WebDAV d'Excel / Word : ni session ni CSRF, avant les routes web
            // pour qu'aucune route générique de celles-ci ne l'intercepte.
            Route::namespace($this->namespace)
                ->group(base_path('routes/dav.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/web.php'));

            Route::middleware('web')
                ->namespace($this->namespace)
                ->group(base_path('routes/auth.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        // Par jeton d'API : deux intégrations du même utilisateur technique ne se
        // partagent pas leur quota. Session ou sans jeton : par utilisateur, sinon par IP.
        RateLimiter::for('api', function (Request $request) {
            $token = $request->user()?->currentAccessToken();
            $key = $token instanceof \Laravel\Sanctum\PersonalAccessToken
                ? 'token:' . $token->getKey()
                : (optional($request->user())->id ?: $request->ip());

            return Limit::perMinute(60)->by($key);
        });
    }
}
