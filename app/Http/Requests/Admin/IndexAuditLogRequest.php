<?php

namespace App\Http\Requests\Admin;

use App\Support\Audit\AuditLogViewerScope;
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
            'log_name' => ['nullable', Rule::in($this->allowedLogNames())],
            'causer' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'required_with:date_to', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'required_with:date_from', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Hanya jenis log dalam lingkup pemirsa [D-244 P7, D-250]; Superadmin dan pemegang tanpa role semua jenis.
     *
     * @return list<int|string>
     */
    public function allowedLogNames(): array
    {
        $user = $this->user();

        return ($user === null ? null : AuditLogViewerScope::for($user)->allowedLogNames()) ?? array_keys(trans('audit-log.logs'));
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return trans('audit-log.attributes');
    }
}
