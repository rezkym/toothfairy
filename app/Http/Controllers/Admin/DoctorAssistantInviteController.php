<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Assistants\CreateAssistantInvite;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreDoctorAssistantInviteRequest;
use App\Http\Resources\AssistantInviteListResource;
use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Daftar undangan asisten tertunda per dokter untuk Admin (cabangnya) dan Superadmin [D-241 butir 1, D-242 butir 5], dan pembuatan
 * undangan untuk dokter di cabangnya oleh Admin [D-628 butir 1].
 */
class DoctorAssistantInviteController extends Controller
{
    public function index(Request $request, Doctor $doctor): JsonResponse
    {
        Gate::authorize('viewAnyForDoctor', [DoctorAssistantInvite::class, $doctor]);
        $user = $request->user();

        $invites = DoctorAssistantInvite::query()->where('doctor_id', $doctor->id)->revocable()
            ->when($user->hasRole('superadmin') === false, fn ($query) => $query->whereIn('branch_id', $user->adminBranches()->select('branches.id')))
            ->with('branch')->orderBy('id')->get();

        return response()->json(
            ['invites' => AssistantInviteListResource::collection($invites)->resolve($request)],
            200, ['Cache-Control' => 'no-store'],
        );
    }

    public function store(StoreDoctorAssistantInviteRequest $request, Doctor $doctor, CreateAssistantInvite $createAssistantInvite): JsonResponse
    {
        $code = $createAssistantInvite->handle([
            'branch_id' => $request->integer('branch_id'), 'valid_days' => $request->integer('valid_days'),
        ], $request->user(), $doctor);

        return response()->json([
            'code' => $code, 'toast' => ['type' => 'success', 'message' => trans('assistants.created')],
        ], 201, ['Cache-Control' => 'no-store']);
    }
}
