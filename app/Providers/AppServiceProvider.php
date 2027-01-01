<?php

namespace App\Providers;

use App\Models\Admin\Factory;
use App\Models\User;
use App\Models\Planning\Task;
use App\Models\Products\Products;
use App\Models\Products\StockMove;
use App\Models\Workflow\OrderLines;
use App\Models\Workflow\Orders;
use App\Models\Times\TimesAbsence;
use App\Observers\OrderLinesObserver;
use App\Observers\OrdersObserver;
use App\Observers\ProductsObserver;
use App\Observers\StockMoveObserver;
use App\Observers\TaskObserver;
use App\Observers\TimesAbsenceObserver;
use App\Services\SelectDataService;
use App\Services\Integrations\Pdp\PdpManager;
use App\Services\Integrations\Pdp\Drivers\QontoGateway;
use App\Services\Integrations\Pdp\Drivers\SuperPdpGateway;
use Illuminate\Console\Command;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use App\Support\UiTheme;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // laravel/telescope est en require-dev : absent après `composer install --no-dev`.
        if (class_exists(\Laravel\Telescope\TelescopeApplicationServiceProvider::class)) {
            $this->app->register(TelescopeServiceProvider::class);
        }

        // Une instance par requête : les liens des « ? » (helpLinks) n'y sont calculés qu'une fois.
        $this->app->scoped(\App\Services\Guides\GuideLibrary::class);

        $this->app->singleton(SelectDataService::class, function () {
            return new SelectDataService();
        });

        // Registre des drivers PDP (facturation électronique). Pour brancher
        // une nouvelle plateforme, enregistrer son driver ici.
        $this->app->singleton(PdpManager::class, function ($app) {
            $manager = new PdpManager();
            $manager->extend('qonto', $app->make(QontoGateway::class));
            $manager->extend('superpdp', $app->make(SuperPdpGateway::class));
            return $manager;
        });

        $this->app->resolving(Command::class, function (Command $command, $app) {
            $command->setLaravel($app);
        });
    }

    public function boot(): void
    {
        Paginator::useBootstrap();

        // Jeton d'un compte suspendu refusé (401) sur toutes les routes `auth:sanctum` : API,
        // connecteur MCP, fichiers par jeton. `CheckBanned` ne couvre que le groupe web. Le
        // jeton n'est pas supprimé : il resservira à la fin de la suspension (AKAR-2027-140).
        \Laravel\Sanctum\Sanctum::authenticateAccessTokensUsing(
            fn ($token, bool $isValid) => $isValid
                && ! ($token->tokenable instanceof User && $token->tokenable->isSuspended())
        );

        Orders::observe(OrdersObserver::class);
        Products::observe(ProductsObserver::class);
        Task::observe(TaskObserver::class);
        StockMove::observe(StockMoveObserver::class);
        OrderLines::observe(OrderLinesObserver::class);
        TimesAbsence::observe(TimesAbsenceObserver::class);
        // OpenAPI (Scramble, dev seulement) : toutes les routes au jeton Bearer.
        if (class_exists(\Dedoc\Scramble\Scramble::class)) {
            // Seulement l'API au jeton : pas les routes web sous /{langue}/api/… ni les routes internes.
            \Dedoc\Scramble\Scramble::routes(fn (\Illuminate\Routing\Route $route) => in_array('auth:sanctum', $route->gatherMiddleware(), true)
                && ! str_starts_with($route->uri(), 'api/integrations'));
            \Dedoc\Scramble\Scramble::afterOpenApiGenerated(function (\Dedoc\Scramble\Support\Generator\OpenApi $openApi) {
                $openApi->secure(\Dedoc\Scramble\Support\Generator\SecurityScheme::http('bearer'));
            });
        }

        // Webhooks sortants (config('integrations.webhooks')) : rien n'est envoyé sans endpoint abonné.
        foreach ([\App\Models\Workflow\Quotes::class, Orders::class, \App\Models\Workflow\Deliverys::class, \App\Models\Workflow\Invoices::class] as $model) {
            $model::observe(\App\Observers\WebhookObserver::class);
        }
        \App\Services\SelectDataService::registerCacheInvalidation();

        if (config('branding.commercial')) {
            Config::set('mail.from.name', config('branding.app_name'));
            $this->overrideCommercialLogo();
        }

        Gate::define('viewPulse', function (User $user) {
            return $user->hasRole('Admin');
        });

        // Apparence choisie par l'utilisateur (habillage, couleur primaire),
        // appliquée avant le rendu du layout AdminLTE.
        View::composer('adminlte::page', function () {
            UiTheme::apply(auth()->user());
        });
    }

    private function overrideCommercialLogo(): void
    {
        $picture = Cache::rememberForever('branding_factory_logo', function () {
            return Factory::value('picture');
        });

        if ($picture) {
            Config::set('adminlte.logo_img', 'images/factory/' . $picture);
            Config::set('adminlte.logo_img_alt', config('branding.app_name'));
        }
    }
}
