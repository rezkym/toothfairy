<?php

namespace App\Http\Controllers\Staff;

use App\Actions\Patients\LinkPatientToAccount;
use App\Actions\Patients\MovePatientToAccount;
use App\Actions\Patients\MovePatientToNewAccount;
use App\Actions\Patients\UpdatePatientIdentity;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Http\Controllers\Controller;
use App\Http\Requests\Staff\LinkPatientToAccountRequest;
use App\Http\Requests\Staff\MovePatientToAccountRequest;
use App\Http\Requests\Staff\MovePatientToNewAccountRequest;
use App\Http\Requests\Staff\SearchStaffPatientsRequest;
use App\Http\Requests\Staff\UpdateStaffPatientIdentityRequest;
use App\Http\Resources\EnumOptionResource;
use App\Http\Resources\StaffFollowUpResource;
use App\Http\Resources\StaffMedicalFileResource;
use App\Http\Resources\StaffPatientListResource;
use App\Http\Resources\StaffPatientResource;
use App\Http\Resources\StaffVisitHistoryResource;
use App\Models\Patient;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class PatientController extends Controller
{
    public function index(SearchStaffPatientsRequest $request): Response
    {
        $term = $request->term();
        $patients = new Collection;
        if ($term !== null && $request->canSearchDirectory()) {
            $patients = Patient::query()->with('accountUser')
                ->searchIdentity($term, $request->namePattern(), $request->normalizedPhone())
                ->orderBy('name')->orderBy('id')->limit(SearchStaffPatientsRequest::RESULT_LIMIT)->get();
        }
        $viewable = Patient::query()->whereIn('id', $patients->modelKeys())->visibleToStaff($request->user())->pluck('id');

        return Inertia::render('staff/patients/index', [
            'filters' => ['q' => $term],
            'patients' => $patients->map(fn (Patient $patient): array => (new StaffPatientListResource($patient, $viewable->contains($patient->id)))->resolve($request))->all(),
        ]);
    }

    public function show(Request $request, Patient $patient): Response
    {
        Gate::authorize('viewForStaff', $patient);
        // D-186, D-191 (d)3: lampiran hanya kunjungan yang boleh dikelola pengguna (sama dengan unduh); lintas dokter belum.
        $visits = Visit::query()->where('patient_id', $patient->id)->filesManageableBy($request->user());

        return Inertia::render('staff/patients/show', [
            'patient' => (new StaffPatientResource($patient->load('accountUser')))->resolve($request),
            'genders' => EnumOptionResource::collection(Gender::cases())->resolve($request),
            'relationships' => EnumOptionResource::collection(FamilyRelationship::cases())->resolve($request),
            'files' => StaffMedicalFileResource::listFor($visits, $request, withVisit: true),
            'can_manage_files' => $this->mayManageFiles($request),
            // D-244 butir 4: tab klinis (Kunjungan, Lampiran, Kontrol) hanya bagi pengguna berhak baca klinis; Admin tidak, datanya kosong di server.
            'can_view_clinical' => $request->user()->mayViewClinicalRecords(),
            // D-205: menu "Reset password" hanya bila pasien berakun dan Policy D-204 mengizinkan (tanpa membocorkan peran pemilik).
            'can_reset_password' => $patient->account_user_id !== null && Gate::allows('resetPasswordForStaff', $patient),
            // D-191 (e): tab Kunjungan = kunjungan pasien dalam scope baca klinis petugas, tanpa lintas dokter.
            'visits' => StaffVisitHistoryResource::listFor(Visit::query()->where('patient_id', $patient->id)->clinicallyViewableBy($request->user()), $request),
            // D-189, D-191 (d)4: tab Kontrol = tindak lanjut kunjungan yang boleh dibaca (scope baca klinis, tanpa lintas dokter).
            'follow_ups' => StaffFollowUpResource::listFor(
                Visit::query()->where('patient_id', $patient->id)->clinicallyViewableBy($request->user()),
                $request, $this->mayEditFollowUps($request), withVisit: true, ownerUser: $request->user(),
            ),
        ]);
    }

    /** Hak kelola lampiran tingkat role (D-186): doctor/assistant + `medical-files.manage`, Superadmin tidak; scope per kunjungan di query. */
    private function mayManageFiles(Request $request): bool
    {
        $user = $request->user();

        return ! $user->hasRole('superadmin') && ($user->hasRole('doctor') || $user->hasRole('assistant')) && $user->can('medical-files.manage');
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
