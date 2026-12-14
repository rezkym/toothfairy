<?php

namespace App\Actions\Admin;

use App\Models\User;
use App\Support\TemporaryPassword;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class CreateAssistant
{
    /**
     * `created_for_branch_id` hanya terisi bila pelaku Admin cabang [D-627]; ia menjadi penanda lingkup akun sampai ada penugasan
     * pertama dan dicatat di audit agar tampil di riwayat cabang itu [D-628 butir audit].
     *
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes, User $actor): User
    {
        return DB::transaction(function () use ($attributes, $actor): User {
            $user = User::query()->create([
                ...Arr::only($attributes, ['name', 'phone', 'created_for_branch_id']),
                'password' => TemporaryPassword::VALUE,
                'must_change_password' => true,
            ]);
            $user->assignRole('assistant');

            $this->recordAccountCreation($user, $actor);
            $this->recordRoleAssignment($user, $actor);

            return $user->refresh();
        });
    }

    private function recordAccountCreation(User $user, User $actor): void
    {
        activity('auth')->causedBy($actor)->performedOn($user)->withProperties([
            'user_id' => $user->id, 'result' => 'success', 'method' => 'admin_assistant',
            ...($user->created_for_branch_id === null ? [] : ['branch_id' => $user->created_for_branch_id]),
        ])->log('create_temporary_account');
    }

    private function recordRoleAssignment(User $user, User $actor): void
    {
        activity('access')->causedBy($actor)->performedOn($user)->withProperties([
            'giver_user_id' => $actor->id,
            'receiver_user_id' => $user->id,
            'scope' => ['assignment_ids' => [], ...($user->created_for_branch_id === null ? [] : ['branch_id' => $user->created_for_branch_id])],
            'before' => ['roles' => []],
            'after' => ['roles' => ['assistant']],
        ])->log('assign_role');
    }
}
