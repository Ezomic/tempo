<?php

namespace App\Providers;

use App\Http\Responses\LogoutResponse;
use App\Support\Payload;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Passwordless: sign-in is via an email login code or a passkey.
        // Fortify's credential (password) login is disabled.
        Fortify::authenticateUsing(fn () => null);

        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        // Kept because Fortify's (now non-functional) login route references it.
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower(Payload::toStr($request->input('email'))).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('passkeys', function (Request $request) {
            return Limit::perMinute(10)->by(
                (Payload::toStr($request->input('credential.id')) ?: $request->session()->getId()).'|'.$request->ip(),
            );
        });

        // The per-email limit is IP-independent, so spreading requests over many
        // IPs can neither mail-bomb an address nor farm fresh codes to guess.
        RateLimiter::for('login-code', function (Request $request) {
            $email = Str::transliterate(Str::lower(Payload::toStr($request->input('email'))));

            return [
                Limit::perMinute(3)->by($email.'|'.$request->ip()),
                Limit::perHour(10)->by('email:'.$email),
            ];
        });

        RateLimiter::for('login-code-verify', function (Request $request) {
            return Limit::perMinute(10)->by($request->session()->getId().'|'.$request->ip());
        });
    }
}
