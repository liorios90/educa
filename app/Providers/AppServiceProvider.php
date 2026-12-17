<?php

namespace App\Providers;

use App\Enums\Apariencia;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewContract;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->booting(function (): void {
            config(['debugbar.collectors.session' => true]);
        });
    }

    public function boot(): void
    {
        View::composer(['layouts.app', 'layouts.guest'], function (ViewContract $view): void {
            $guardada = auth()->user()?->apariencia;
            $recordada = Apariencia::tryFrom((string) request()->cookie('apariencia'));

            $view->with('apariencia', $guardada ?? $recordada ?? Apariencia::Sistema);
        });
    }
}
