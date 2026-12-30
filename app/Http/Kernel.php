<?php

namespace App\Http;

use Illuminate\Foundation\Http\Kernel as HttpKernel;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array
     */
    protected $middleware = [
        // \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
    ];

    /**
     * The application's route middleware groups.
     *
     * @var array
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            // \Illuminate\Session\Middleware\AuthenticateSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \App\Http\Middleware\ActivityByUser::class,
            \App\Http\Middleware\CheckBanned::class,
            // Compte de poste atelier (workshop-kiosk) : écran de scan seulement.
            \App\Http\Middleware\RestrictWorkshopKiosk::class,
            // Opérateur atelier seulement (workshop-only) : pages du bureau renvoyées vers /workshop.
            \App\Http\Middleware\RestrictWorkshopOnly::class,
        ],

        'api' => [
            'throttle:api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array
     */
    protected $routeMiddleware = [
        'auth'                    => \App\Http\Middleware\Authenticate::class,
        'auth.basic'              => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'cache.headers'           => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can'                     => \Illuminate\Auth\Middleware\Authorize::class,
        'guest'                   => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm'        => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed'                  => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle'                => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified'                => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        'localize'                => \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRoutes::class,
        'localizationRedirect'    => \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter::class,
        'localeSessionRedirect'   => \Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect::class,
        'localeCookieRedirect'    => \Mcamara\LaravelLocalization\Middleware\LocaleCookieRedirect::class,
        'localeViewPath'          => \Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath::class,
        'check.factory'           => \App\Http\Middleware\CheckFactory::class,
        'setup.open'              => \App\Http\Middleware\BlockOnceFactoryConfigured::class,
        'has.role'                => \App\Http\Middleware\CheckUserRole::class,
        'check.task.status'       => \App\Http\Middleware\CheckTaskStatus::class,
        'routing.access'          => \App\Http\Middleware\EnsureRoutingAccess::class,
        'customer'                => \App\Http\Middleware\EnsureCustomerIsAuthenticated::class,
        'permission'              => \Spatie\Permission\Middleware\PermissionMiddleware::class,
        'role'                    => \Spatie\Permission\Middleware\RoleMiddleware::class,
        'role_or_permission'      => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
        'integration.inbound'     => \App\Http\Middleware\VerifyIntegrationInbound::class,
        'audit.access'            => \App\Http\Middleware\LogReadAccess::class,
        'api.ability'             => \App\Http\Middleware\RequireTokenAbility::class,
        'idempotency'             => \App\Http\Middleware\EnsureIdempotency::class,
        'mcp.token'               => \App\Http\Middleware\EnsureMcpToken::class,
        'mcp.query-timeout'       => \App\Http\Middleware\LimitMcpQueryTime::class,
    ];
}
