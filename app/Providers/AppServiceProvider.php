<?php

namespace App\Providers;

use App\Contracts\NotificationSender;
use App\Models\BloodRequest;
use App\Models\RequestDonor;
use App\Policies\BloodRequestPolicy;
use App\Policies\RequestDonorPolicy;
use App\Services\LogNotificationSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(NotificationSender::class, LogNotificationSender::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(BloodRequest::class, BloodRequestPolicy::class);
        Gate::policy(RequestDonor::class, RequestDonorPolicy::class);

        RateLimiter::for('login', function (Request $request) {
            $identifier = Str::lower($request->string('identifier', $request->string('email')->toString())->toString());

            return Limit::perMinute(5)->by($identifier.'|'.$request->ip());
        });

        RateLimiter::for('otw', function (Request $request) {
            $key = $request->user()?->getAuthIdentifier() ?? $request->ip();

            return Limit::perMinute(10)->by($key.'|'.$request->ip());
        });
    }
}
