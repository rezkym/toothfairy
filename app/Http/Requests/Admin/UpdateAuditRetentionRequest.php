<?php

namespace App\Http\Requests\Admin;

use App\Models\SystemSetting;
use App\Support\Audit\AuditRetention;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;

/** Satu baris per permintaan [D-603, D-826]; kelompok terkunci dan nilai di luar pilihan tetap ditolak di server. */
class UpdateAuditRetentionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('updateAuditRetention', SystemSetting::class);
    }

    protected function prepareForValidation(): void
    {
        // Pilihan dikirim sebagai teks formulir atau angka JSON; keduanya dibandingkan sebagai teks, tipe lain (true, pecahan) ditolak.
        if (is_int($this->input('retention'))) {
            $this->merge(['retention' => (string) $this->input('retention')]);
        }
    }

    /** @return array<string, array<int, string|In>> */
    public function rules(): array
    {
        return [
            'log_name' => ['bail', 'required', 'string', Rule::in(AuditRetention::ADJUSTABLE)],
            'retention' => ['bail', 'required', 'string', Rule::in([...array_map('strval', AuditRetention::YEARS), AuditRetention::FOREVER])],
            'confirm_shorten' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $retention = trans('system-settings.audit_retention.retention', ['years' => implode(', ', AuditRetention::YEARS)]);

        return [
            'log_name.required' => trans('system-settings.audit_retention.log_name'),
            'log_name.string' => trans('system-settings.audit_retention.log_name'),
            'log_name.in' => trans('system-settings.audit_retention.log_name'),
            'retention.required' => $retention,
            'retention.string' => $retention,
            'retention.in' => $retention,
            'confirm_shorten.boolean' => trans('system-settings.audit_retention.confirm_shorten'),
        ];
    }

    /** Masa simpan dalam tahun; `null` = Selamanya. */
    public function years(): ?int
    {
        $retention = $this->validated('retention');

        return $retention === AuditRetention::FOREVER ? null : (int) $retention;
    }
}
