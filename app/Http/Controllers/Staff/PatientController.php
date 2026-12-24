<?php

namespace App\Http\Controllers\Staff;

use App\Actions\MedicalRecords\LogSuperadminMedicalRead;
use App\Actions\Patients\LinkPatientToAccount;
use App\Actions\Patients\MovePatientToAccount;
use App\Actions\Patients\MovePatientToNewAccount;
use App\Actions\Patients\UpdatePatientIdentity;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Enums\MedicalReadSource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\LinkPatientToAccountRequest;
use App\Http\Requests\Staff\MovePatientToAccountRequest;
use App\Http\Requests\Staff\MovePatientToNewAccountRequest;
use App\Http\Requests\Staff\SearchStaffPatientsRequest;
use App\Http\Requests\Staff\ShowStaffPatientRequest;
use App\Http\Requests\Staff\UpdateStaffPatientIdentityRequest;
use App\Http\Resources\EnumOptionResource;
use App\Http\Resources\StaffFollowUpResource;
use App\Http\Resources\StaffMedicalFileResource;
use App\Http\Resources\StaffPatientListResource;
use App\Http\Resources\StaffPatientResource;
use App\Http\Resources\StaffPatientUpcomingAppointmentResource;
use App\Http\Resources\StaffVisitHistoryResource;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use App\Support\NotificationOnlyReload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    public function index(SearchStaffPatientsRequest $request): Response
    {
        $user = $request->user();
        $term = $request->term();
        $list = Patient::query()->with('accountUser')
            ->when(! $request->canSearchDirectory(), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->when($term !== null, fn (Builder $query) => $query->searchIdentity($term, $request->normalizedPhone()))
            ->when($user->mayViewClinicalRecords(), fn (Builder $query) => $query->addSelect(['patients.*', ...$this->lastClinicalVisitColumns($user)]));
        $request->listSort()->apply($list, $request->validated());
        $patients = $list->paginate($request->perPage())->withQueryString();

        $viewable = Patient::query()->whereIn('id', $patients->getCollection()->pluck('id'))->visibleToStaff($user)->pluck('id');
        foreach ($patients->items() as $patient) {
            $patient->setAttribute('can_view_detail', $viewable->contains($patient->id));
        }

        return Inertia::render('staff/patients/index', [
            'filters' => ['q' => $term],
            'can_view_clinical' => $user->mayViewClinicalRecords(),
            'patients' => StaffPatientListResource::collection($patients),
        ]);
    }

    /**
     * Subquery kunjungan terbaru pasien dalam scope baca klinis petugas (D-191 e); di luar scope atau belum ada = null.
     *
     * @return array<string, Builder<Visit>>
     */
    private function lastClinicalVisitColumns(User $user): array
    {
        $latest = fn (): Builder => Visit::query()->clinicallyViewableBy($user)->whereColumn('visits.patient_id', 'patients.id')
            ->orderByDesc('visits.started_at')->orderByDesc('visits.id')->limit(1);

        return [
            'last_visit_at' => $latest()->select('visits.started_at'),
            'last_visit_timezone' => $latest()->selectSub(Branch::query()->select('branches.timezone')->whereColumn('branches.id', 'visits.branch_id'), 'timezone'),
        ];
    }

    public function show(ShowStaffPatientRequest $request, Patient $patient, LogSuperadminMedicalRead $logSuperadminMedicalRead): Response
    {
        $component = 'staff/patients/show';
        $user = $request->user();
        $tab = $request->activeTab();
        $canViewFiles = $this->mayViewFiles($request);
        $patientVisits = fn (): Builder => Visit::query()->where('patient_id', $patient->id);
        // D-186, D-191 (d)3: lampiran hanya kunjungan yang boleh dilihat pengguna (sama dengan unduh); lintas dokter belum.
        $files = $tab === ShowStaffPatientRequest::FILES && $canViewFiles
            ? StaffMedicalFileResource::paginatedFor($patientVisits()->filesViewableBy($user), $request, $request->term(), $request->perPage()) : null;
        // D-189, D-191 (d)4: tab Kontrol = tindak lanjut kunjungan yang boleh dibaca (scope baca klinis, tanpa lintas dokter).
        $followUps = $tab === ShowStaffPatientRequest::FOLLOW_UPS
            ? StaffFollowUpResource::paginatedFor($patientVisits()->clinicallyViewableBy($user), $request, $this->mayEditFollowUps($request), $user, $request->term(), $request->perPage()) : null;

        if (! NotificationOnlyReload::matches($request, $component)) {
            if ($files !== null) {
                $logSuperadminMedicalRead->handle($user, MedicalReadSource::PatientFiles, $patient, $patient->id, $this->visitIdsOf($files, 'model_id'));
            }
            if ($followUps !== null) {
                $logSuperadminMedicalRead->handle($user, MedicalReadSource::PatientFollowUps, $patient, $patient->id, $this->visitIdsOf($followUps, 'visit_id'));
            }
        }

        // D-255: hanya tab aktif yang memuat daftarnya (berpaginasi + cari); tab lain `null`.
        return Inertia::render($component, [
            'patient' => (new StaffPatientResource($patient->load('accountUser')))->resolve($request),
            'genders' => EnumOptionResource::collection(Gender::cases())->resolve($request),
            'relationships' => EnumOptionResource::collection(FamilyRelationship::cases())->resolve($request),
            'filters' => ['q' => $request->term()],
            'files' => $files,
            'can_view_files' => $canViewFiles,
            // D-244 butir 4: tab klinis (Kunjungan, Lampiran, Kontrol) hanya bagi pengguna berhak baca klinis; Admin tidak, datanya tidak dimuat.
            'can_view_clinical' => $user->mayViewClinicalRecords(),
            // D-205: menu "Reset password" hanya bila pasien berakun dan Policy D-204 mengizinkan (tanpa membocorkan peran pemilik).
            'can_reset_password' => $patient->account_user_id !== null && Gate::allows('resetPasswordForStaff', $patient),
            // D-191 (e): tab Kunjungan = kunjungan pasien dalam scope baca klinis petugas, tanpa lintas dokter.
            'visits' => $tab === ShowStaffPatientRequest::VISITS
                ? StaffVisitHistoryResource::paginatedFor($patientVisits()->clinicallyViewableBy($user), $request, $request->term(), $request->perPage()) : null,
            'follow_ups' => $followUps,
            // D-341: Ringkasan hanya dimuat di tab Ringkasan; kunjungan terakhir hanya bagi yang berhak baca klinis (`null` untuk Admin).
            'summary' => $tab === ShowStaffPatientRequest::SUMMARY ? $this->summary($request, $patient) : null,
        ]);
    }

    /**
     * D-341: isi tab Ringkasan. Pendaftaran mendatang dibatasi praktik yang boleh dioperasikan pengguna (`appointments.manage`, D-132);
     * tiga kunjungan terakhir mengikuti scope baca klinis (sama dengan tab Kunjungan, D-191 e) dan tidak dikirim bila tanpa hak klinis.
     *
     * @return array{upcoming_appointments: list<array<string, mixed>>, recent_visits: list<array<string, mixed>>|null}
     */
    private function summary(Request $request, Patient $patient): array
    {
        $user = $request->user();

        return [
            'upcoming_appointments' => StaffPatientUpcomingAppointmentResource::listFor(
                Appointment::query()->where('patient_id', $patient->id)->operableBy($user), $request, $user,
            ),
            'recent_visits' => $user->mayViewClinicalRecords()
                ? StaffVisitHistoryResource::recentFor(Visit::query()->where('patient_id', $patient->id)->clinicallyViewableBy($user), $request) : null,
        ];
    }

    /** Hak lihat lampiran tingkat role (D-186): pembaca semua rekam medis, atau doctor/assistant + `medical-files.manage`; scope per kunjungan di query. */
    private function mayViewFiles(Request $request): bool
    {
        $user = $request->user();

        return $user->readsAllClinicalRecords()
            || (! $user->hasRole('superadmin') && ($user->hasRole('doctor') || $user->hasRole('assistant')) && $user->can('medical-files.manage'));
    }

    /**
     * ID kunjungan dari baris daftar yang benar-benar dikirim, tanpa query tambahan.
     *
     * @return list<int>
     */
    private function visitIdsOf(AnonymousResourceCollection $rows, string $column): array
    {
        return array_values($rows->collection->map(fn (JsonResource $row): int => (int) $row->resource->{$column})->all());
    }

    /** Hak ubah tindak lanjut tingkat role (D-188, padanan `VisitPolicy::updateFollowUp`): dokter + `medical-records.edit`; pemilik kunjungan diperiksa per baris. */
    private function mayEditFollowUps(Request $request): bool
    {
        $user = $request->user();

        return ! $user->hasRole('superadmin') && $user->hasRole('doctor') && $user->can('medical-records.edit');
    }

    public function update(UpdateStaffPatientIdentityRequest $request, Patient $patient, UpdatePatientIdentity $updatePatientIdentity): RedirectResponse
    {
        $patient = $updatePatientIdentity->handle($patient, $request->validated(), $request->user(), byStaff: true);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('patients.identity_updated', ['name' => $patient->name])]);

        return to_route('staff.patients.show', $patient);
    }

    public function moveAccount(MovePatientToAccountRequest $request, Patient $patient, MovePatientToAccount $movePatientToAccount): RedirectResponse
    {
        $patient = $movePatientToAccount->handle($patient, $request->targetAccount(), $request->validated('reason'), $request->relationship(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('patients.account_moved', ['name' => $patient->name, 'account' => $patient->load('accountUser')->accountUser?->name])]);

        return to_route('staff.patients.show', $patient);
    }

    public function moveToNewAccount(MovePatientToNewAccountRequest $request, Patient $patient, MovePatientToNewAccount $movePatientToNewAccount): RedirectResponse
    {
        $patient = $movePatientToNewAccount->handle($patient, $request->validated('name'), $request->validated('phone'), $request->validated('reason'), $request->relationship(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('patients.account_moved_new', ['name' => $patient->name, 'account' => $patient->load('accountUser')->accountUser?->name])]);
        Inertia::flash('temporaryAccountMessage', trans('appointments.temporary_account_message'));

        return to_route('staff.patients.show', $patient);
    }

    public function linkAccount(LinkPatientToAccountRequest $request, Patient $patient, LinkPatientToAccount $linkPatientToAccount): RedirectResponse
    {
        $patient = $linkPatientToAccount->handle($patient, $request->targetAccount(), $request->relationship(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('patients.account_linked', ['name' => $patient->name, 'account' => $patient->load('accountUser')->accountUser?->name])]);

        return to_route('staff.patients.show', $patient);
    }
}
