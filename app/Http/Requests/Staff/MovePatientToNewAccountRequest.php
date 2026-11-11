<?php

namespace App\Http\Requests\Staff;

use App\Enums\FamilyRelationship;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Pindah pasien ke akun baru [AUTH-19, D-145]: izin sama dengan pindah akun (D-134). Nama/HP adalah identitas AKUN baru;
 * keunikan HP diperiksa Action setelah izin dan kunci pasien agar aktor tanpa hak tidak bisa menebak HP terdaftar.
 */
class MovePatientToNewAccountRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('moveAccountForStaff', $this->route('patient'));
    }

    /** @return array<string, array<int, ValidationRule|string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['required', 'string'],
            'reason' => ['required', 'string', 'max:255'],
            'relationship_to_account' => ['bail', 'required', 'string', Rule::enum(FamilyRelationship::class)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'reason.required' => trans('patients.move_reason_required'),
            'relationship_to_account.*' => trans('patients.relationship_required'),
        ];
    }

    public function relationship(): FamilyRelationship
    {
        return FamilyRelationship::from($this->validated('relationship_to_account'));
    }
}
