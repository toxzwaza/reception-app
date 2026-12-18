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
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/admin/dashboard';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // 受付横断連携の中継役用API（2秒ごとの取得＋ack）
        RateLimiter::for('lan-relay', function (Request $request) {
            return Limit::perMinute((int) config('lan_relay.api_per_minute', 300))->by($request->ip());
        });

        // 名刺の AI OCR（Gemini の呼び出しは有料）。受付端末ごと（IP）に1分あたり・1日あたりで絞る
        RateLimiter::for('business-card-ocr', function (Request $request) {
            return [
                Limit::perMinute((int) config('services.gemini.ocr_per_minute', 10))->by('ocr-min:' . $request->ip()),
                Limit::perDay((int) config('services.gemini.ocr_per_day', 300))->by('ocr-day:' . $request->ip()),
            ];
        });
    }
}
