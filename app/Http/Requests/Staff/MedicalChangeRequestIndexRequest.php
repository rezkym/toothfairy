<?php

namespace App\Http\Requests\Staff;

use App\Http\Requests\SearchListRequest;
use App\Models\MedicalChangeRequest;
use App\Models\Patient;
use App\Models\User;
use App\Support\ListSort;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MedicalChangeRequestIndexRequest extends SearchListRequest
{
    public function authorize(): bool
    {
        return Gate::authorize('viewAny', MedicalChangeRequest::class)->allowed();
    }

    /** Kolom Pasien, Pengaju, dan Waktu dapat diurutkan [D-265]; relasi lewat subquery di `orderBy` (tanpa join atau N+1). */
    public function listSort(): ListSort
    {
        return new ListSort(
            columns: [
                'patient' => function (Builder $query, string $direction): void {
                    $query->orderBy(
                        Patient::query()->select('patients.name')
                            ->join('visits', 'visits.patient_id', '=', 'patients.id')
                            ->join('medical_records', 'medical_records.visit_id', '=', 'visits.id')
                            ->whereColumn('medical_records.id', 'medical_change_requests.medical_record_id'),
                        $direction,
                    );
                },
                'requester' => function (Builder $query, string $direction): void {
                    $query->orderBy(
                        User::query()->select('users.name')->whereColumn('users.id', 'medical_change_requests.requested_by_user_id'),
                        $direction,
                    );
                },
                'created' => 'created_at',
            ],
            defaultOrder: function (Builder $query): void {
                $query->orderByDesc('created_at')->orderByDesc('id');
            },
        );
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', 'required', 'string', Rule::in(['pending', 'completed'])],
            ...parent::rules(),
            ...$this->listSort()->rules(),
        ];
    }
}
