<?php

namespace App\Http\Requests\Auth;

use App\Actions\Auth\IssueManualPasswordReset;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class VerifyManualResetCodeRequest extends FormRequest
{
    /** Route hanya untuk tamu (middleware `guest`); tidak ada Policy untuk tamu. */
    public function authorize(): bool
    {
        return true;
    }

    /** Nomor dinormalisasi; kode: spasi dibuang dan huruf besar otomatis (domains/01-auth-account/backend.md §2; halaman `auth/reset-code`: domains/01-auth-account/ui.md §1). */
    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone) && $phone !== '') {
            $this->merge(['phone' => PhoneNumber::normalize($phone)]);
        }

        $code = $this->input('code');

        if (is_string($code)) {
            $this->merge(['code' => strtoupper((string) preg_replace('/\s+/', '', $code))]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string'],
            'code' => ['required', 'string', 'regex:/^['.IssueManualPasswordReset::CODE_ALPHABET.']{'.IssueManualPasswordReset::CODE_LENGTH.'}$/D'],
        ];
    }

    /** Format kode salah = pesan netral yang sama dengan kode salah. @return array<string, string> */
    public function messages(): array
    {
        return [
            'code.required' => trans('manual-reset.code_invalid'),
            'code.string' => trans('manual-reset.code_invalid'),
            'code.regex' => trans('manual-reset.code_invalid'),
        ];
    }
}
