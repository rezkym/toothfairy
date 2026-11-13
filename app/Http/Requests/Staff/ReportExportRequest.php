<?php

namespace App\Http\Requests\Staff;

use App\Actions\Reports\ExportOperationalReport;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * D-211: ekspor memakai filter, validasi, dan pemeriksaan scope yang sama dengan halaman laporan; tambahan izin `reports.export` dan `format`.
 * Urutan galat sama dengan halaman: 403 → 422 → 404 [D-209].
 */
class ReportExportRequest extends ReportIndexRequest
{
    public function authorize(): bool
    {
        return parent::authorize() && Gate::authorize('reports.export')->allowed();
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [...parent::rules(), 'format' => ['required', Rule::in(ExportOperationalReport::FORMATS)]];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...parent::attributes(), 'format' => 'format'];
    }

    /** @return 'pdf'|'xlsx'|'csv' */
    public function exportFormat(): string
    {
        return match ($this->input('format')) {
            'xlsx' => 'xlsx',
            'csv' => 'csv',
            default => 'pdf',
        };
    }
}
