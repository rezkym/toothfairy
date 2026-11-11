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
use App\Http\Resources\StaffPatientListResource;
use App\Http\Resources\StaffPatientResource;
use App\Models\Patient;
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

        return Inertia::render('staff/patients/show', [
            'patient' => (new StaffPatientResource($patient->load('accountUser')))->resolve($request),
            'genders' => EnumOptionResource::collection(Gender::cases())->resolve($request),
            'relationships' => EnumOptionResource::collection(FamilyRelationship::cases())->resolve($request),
        ]);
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
