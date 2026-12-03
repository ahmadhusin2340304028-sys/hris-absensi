<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Kata sandi minimal 8 karakter dengan huruf dan angka. Di produksi bisa ditambah ->uncompromised().
        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        // Deteksi N+1 saat pengembangan: hanya dicatat ke log (tidak membuat aplikasi error).
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
            Log::warning('Lazy loading terdeteksi: '.$model::class."::{$relation}");
        });

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        $byUserOrIp = fn (Request $request) => (string) ($request->user()?->id ?: $request->ip());

        // Per alamat IP; batas per email+IP sudah ada di LoginRequest.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));
        RateLimiter::for('attendance', fn (Request $request) => Limit::perMinute(30)->by($byUserOrIp($request)));
        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(20)->by($byUserOrIp($request)));
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(10)->by($byUserOrIp($request)));
    }
}
