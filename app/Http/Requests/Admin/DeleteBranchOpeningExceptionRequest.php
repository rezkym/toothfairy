<?php

namespace App\Http\Requests\Admin;

use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/** Hapus pengecualian jam buka: tanpa isian; hanya izin cabang [D-619]. */
class DeleteBranchOpeningExceptionRequest extends FormRequest
{
    public function authorize(): Response
    {
        return Gate::inspect('manageOpeningHours', $this->route('branch'));
    }

    /** @return array<string, never> */
    public function rules(): array
    {
        return [];
    }
}
