<?php

namespace App\Providers;

use App\Services\Foundation\AcademicPeriodService;
use App\Services\Foundation\SchoolProfileService;
use App\Services\Settings\ApplicationSettingService;
use Illuminate\Support\Facades\{Event,Gate,Route,URL};
use App\Events\StudentPaymentCompleted;
use App\Events\GuardianRegistered;
use App\Listeners\SendSppPaymentReceiptEmail;
use App\Listeners\SendGuardianRegistrationEmail;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use App\Contracts\FaceRecognitionService;
use App\Contracts\Banking\{BankPaymentGateway, BankTransferGateway};
use App\Services\Banking\{DisabledBriGateway, FakeBriGateway};
use App\Services\Hrd\UnavailableFaceRecognitionService;
use App\Observers\ActivityObserver;
use App\Services\Hrd\PythonFaceRecognitionService;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SchoolProfileService::class);
        $this->app->singleton(AcademicPeriodService::class);
        $this->app->singleton(ApplicationSettingService::class);
        $bankGateway = app()->environment('testing') ? FakeBriGateway::class : DisabledBriGateway::class;
        $this->app->bind(BankPaymentGateway::class, $bankGateway);
        $this->app->bind(BankTransferGateway::class, $bankGateway);
        $this->app->bind(FaceRecognitionService::class, config('face-recognition.driver') === 'python' ? PythonFaceRecognitionService::class : UnavailableFaceRecognitionService::class);
    }

    public function boot(): void
    {
        if (app()->isProduction()) {
            URL::forceScheme('https');
        }

        foreach (['rfid-attendance' => 60, 'rfid-device' => 120] as $name => $limit) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute($limit)
                ->by((string) $request->attributes->get('rfid_device')->id));
        }

        if (! $this->app->routesAreCached()) {
            Route::middleware('api')->group(base_path('routes/bri_snap.php'));
        }

        Activity::observe(ActivityObserver::class);
        Event::listen(StudentPaymentCompleted::class, SendSppPaymentReceiptEmail::class);
        Event::listen(GuardianRegistered::class, SendGuardianRegistrationEmail::class);
        $settings = app(ApplicationSettingService::class);
        date_default_timezone_set((string) $settings->get('timezone', config('app.timezone')));
        config(['app.timezone' => $settings->get('timezone', config('app.timezone'))]);
        Gate::before(fn ($user, string $ability): ?bool => $user->hasRole('super-admin') ? true : null);
        View::composer('*', function ($view): void {
            $view->with('schoolProfile', app(SchoolProfileService::class)->current());
            $view->with('activeAcademicPeriod', app(AcademicPeriodService::class)->current());
            $view->with('applicationSettings', app(ApplicationSettingService::class));
        });
    }
}