<?php

namespace App\Providers;

use App\Services\ProductContent;
use App\Services\ProductPhotography;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ProductContent::class);
        $this->app->scoped(ProductPhotography::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('submissions', fn (Request $request) => Limit::perMinutes(15, 5)
            ->by(hash('sha256', (string) $request->ip()))
            ->response(fn (Request $request, array $headers) => response()->view('public.rate-limit', [], 429, $headers)));
    }
}
