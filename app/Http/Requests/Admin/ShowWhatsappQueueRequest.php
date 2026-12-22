<?php

namespace App\Http\Requests\Admin;

use App\Support\ListPagination;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ShowWhatsappQueueRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('view-whatsapp');

        return true;
    }

    /** @return array<string,list<string>> */
    public function rules(): array
    {
        return ['page' => ['nullable', 'integer', 'min:1'], ...ListPagination::rules()];
    }

    public function perPage(): int
    {
        return ListPagination::perPage($this->validated());
    }
}
