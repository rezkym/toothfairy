<?php

namespace App\Providers;

use App\Models\User;
use App\Models\Visit;
use App\Policies\AuditLogPolicy;
use App\Policies\MedicalFilePolicy;
use App\Policies\WhatsappConnectionPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Access\Gate as GateContract;
use Illuminate\Contracts\Auth\Authenticatable;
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
        $this->configureAdminWithoutBranchGate();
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

        RateLimiter::for('whatsapp-recipient-preview', function (Request $request): Limit {
            return Limit::perMinute(config('clinic.whatsapp_recipient_previews_per_minute'))->by('user:'.$request->user()?->getAuthIdentifier());
        });

        $this->configureMedicalFiles();

        // Halaman WhatsApp tidak punya model, jadi gerbangnya ability bernama [D-583].
        // Hak per nomor WhatsApp: lihat halaman, nomor utama, dan nomor satu cabang [D-880].
        Gate::define('view-whatsapp', [WhatsappConnectionPolicy::class, 'view']);
        Gate::define('manage-whatsapp-main', [WhatsappConnectionPolicy::class, 'manageMain']);
        Gate::define('manage-whatsapp-branch', [WhatsappConnectionPolicy::class, 'manageBranch']);
        // Halaman audit log juga tanpa model: ability bernama [D-584].
        Gate::define('view-audit-log', [AuditLogPolicy::class, 'view']);

        DevCommands::artisan('schedule:work', 'scheduler');
        // Hanya antrean `default` (02-architecture.md §Queue, D-570). Nama `queue` menimpa proses bawaan framework.
        DevCommands::artisan('queue:listen --queue=default --tries=1 --timeout=0', 'queue');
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
     * Admin tanpa cabang ditutup terpusat [D-244 butir 3, ACCESS-09]: semua kemampuan ditolak. Tidak pernah mengembalikan `true`;
     * selain itu `null` agar pemeriksaan izin dan Policy berjalan seperti biasa. Didaftarkan di `register()` (callback saat Gate
     * dibuat) agar berjalan SEBELUM `before` milik Spatie Permission (didaftarkan di `boot()` paket), yang mengembalikan `true`
     * untuk pemegang izin dan mengakhiri evaluasi.
     */
    protected function configureAdminWithoutBranchGate(): void
    {
        $this->callAfterResolving(GateContract::class, fn (GateContract $gate) => $gate->before(
            fn (?Authenticatable $user): ?bool => $user instanceof User && $user->isAdminWithoutBranch() ? false : null,
        ));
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

        // D-395: minimal 8 karakter tanpa syarat tambahan di semua mode (04-security-privacy.md §Auth, baris "Aturan sandi").
        Password::defaults(Password::min(8));
    }
}
