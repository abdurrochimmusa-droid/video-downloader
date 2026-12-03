<?php

namespace App\Providers;

use App\Services\YtDlpService;
use Illuminate\Support\Facades\Cache;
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
        // Bagikan versi engine ke layout agar footer konsisten di semua halaman.
        // Di-cache supaya tidak menjalankan yt-dlp pada setiap request.
        View::composer('layouts.app', function ($view) {
            $view->with('ytdlpVersion', Cache::remember(
                'ytdlp.version',
                now()->addMinutes(10),
                fn () => app(YtDlpService::class)->version()
            ));
        });
    }
}
