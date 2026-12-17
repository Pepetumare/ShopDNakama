<?php

namespace App\Providers;

use App\Services\ShoppingCart;
use App\Support\PublicContactSettings;
use App\Support\StorefrontBranding;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(StorefrontBranding::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('components.store.header', function ($view) {
            $view->with('favoriteCount', request()->user()?->favorites()->count() ?? 0);
            $view->with('cartCount', app(ShoppingCart::class)->lines(request())->sum('quantity'));
        });

        View::composer(['components.store.footer', 'components.store.whatsapp-button'], function ($view) {
            $view->with('contactSettings', app(PublicContactSettings::class)->values());
        });

        View::composer([
            'components.store.header',
            'components.store.footer',
            'components.store.hero',
        ], function ($view) {
            $view->with('storefrontBranding', app(StorefrontBranding::class));
        });
    }
}
