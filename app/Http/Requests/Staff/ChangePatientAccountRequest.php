<?php

namespace App\Http\Requests\Staff;

use App\Enums\FamilyRelationship;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Dasar pindah & tautkan akun pasien [D-134]: akun tujuan dan hubungan baru. Syarat akun/pasien diperiksa Action di dalam kunci. */
abstract class ChangePatientAccountRequest extends FormRequest
{
    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'account_user_id' => ['bail', 'required', 'integer', Rule::exists('users', 'id')],
            'relationship_to_account' => ['bail', 'required', 'string', Rule::enum(FamilyRelationship::class)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'account_user_id.*' => trans('patients.account_unavailable'),
            'relationship_to_account.*' => trans('patients.relationship_required'),
        ];
    }

    public function targetAccount(): User
    {
        return User::query()->findOrFail($this->integer('account_user_id'));
    }

    public function relationship(): FamilyRelationship
    {
        return FamilyRelationship::from($this->validated('relationship_to_account'));
    }
}
