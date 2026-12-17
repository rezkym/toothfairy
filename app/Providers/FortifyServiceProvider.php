<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Enums\ConsentType;
use App\Models\ConsentText;
use App\Models\User;
use App\Support\OtpResendCooldown;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(AttemptToAuthenticate::class, \App\Actions\Fortify\AttemptToAuthenticate::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);

        Fortify::authenticateThrough(function (Request $request): array {
            $request->merge(['phone' => PhoneNumber::normalize($request->string('phone')->toString())]);

            return [AttemptToAuthenticate::class, PrepareAuthenticatedSession::class];
        });

        Event::listen(Login::class, function (Login $event): void {
            $user = $event->user;
            if (! request()->routeIs('login.store') || ! $user instanceof User) {
                return;
            }

            DB::transaction(function () use ($user): void {
                $user->update(['last_login_at' => now()]);
                activity('auth')->causedBy($user)->withProperties([
                    'user_id' => $user->id,
                    'result' => 'success',
                    'method' => 'phone_password',
                ])->log('login');
            });
        });

        Event::listen(Failed::class, function (Failed $event): void {
            if (! request()->routeIs('login.store')) {
                return;
            }

            activity('auth')->causedByAnonymous()->withProperties([
                'user_id' => $event->user?->getAuthIdentifier(),
                'result' => 'failed',
                'method' => 'phone_password',
            ])->log('login');
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => Inertia::render('auth/login'));

        Fortify::registerView(function () {
            $consentText = ConsentText::query()
                ->where('consent_type', ConsentType::PrivacyNotice)
                ->where('is_active', true)
                ->firstOrFail();

            return Inertia::render('auth/register', [
                'passwordRules' => Password::defaults()->toPasswordRulesString(),
                'consentText' => $consentText->only(['title', 'body', 'version']),
            ]);
        });

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('settings-password', function (Request $request): Limit {
            return Limit::perMinute(config('clinic.settings_password_changes_per_minute'))
                ->by((string) $request->user()?->getAuthIdentifier())
                ->response(function (Request $request, array $headers): never {
                    throw ValidationException::withMessages([
                        'throttle' => trans('auth.password_change_throttle', ['seconds' => $headers['Retry-After']]),
                    ]);
                });
        });

        RateLimiter::for('temporary-password', function (Request $request): Limit {
            return Limit::perMinute(config('clinic.temporary_password_changes_per_minute'))
                ->by((string) $request->user()?->getAuthIdentifier())
                ->response(function (Request $request, array $headers): never {
                    throw ValidationException::withMessages([
                        'throttle' => trans('auth.temporary_password_throttle', ['seconds' => $headers['Retry-After']]),
                    ]);
                });
        });

        RateLimiter::for(OtpResendCooldown::LIMITER, function (Request $request): array {
            $limits = [];
            $phone = $this->normalizedPhoneOrNull($request->input('phone'));

            if ($phone !== null) {
                // Jeda kirim ulang dinilai lebih dulu agar permintaan yang ditolak jeda tidak memakai kuota per jam.
                // Lamanya jeda = tahap untuk permintaan ini bila diterima (D-654).
                $limits[] = (new Limit('', 1, OtpResendCooldown::secondsAfter(OtpResendCooldown::acceptedRequests($phone) + 1)))
                    ->by(OtpResendCooldown::cooldownKey($phone))
                    ->response($this->throttleResponse('otp.resend_throttle'));
                $limits[] = Limit::perHour(config('clinic.otp_requests_per_hour'))
                    ->by(OtpResendCooldown::hourKey($phone))
                    ->response($this->throttleResponse('otp.request_throttle'));
            }

            $limits[] = Limit::perHour(config('clinic.otp_requests_per_hour'))
                ->by('otp-ip|'.$request->ip())
                ->response($this->throttleResponse('otp.request_throttle'));

            return $limits;
        });

        RateLimiter::for('otp-verify', fn (Request $request): Limit => Limit::perMinute(config('clinic.otp_verify_attempts_per_minute'))
            ->by('otp-verify|'.$request->ip())
            ->response($this->throttleResponse('otp.verify_minute_throttle', 'minute_throttle')));

        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(config('clinic.password_reset_attempts_per_minute'))
            ->by('password-reset|'.$request->ip())
            ->response($this->throttleResponse('auth.password_reset_throttle')));

        // 5/menit per nomor + IP untuk halaman auth/reset-code [D-37]; semua request yang sampai ke limiter terhitung.
        RateLimiter::for('manual-reset-code', function (Request $request): Limit {
            $phone = $this->normalizedPhoneOrNull($request->input('phone'));

            return Limit::perMinute(config('clinic.manual_reset_code_requests_per_minute'))
                ->by('manual-reset|'.($phone ?? '').'|'.$request->ip())
                ->response($this->throttleResponse('manual-reset.throttle'));
        });

        // Batas tebakan kode undangan asisten: per akun, semua request yang sampai ke limiter terhitung [D-238 butir 1].
        RateLimiter::for('assistant-invite-accept', fn (Request $request): Limit => Limit::perMinute(config('clinic.assistant_invite_accepts_per_minute'))
            ->by('assistant-invite-accept|'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response($this->throttleResponse('assistants.accept_throttle')));

        // Mempersulit menebak data pasien lewat peringatan pasien mirip dan galat NIK; semua kiriman terhitung, termasuk yang ditolak validasi (D-660).
        RateLimiter::for('family-member-save', fn (Request $request): Limit => Limit::perMinute(config('clinic.family_member_saves_per_minute'))
            ->by('family-member-save|'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
            ->response($this->throttleResponse('patients.family_member_throttle')));

        RateLimiter::for('login', function (Request $request): Limit {
            $phone = $request->input('phone');
            $normalizedPhone = is_string($phone) ? PhoneNumber::normalize($phone) : '';
            $throttleKey = $normalizedPhone.'|'.$request->ip();

            return Limit::perMinute(config('clinic.login_attempts_per_minute'))->by($throttleKey)->response(function (Request $request, array $headers): never {
                throw ValidationException::withMessages([
                    'throttle' => trans('auth.throttle', ['seconds' => $headers['Retry-After']]),
                ]);
            });
        });
    }

    /** Nomor ternormalisasi, atau null bila bukan teks/format salah (kesalahan formatnya dilaporkan FormRequest). */
    private function normalizedPhoneOrNull(mixed $phone): ?string
    {
        if (! is_string($phone)) {
            return null;
        }

        try {
            return PhoneNumber::normalize($phone);
        } catch (ValidationException) {
            return null;
        }
    }

    /** @return Closure(Request, array<string, mixed>): never */
    private function throttleResponse(string $messageKey, string $field = 'throttle'): Closure
    {
        return function (Request $request, array $headers) use ($messageKey, $field): never {
            throw ValidationException::withMessages([
                $field => trans($messageKey, ['seconds' => $headers['Retry-After']]),
            ]);
        };
    }
}
