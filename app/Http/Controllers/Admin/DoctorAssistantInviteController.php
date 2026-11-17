<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InviteStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AssistantInviteListResource;
use App\Models\Doctor;
use App\Models\DoctorAssistantInvite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Daftar undangan asisten tertunda per dokter untuk Admin (cabangnya) dan Superadmin [D-241 butir 1, D-242 butir 5]. */
class DoctorAssistantInviteController extends Controller
{
    public function index(Request $request, Doctor $doctor): JsonResponse
    {
        Gate::authorize('viewAnyForDoctor', [DoctorAssistantInvite::class, $doctor]);
        $user = $request->user();

        $invites = DoctorAssistantInvite::query()->where('doctor_id', $doctor->id)
            ->where('status', InviteStatus::Pending)->where('expires_at', '>', now())
            ->whereColumn('used_count', '<', 'max_uses')
            ->when($user->hasRole('superadmin') === false, fn ($query) => $query->whereIn('branch_id', $user->adminBranches()->select('branches.id')))
            ->with('branch')->orderBy('id')->get();

        return response()->json(
            ['invites' => AssistantInviteListResource::collection($invites)->resolve($request)],
            200, ['Cache-Control' => 'no-store'],
        );
    }
}
