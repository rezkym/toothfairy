<?php

namespace App\Http\Requests\Auth;

use App\Http\Controllers\Auth\OtpPasswordResetController;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class VerifyPasswordResetOtpRequest extends FormRequest
{
    /** Route hanya untuk tamu (middleware `guest`); tidak ada Policy untuk tamu. */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Kunci penghitung percobaan di cache (D-200, keputusan user): memuat nomor dan `requested_at` dari session sehingga
     * sama untuk nomor terdaftar atau tidak, dan permintaan OTP baru otomatis memulai hitungan baru.
     */
    public static function throttleKey(string $phone, int $requestedAt): string
    {
        return 'otp-verify|'.$phone.'|'.$requestedAt;
    }

    /** Setiap request yang sampai di sini terhitung sebagai percobaan, termasuk yang formatnya salah. */
    protected function prepareForValidation(): void
    {
        $this->countAttempt();

        $code = $this->input('code');

        if (is_string($code)) {
            $this->merge(['code' => preg_replace('/\s+/', '', $code)]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'regex:/^\d{6}$/D'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.required' => trans('otp.code_invalid'),
            'code.string' => trans('otp.code_invalid'),
            'code.regex' => trans('otp.code_invalid'),
        ];
    }

    private function countAttempt(): void
    {
        $phone = $this->session()->get(OtpPasswordResetController::SESSION_KEY.'.phone');
        $requestedAt = $this->session()->get(OtpPasswordResetController::SESSION_KEY.'.requested_at');

        if (! is_string($phone) || ! is_int($requestedAt)) {
            return;
        }

        $key = self::throttleKey($phone, $requestedAt);

        if (RateLimiter::tooManyAttempts($key, config()->integer('clinic.otp_max_attempts'))) {
            throw ValidationException::withMessages(['throttle' => trans('otp.verify_throttle')]);
        }

        RateLimiter::hit($key, config()->integer('clinic.otp_valid_minutes') * 60);
    }
}
