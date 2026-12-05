<?php

namespace App\Http\Requests\Auth;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangeTemporaryPasswordRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->must_change_password;
    }

    /** @return array<string, array<int, Password|ValidationRule|array<mixed>|string>> */
    public function rules(): array
    {
        return ['password' => $this->passwordRules()];
    }
}
