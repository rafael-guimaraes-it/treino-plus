<?php

namespace App\Providers;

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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Login: 5 tentativas por minuto por e-mail + IP. Freia quem tenta adivinhar senha.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));

        // IA: 20 chamadas por hora por usuário. A cota do Gemini é da conta inteira:
        // sem isso, um único usuário poderia gastá-la para todos.
        RateLimiter::for('ia', fn (Request $request) => Limit::perHour(20)
            ->by((string) ($request->user()?->id ?? $request->ip())));
    }
}
