<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** D-218: query filter halaman audit log; izin `audit-log.view` (permission, tanpa bypass role). */
class IndexAuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('audit-log.view')->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'log_name' => ['nullable', Rule::in(array_keys(trans('audit-log.logs')))],
            'causer' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'required_with:date_to', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_with:date_from', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('audit-log.attributes');
    }
}
