<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Kolom users.is_primary_superadmin (MT-T8.6-01). Harapan dari: D-220 butir (1), D-221 (a) dan (b): boolean NOT NULL default false
| setelah account_status; migration menandai Superadmin ber-id terkecil (status apa pun) hanya bila ada dan belum ada yang bertanda.
*/

function pssMigration(): Migration
{
    return require database_path('migrations/2026_11_14_090000_add_is_primary_superadmin_to_users_table.php');
}

function pssSuperadmin(string $status = 'active'): User
{
    $user = User::factory()->create(['account_status' => $status]);
    $user->assignRole('superadmin');

    return $user;
}

function pssFlagged(): array
{
    return User::query()->where('is_primary_superadmin', true)->orderBy('id')->pluck('id')->all();
}

it('D-220 (1), D-221 a: kolom is_primary_superadmin boolean NOT NULL default false tepat setelah account_status', function () {
    $columns = collect(Schema::getColumns('users'))->keyBy('name');

    expect([$columns['is_primary_superadmin']['type'], $columns['is_primary_superadmin']['nullable'], $columns['is_primary_superadmin']['default']])
        ->toBe(['tinyint(1)', false, '0'])
        ->and(array_search('is_primary_superadmin', Schema::getColumnListing('users'), true))
        ->toBe(array_search('account_status', Schema::getColumnListing('users'), true) + 1);
});

it('D-221 b: migration menandai Superadmin ber-id terkecil walau nonaktif, akun lain tidak', function () {
    User::factory()->create()->assignRole('patient');
    $first = pssSuperadmin('inactive');
    pssSuperadmin();
    expect(pssFlagged())->toBe([]);

    pssMigration()->markEarliestSuperadmin();

    expect(pssFlagged())->toBe([$first->id]);
});

it('D-221 b: migration tidak mengubah apa pun bila sudah ada akun bertanda atau tidak ada Superadmin', function () {
    pssMigration()->markEarliestSuperadmin();
    expect(pssFlagged())->toBe([]);

    pssSuperadmin();
    $marked = pssSuperadmin();
    DB::table('users')->where('id', $marked->id)->update(['is_primary_superadmin' => true]);

    pssMigration()->markEarliestSuperadmin();

    expect(pssFlagged())->toBe([$marked->id]);
});
