<?php

namespace App\Http\Resources;

use App\Support\Audit\AuditLogViewerScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Spatie\Activitylog\Models\Activity;

/**
 * Satu baris audit log untuk Superadmin dan pemegang `audit-log.view` [D-218, NFR-15, domains/10-reports-audit/spec.md §4.2].
 *
 * Whitelist per `log_name` (dan per description untuk log klinis), tolak secara bawaan: properti yang tidak terdaftar,
 * description klinis yang tidak dikenal, dan log yang tidak dikenal tidak pernah dikirim. Nilai klinis, nilai identitas
 * pasien, dan nama berkas asli tidak pernah dikirim kepada siapa pun (hanya metadata dan nama field yang berubah).
 *
 * @mixin Activity
 */
class AuditLogResource extends JsonResource
{
    /** Kunci (di kedalaman berapa pun) yang namanya memuat salah satu kata ini dibuang walau kelak ada log yang menyimpannya. */
    private const SECRET_KEY_PATTERN = '/password|otp|token|secret|hash/i';

    /** Aturan untuk log atau description yang tidak terdaftar: tolak semua properti. */
    private const DENY_ALL = ['restricted' => true, 'info' => [], 'diff' => false, 'fields' => null];

    private const RULE_DEFAULTS = ['restricted' => false, 'diff' => false, 'fields' => null];

    /**
     * `restricted`: isi disembunyikan (log klinis/pribadi); `info`: kunci tingkat atas yang boleh tampil; `diff`: before/after boleh tampil;
     * `fields`: kunci properti yang namanya (bukan nilainya) tampil sebagai field berubah. `*` = description lain di log itu.
     *
     * @var array<string, array<string, array{restricted?: bool, info: list<string>, diff?: bool, fields?: string|null}>>
     */
    private const RULES = [
        'auth' => ['*' => ['info' => ['user_id', 'result', 'method', 'verification_method', 'reason', 'branch_id']]],
        'branches' => ['*' => ['info' => ['branch_id', 'contact_phone_changed'], 'diff' => true]],
        'access' => ['*' => ['info' => ['giver_user_id', 'receiver_user_id', 'scope'], 'diff' => true]],
        'medical-edit-rights' => ['*' => ['info' => ['giver_user_id', 'receiver_user_id', 'scope'], 'diff' => true]],
        'schedules' => ['*' => ['info' => ['doctor_id', 'branch_id', 'reason', 'affected_appointment_ids'], 'diff' => true]],
        'system-settings' => [
            'update_audit_retention' => ['info' => ['key', 'log_name'], 'diff' => true],
            'update_branch_session_quota' => ['info' => ['branch_id'], 'diff' => true],
            '*' => ['info' => ['key', 'keys'], 'diff' => true],
        ],
        'tooth-conditions' => ['*' => ['info' => ['code'], 'diff' => true]],
        'treatments' => ['*' => ['info' => ['code', 'branch_id'], 'diff' => true]],
        'doctor-settings' => ['*' => ['info' => ['doctor_id'], 'diff' => true]],
        'consents' => ['*' => ['info' => ['consent_type', 'version', 'previous_version']]],
        'whatsapp' => ['*' => ['info' => ['session', 'result', 'device_unlinked', 'error_code']]],
        'reports' => ['*' => ['info' => ['filters', 'format', 'includes_treatments']]],
        'appointments' => ['*' => ['info' => ['source', 'appointment_session_id', 'method', 'cancellation_reason'], 'diff' => true]],
        'patients' => [
            'update_patient_identity' => ['restricted' => true, 'info' => ['phone_changed'], 'fields' => 'after'],
            '*' => ['info' => ['reason'], 'diff' => true],
        ],
        'medical-records' => [
            'update_patient_dentition' => ['restricted' => true, 'info' => []],
            'save_medical_record' => ['restricted' => true, 'info' => ['version', 'method', 'delegation_ids', 'giver_user_id', 'change_request_id'], 'fields' => 'new'],
            'save_follow_up' => ['restricted' => true, 'info' => ['method'], 'fields' => 'new'],
            'save_odontogram' => ['restricted' => true, 'info' => ['method', 'delegation_ids', 'giver_user_id', 'change_request_id']],
            'save_periodontal' => ['restricted' => true, 'info' => ['tooth_number', 'method', 'delegation_ids', 'giver_user_id']],
            'update_medical_record_visibility' => ['restricted' => true, 'info' => ['field', 'old', 'new', 'method', 'delegation_ids', 'giver_user_id']],
            'reject_medical_change_request' => ['restricted' => true, 'info' => ['old', 'new', 'version', 'method', 'change_request_id']],
            'conflict_medical_change_request' => ['restricted' => true, 'info' => ['old', 'new', 'version', 'method', 'change_request_id']],
            'view_cross_doctor_history' => ['restricted' => true, 'info' => ['patient_id', 'doctor_ids', 'sources']],
            'view_medical_records' => ['restricted' => true, 'info' => ['source', 'patient_id', 'visit_ids']],
            'print_visit_summary' => ['restricted' => true, 'info' => ['patient_id']],
        ],
        'medical-files' => [
            'upload_medical_file' => ['restricted' => true, 'info' => ['visit_id', 'size', 'mime_type']],
            'download_medical_file' => ['restricted' => true, 'info' => ['visit_id', 'size', 'mime_type']],
            'update_medical_file_visibility' => ['restricted' => true, 'info' => ['visit_id', 'old', 'new']],
        ],
    ];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $logLabels = trans('audit-log.logs');
        $logName = (string) $this->log_name;

        return [
            'id' => $this->id,
            'created_at' => $this->created_at?->toISOString(),
            'log_name' => $logName,
            'log_label' => $logLabels[$logName] ?? $logName,
            'description' => $this->description,
            'action_label' => trans('audit-log.actions')[$this->description] ?? $this->description,
            'causer' => $this->causer === null ? null : ['id' => $this->causer->getKey(), 'name' => $this->causer->getAttribute('name')],
            'subject' => $this->subject(),
            'detail' => $this->detail($logName, $request),
        ];
    }

    /** @return array{type_label: string, id: int}|null */
    private function subject(): ?array
    {
        if ($this->subject_type === null || $this->subject_id === null) {
            return null;
        }

        return ['type_label' => trans('audit-log.subjects')[$this->subject_type] ?? trans('audit-log.subject_other'), 'id' => (int) $this->subject_id];
    }

    /** @return array{restricted: bool, info: array<string, mixed>, before: mixed, after: mixed, changed_fields: list<string>|null} */
    private function detail(string $logName, Request $request): array
    {
        $properties = $this->properties?->toArray() ?? [];
        $rules = self::RULES[$logName] ?? [];
        $match = $rules[$this->description] ?? $rules['*'] ?? null;
        $rule = $match === null ? self::DENY_ALL : [...self::RULE_DEFAULTS, ...$match];
        $fields = $rule['fields'] !== null && is_array($properties[$rule['fields']] ?? null) ? array_keys($properties[$rule['fields']]) : null;

        $viewerBranchIds = $this->viewerBranchIds($request);
        $scoped = fn (mixed $value): mixed => $viewerBranchIds === null || ! is_array($value) ? $value : $this->limitToBranches($value, $viewerBranchIds);

        return [
            'restricted' => (bool) $rule['restricted'],
            'info' => $scoped($this->sweep(Arr::only($properties, $rule['info']))),
            'before' => $rule['diff'] ? $scoped($this->sweepArray($properties['before'] ?? null)) : null,
            'after' => $rule['diff'] ? $scoped($this->sweepArray($properties['after'] ?? null)) : null,
            'changed_fields' => $fields === null ? null : $this->sortedNames($fields),
        ];
    }

    /**
     * Cabang dalam lingkup pemirsa (Admin: cabangnya; dokter: cabang praktiknya; asisten: cabang penugasan Active) [D-244 butir 5 (6), D-250];
     * null = tidak disaring (hanya Superadmin); akun tanpa role petugas mendapat 403 dan `[]` [D-581].
     *
     * @return list<int>|null
     */
    private function viewerBranchIds(Request $request): ?array
    {
        $viewer = $request->user();
        if ($viewer === null) {
            return null;
        }
        // Satu kali per permintaan (bukan per baris); `null` dibedakan dari "belum dihitung" dengan kunci.
        if (! $request->attributes->has('audit_viewer_branch_ids')) {
            $request->attributes->set('audit_viewer_branch_ids', AuditLogViewerScope::for($viewer)->detailBranchIds());
        }

        return $request->attributes->get('audit_viewer_branch_ids');
    }

    /**
     * Daftar cabang di detail disaring ke irisan dengan cabang pemirsa: `branch_ids` (id saja) dan `branches` ({id, name}), di
     * kedalaman berapa pun, agar nama/id cabang lain tidak bocor lewat catatan multi-cabang.
     *
     * @param  array<array-key, mixed>  $values
     * @param  list<int>  $branchIds
     * @return array<array-key, mixed>
     */
    private function limitToBranches(array $values, array $branchIds): array
    {
        $limited = [];
        foreach ($values as $key => $value) {
            if ($key === 'branch_ids' && is_array($value)) {
                $limited[$key] = array_values(array_filter($value, fn ($id): bool => in_array((int) $id, $branchIds, true)));
            } elseif ($key === 'branches' && is_array($value)) {
                $limited[$key] = array_values(array_filter($value, fn ($branch): bool => is_array($branch) && in_array((int) ($branch['id'] ?? 0), $branchIds, true)));
            } else {
                $limited[$key] = is_array($value) ? $this->limitToBranches($value, $branchIds) : $value;
            }
        }

        return $limited;
    }

    /**
     * Urutan kunci JSON di MySQL tidak sama dengan urutan tulis, jadi nama field diurutkan agar hasil selalu sama.
     *
     * @param  array<array-key, mixed>  $names
     * @return list<string>
     */
    private function sortedNames(array $names): array
    {
        $names = array_map('strval', $names);
        sort($names);

        return $names;
    }

    private function sweepArray(mixed $value): mixed
    {
        return is_array($value) ? $this->sweep($value) : null;
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    private function sweep(array $values): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEY_PATTERN, $key) === 1) {
                continue;
            }
            $clean[$key] = is_array($value) ? $this->sweep($value) : $value;
        }

        return $clean;
    }
}
