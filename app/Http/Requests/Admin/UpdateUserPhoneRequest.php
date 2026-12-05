<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Ganti nomor HP akun nonaktif oleh Superadmin [D-237 butir 2, DL-20, D-248]: nomor dinormalisasi seperti pendaftaran, unik global, alasan wajib. */
class UpdateUserPhoneRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('changePhone', $this->route('user'));
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone) && $phone !== '') {
            $this->merge(['phone' => PhoneNumber::normalize($phone)]);
        }
    }

    /** @return array<string, array<int, ValidationRule|Closure|string|Rule>> */
    public function rules(): array
    {
        /** @var User $target */
        $target = $this->route('user');

        return [
            'phone' => [
                'bail', 'required', 'string',
                fn (string $attribute, mixed $value, Closure $fail) => $value === $target->phone ? $fail(trans('users.phone_unchanged')) : null,
                Rule::unique('users', 'phone')->ignore($target),
            ],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
