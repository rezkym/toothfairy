<?php

namespace App\Providers;

use App\Models\Visit;
use App\Policies\MedicalFilePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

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
        $this->configureDefaults();

        RateLimiter::for('polling', function (Request $request): Limit {
            $userId = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(config('clinic.polling_requests_per_minute'))
                ->by($userId === null ? 'ip:'.$request->ip() : 'user:'.$userId);
        });

        $this->configureMedicalFiles();

        DevCommands::artisan('schedule:work', 'scheduler');
        // Antrean `otp` dibaca lebih dulu (02-trd.md §4, DL-56); nama `queue` menimpa proses bawaan framework.
        DevCommands::artisan('queue:listen --queue=otp,default --tries=1 --timeout=0', 'queue');
    }

    /**
     * Lampiran medis [D-185]: Policy untuk model paket didaftarkan eksplisit; `{media}` pada route hanya mengikat media
     * collection `medical_files` milik kunjungan, media lain 404 sebelum Policy.
     */
    protected function configureMedicalFiles(): void
    {
        Gate::policy(Media::class, MedicalFilePolicy::class);

        Route::bind('media', fn (string $id): Media => Media::query()
            ->where('collection_name', Visit::MEDICAL_FILES_COLLECTION)
            ->where('model_type', Visit::class)
            ->findOrFail($id));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        Model::preventLazyLoading(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
