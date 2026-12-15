<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\ChangeInactiveUserPhone;
use App\Actions\Admin\CreateAssistant;
use App\Actions\Admin\ListUsers;
use App\Actions\Admin\UpdateUserAccess;
use App\Actions\Admin\UpdateUserAccountStatus;
use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexUserRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserAccessRequest;
use App\Http\Requests\Admin\UpdateUserPhoneRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Http\Resources\AdminAccessOptionResource;
use App\Http\Resources\AdminUserResource;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(IndexUserRequest $request, ListUsers $listUsers): Response
    {
        $scoped = $request->user()?->isBranchScopedAdmin() === true;
        $users = $listUsers->handle($request->validated('q'), $request->validated('role'), $request->user(), $request->perPage());
        $roleOptions = collect(UpdateUserAccess::ROLE_LABELS)
            ->when($scoped, fn ($roles) => $roles->only(['doctor', 'assistant'])) // Admin cabang: filter hanya Dokter dan Asisten [MT-T10.4-03]
            ->map(fn (string $label, string $name): array => [
                'name' => $name, 'label' => $label, 'assignable' => in_array($name, UpdateUserAccess::ASSIGNABLE_ROLES, true),
            ])->values();

        return Inertia::render('admin/users', [
            'users' => AdminUserResource::collection($users),
            'filters' => ['q' => $request->validated('q'), 'role' => $request->validated('role')],
            // False untuk Admin cabang: tanpa sheet akses (D-242 3c, D-244 butir 2); `can_create` memuat Admin cabang untuk "Tambah asisten" [D-627].
            'can_manage_all' => ! $scoped,
            'can_create' => $request->user()?->can('create', User::class) === true,
            // Pilihan cabang asisten baru: cabang aktif yang dipegang Admin; Superadmin tidak memilih cabang [D-627].
            'assistant_branch_options' => $scoped
                ? $request->user()->activeAdminBranches()->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->all()
                : [],
            'role_options' => AdminAccessOptionResource::collection($roleOptions)->resolve($request),
            // Pilihan cabang sheet akses [D-244 butir 1]: cabang aktif, hanya bagi Superadmin (pelaku role superadmin).
            'branch_options' => $request->user()?->hasRole('superadmin')
                ? Branch::query()->where('is_active', true)->orderBy('id')->get(['id', 'name'])->map(fn (Branch $branch): array => ['id' => $branch->id, 'name' => $branch->name])->all()
                : [],
        ]);
    }

    public function store(StoreUserRequest $request, CreateAssistant $createAssistant): RedirectResponse
    {
        $user = $createAssistant->handle($request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('users.created', ['name' => $user->name])]);

        return to_route('admin.users.index');
    }

    public function updateAccess(UpdateUserAccessRequest $request, User $user, UpdateUserAccess $updateUserAccess): RedirectResponse
    {
        $updateUserAccess->handle($user, $request->validated('roles'), $request->user(), $request->validated('branch_ids') ?? []);

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('users.access_updated', ['name' => $user->name])]);

        return back(fallback: route('admin.users.index'));
    }

    public function updateStatus(UpdateUserStatusRequest $request, User $user, UpdateUserAccountStatus $updateUserAccountStatus): RedirectResponse
    {
        $status = AccountStatus::from($request->validated('account_status'));
        $updateUserAccountStatus->handle($user, $status, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans(
            $status === AccountStatus::Inactive ? 'users.deactivated' : 'users.reactivated', ['name' => $user->name],
        )]);

        return back(fallback: route('admin.users.index'));
    }

    /** Ganti nomor HP akun nonaktif oleh Superadmin [D-237 butir 2, D-248]. */
    public function updatePhone(UpdateUserPhoneRequest $request, User $user, ChangeInactiveUserPhone $changeInactiveUserPhone): RedirectResponse
    {
        $changeInactiveUserPhone->handle($user, $request->validated('phone'), $request->validated('reason'), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('users.phone_changed', ['name' => $user->name])]);

        return back(fallback: route('admin.users.index'));
    }
}
