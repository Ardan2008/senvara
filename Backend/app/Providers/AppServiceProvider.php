<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Facades\JWTAuth;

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
        RateLimiter::for('business', function (Request $request) {
            try {
                // Explicitly bind parsing to this request; JWTGuard may retain a prior user.
                $user = JWTAuth::setRequest($request)
                    ->parseToken()
                    ->authenticate();
            } catch (JWTException) {
                return Limit::none();
            }

            $ownerId = $user ? $user->getAuthIdentifier() : null;

            if ($ownerId === null) {
                return Limit::none();
            }

            return Limit::perMinute(60)->by('owner:'.$ownerId);
        });
    }
}
