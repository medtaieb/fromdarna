<?php

namespace App\Providers;

use App\Services\Sms\SmsManager;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SmsManager::class, function ($app) {
            return new SmsManager($app['config']->get('sms', []));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (request()->header('x-forwarded-proto') === 'https' || str_starts_with((string) config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        \Illuminate\Support\Facades\Blade::directive('tnd', function ($expression) {
            return "<?php echo e(\\App\\Support\\Money::tnd((int) ($expression))); ?>";
        });

        \Illuminate\Support\Facades\View::composer('layouts.site', function ($view) {
            $cartCount = 0;
            try {
                if (request()->hasSession()) {
                    $cartCount = (int) \App\Models\CartItem::where('session_id', request()->session()->getId())->sum('quantity');
                }
            } catch (\Throwable $e) {}
            $view->with('globalCartCount', $cartCount);
        });
    }
}
