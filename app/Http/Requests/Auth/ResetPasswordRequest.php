<?php

namespace App\Http\Requests\Auth;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ResetPasswordRequest extends FormRequest
{
    use PasswordValidationRules;

    /** Route hanya untuk tamu (middleware `guest`); kepemilikan dibuktikan token reset di session. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, Password|ValidationRule|array<mixed>|string>> */
    public function rules(): array
    {
        return [
            'password' => $this->passwordRules(),
        ];
    }
}
