<?php

namespace App\Http\Controllers\Patient;

use App\Http\Controllers\Controller;
use App\Http\Requests\SearchListRequest;
use App\Http\Resources\OdontogramDetailResource;
use App\Http\Resources\PatientFollowUpResource;
use App\Http\Resources\PatientMedicalFileResource;
use App\Http\Resources\PatientVisitListResource;
use App\Http\Resources\PatientVisitResource;
use App\Models\FollowUp;
use App\Models\Patient;
use App\Models\Visit;
use App\Support\ListPagination;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VisitHistoryController extends Controller
{
    /**
     * Riwayat kunjungan seluruh anggota akun pasien, terbaru dulu (D-191 (a)), berpaginasi dan bisa dicari (D-255: nama anggota,
     * dokter, cabang); izin lewat Policy `viewAnyOwn` di route. `?patient={id}` menyaring satu anggota; id di luar akun atau bukan angka 404.
     */
    public function index(SearchListRequest $request): Response
    {
        $members = Patient::query()->where('account_user_id', $request->user()->id)->orderBy('name')->orderBy('id')->get(['id', 'name']);
        $filter = $request->query('patient');
        if ($filter !== null && (! ctype_digit((string) $filter) || ! $members->contains('id', (int) $filter))) {
            abort(404);
        }

        $pattern = $request->likePattern();
        $visits = Visit::query()->whereIn('patient_id', $filter === null ? $members->modelKeys() : [(int) $filter])
            ->when($pattern !== null, fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereHas('patient', fn (Builder $patient) => $patient->where('name', 'like', $pattern))
                ->orWhereHas('doctor', fn (Builder $doctor) => $doctor->where('display_name', 'like', $pattern))
                ->orWhereHas('branch', fn (Builder $branch) => $branch->where('name', 'like', $pattern))))
            ->with(['patient', 'doctor', 'branch'])->orderByDesc('started_at')->orderByDesc('id')
            ->paginate(ListPagination::PER_PAGE)->withQueryString();

        return Inertia::render('patient/visits/index', [
            'visits' => PatientVisitListResource::collection($visits),
            'members' => $members->map(fn (Patient $member): array => ['id' => $member->id, 'name' => $member->name])->all(),
            'filters' => ['patient' => $filter === null ? null : (int) $filter, 'q' => $request->term()],
        ]);
    }

    /** Detail satu kunjungan: catatan dan odontogram yang terlihat, lampiran terlihat, jadwal kontrol (D-191 (a)); izin Policy `viewOwn`. */
    public function show(Request $request, Visit $visit): Response
    {
        $visit->load(['patient', 'doctor', 'branch']);
        $followUpIds = FollowUp::query()->where('visit_id', $visit->id)->pluck('id');
        $visitData = (new PatientVisitResource($visit))->resolve($request);
        $odontogramDetail = $visitData['odontogram'] === null ? null : (new OdontogramDetailResource(
            $visit->load('periodontalMeasurements'),
            canUpdate: false,
        ))->resolve($request);

        return Inertia::render('patient/visits/show', [
            'visit' => $visitData,
            'odontogram_detail' => $odontogramDetail,
            'files' => PatientMedicalFileResource::listFor($visit, $request),
            // Urutan D-189 dari satu tempat (`PatientFollowUpResource::listFor`), disaring ke kunjungan ini lewat id baris.
            'follow_ups' => array_values(array_filter(
                PatientFollowUpResource::listFor($request->user(), $request),
                fn (array $row): bool => $followUpIds->contains($row['id']),
            )),
        ]);
    }
}
