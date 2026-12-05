<?php

namespace App\Http\Controllers\Patient;

use App\Actions\Patients\AddFamilyMember;
use App\Actions\Patients\UpdatePatientIdentity;
use App\Enums\FamilyRelationship;
use App\Enums\Gender;
use App\Http\Controllers\Controller;
use App\Http\Requests\Patient\StoreFamilyMemberRequest;
use App\Http\Requests\Patient\UpdatePatientIdentityRequest;
use App\Http\Resources\EnumOptionResource;
use App\Http\Resources\PatientResource;
use App\Models\Patient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class FamilyMemberController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Patient::class);

        return Inertia::render('patient/family-members/index', [
            'familyMembers' => PatientResource::collection(Patient::query()
                ->where('account_user_id', $request->user()->id)->orderBy('id')->get())->resolve($request),
            'familyRelationships' => EnumOptionResource::collection(collect(FamilyRelationship::cases())
                ->reject(fn (FamilyRelationship $relationship): bool => $relationship === FamilyRelationship::Self)
                ->values())->resolve($request),
            'genders' => EnumOptionResource::collection(Gender::cases())->resolve($request),
        ]);
    }

    public function store(StoreFamilyMemberRequest $request, AddFamilyMember $addFamilyMember): RedirectResponse
    {
        $patient = $addFamilyMember->handle($request->user(), $request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('patients.family_member_added', ['name' => $patient->name])]);

        return to_route('patient.family-members.index');
    }

    public function update(UpdatePatientIdentityRequest $request, Patient $patient, UpdatePatientIdentity $updatePatientIdentity): RedirectResponse
    {
        $patient = $updatePatientIdentity->handle($patient, $request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('patients.identity_updated', ['name' => $patient->name])]);

        return to_route('patient.family-members.index');
    }
}
