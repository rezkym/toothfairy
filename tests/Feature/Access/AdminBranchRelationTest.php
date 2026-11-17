<?php

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/*
| Relasi Admin–cabang tanpa model penghubung (MT-T10.1-02). Harapan dari D-244 butir 1: `User::adminBranches()`,
| `Branch::admins()` (BelongsToMany withTimestamps), `User::administersBranch()`, state `UserFactory::adminOf(...)`.
*/

it('D-244 (1): adminOf memberi role admin dan kaitan ke semua cabang yang diberikan', function () {
    $first = Branch::factory()->create();
    $second = Branch::factory()->create();
    $admin = User::factory()->adminOf($first, $second)->create();

    expect($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->adminBranches()->pluck('branches.id')->all())->toEqualCanonicalizing([$first->id, $second->id]);
    $this->assertDatabaseCount('admin_branches', 2);
});

it('D-244 (1): adminOf tanpa argumen hanya memberi role admin (Admin tanpa cabang)', function () {
    $admin = User::factory()->adminOf()->create();

    expect($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->adminBranches()->count())->toBe(0);
});

it('D-244 (1): relasi dua arah BelongsToMany dengan timestamps pivot', function () {
    $branch = Branch::factory()->create();
    $admin = User::factory()->adminOf($branch)->create();

    expect($admin->adminBranches())->toBeInstanceOf(BelongsToMany::class)
        ->and($branch->admins())->toBeInstanceOf(BelongsToMany::class)
        ->and($branch->admins()->pluck('users.id')->all())->toBe([$admin->id]);
    $pivot = $admin->adminBranches()->sole()->pivot;
    expect($pivot->admin_user_id)->toBe($admin->id)->and($pivot->branch_id)->toBe($branch->id)
        ->and($pivot->created_at)->not->toBeNull()->and($pivot->updated_at)->not->toBeNull();
});

it('D-244 (1): administersBranch menerima Branch atau id dan hanya benar untuk cabang miliknya', function () {
    $own = Branch::factory()->create();
    $other = Branch::factory()->create();
    $admin = User::factory()->adminOf($own)->create();

    expect($admin->administersBranch($own))->toBeTrue()
        ->and($admin->administersBranch($own->id))->toBeTrue()
        ->and($admin->administersBranch($other))->toBeFalse()
        ->and($admin->administersBranch($other->id))->toBeFalse();
});

it('D-244 (1): administersBranch memakai data terkini setelah refresh dan tidak mengikutkan akun lain', function () {
    $branch = Branch::factory()->create();
    $admin = User::factory()->adminOf()->create();
    $someoneElse = User::factory()->adminOf($branch)->create();

    expect($admin->administersBranch($branch))->toBeFalse();

    $admin->adminBranches()->attach($branch->id);
    $admin->refresh();

    expect($admin->administersBranch($branch))->toBeTrue()
        ->and($someoneElse->administersBranch($branch))->toBeTrue()
        ->and(User::factory()->create()->administersBranch($branch))->toBeFalse();
});
