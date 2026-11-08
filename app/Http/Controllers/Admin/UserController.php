<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\CreateAssistant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $users = User::query()->with(['roles' => fn ($query) => $query->orderBy('name')])->orderBy('id')->get();

        return Inertia::render('admin/users', [
            'users' => AdminUserResource::collection($users)->resolve($request),
        ]);
    }

    public function store(StoreUserRequest $request, CreateAssistant $createAssistant): RedirectResponse
    {
        $user = $createAssistant->handle($request->validated(), $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => trans('users.created', ['name' => $user->name])]);

        return to_route('admin.users.index');
    }
}
