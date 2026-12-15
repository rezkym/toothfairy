<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', User::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');

        if (is_string($phone) && $phone !== '') {
            $this->merge(['phone' => PhoneNumber::normalize($phone)]);
        }

        // Admin yang hanya memegang satu cabang aktif tidak perlu memilih [D-627].
        $branches = $this->user()?->activeAdminBranches() ?? collect();
        if ($this->user()?->isBranchScopedAdmin() === true && ! $this->filled('created_for_branch_id') && $branches->count() === 1) {
            $this->merge(['created_for_branch_id' => $branches->first()?->id]);
        }
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['bail', 'required', 'string', Rule::unique('users', 'phone')],
            // Hanya Admin cabang: cabang pembuat harus cabang aktif yang ia pegang [D-627]; id lain mendapat pesan yang sama dengan id tidak ada.
            ...($this->user()?->isBranchScopedAdmin() === true ? ['created_for_branch_id' => [
                'required', 'integer', Rule::exists('branches', 'id')->where('is_active', true)->whereIn('id', $this->user()->activeAdminBranchIds()),
            ]] : []),
        ];
    }
}
