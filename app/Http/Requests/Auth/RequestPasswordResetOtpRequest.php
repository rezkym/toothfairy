<?php

namespace App\Http\Requests\Auth;

use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class RequestPasswordResetOtpRequest extends FormRequest
{
    /** Route hanya untuk tamu (middleware `guest`); tidak ada Policy untuk tamu. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone) && $phone !== '') {
            $this->merge(['phone' => PhoneNumber::normalize($phone)]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string'],
        ];
    }
}
