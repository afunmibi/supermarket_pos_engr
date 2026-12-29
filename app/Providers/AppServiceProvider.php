<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Brand;
use App\Models\Business;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\User;
use App\Observers\AuditObserver;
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
        $this->registerRateLimiters();

        $audited = [
            Brand::class,
            Branch::class,
            Business::class,
            Category::class,
            Customer::class,
            Expense::class,
            Product::class,
            Purchase::class,
            Sale::class,
            Setting::class,
            Supplier::class,
            User::class,
        ];

        foreach ($audited as $model) {
            // AuditLog itself is never audited to avoid recursion.
            if ($model === AuditLog::class) {
                continue;
            }

            $model::observe(AuditObserver::class);
        }
    }

    /**
     * Throttle login attempts per email + IP so credentials cannot be
     * brute-forced, while leaving normal staff logins unaffected.
     */
    private function registerRateLimiters(): void
    {
        RateLimiter::for('login', function (Request $request): Limit {
            $email = (string) $request->input('email');

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
