<?php

use App\Models\Branch;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Pemindahan sekali nama kelompok catatan audit (PK-16a): D-600 (lima aksi delegasi edit dari `access` ke `medical-edit-rights`),
| D-601 (`update_patient_dentition` dari `patients` ke `medical-records`); domains/10-reports-audit/spec.md §4.4 butir
| "dipindah satu kali, hanya nama kelompok yang diganti, tidak ada yang dihapus". Hanya `log_name` yang berubah; idempoten.
*/

const MEDICAL_EDIT_ACTIONS = [
    'grant_medical_edit_delegation', 'revoke_medical_edit_delegation', 'request_medical_edit_delegation',
    'approve_medical_edit_delegation_request', 'reject_medical_edit_delegation_request',
];

function auditGroupMigration(): Migration
{
    return require database_path('migrations/2026_12_14_100000_move_audit_log_groups_for_medical_edit_rights_and_dentition.php');
}

function oldAuditRow(string $logName, string $description): int
{
    return DB::table('activity_log')->insertGetId([
        'log_name' => $logName, 'description' => $description, 'subject_type' => 'App\Models\Visit', 'subject_id' => 7,
        'causer_type' => 'App\Models\User', 'causer_id' => 3, 'properties' => json_encode(['scope' => ['branch_id' => 1], 'secret-free' => 'ok']),
        'created_at' => '2026-01-02 03:04:05', 'updated_at' => '2026-01-02 03:04:06',
    ]);
}

it('D-600: lima aksi delegasi edit di access pindah ke medical-edit-rights; hanya log_name yang berubah', function (string $description) {
    $id = oldAuditRow('access', $description);
    $before = (array) DB::table('activity_log')->find($id);

    auditGroupMigration()->up();

    $after = (array) DB::table('activity_log')->find($id);
    expect($after['log_name'])->toBe('medical-edit-rights')
        ->and(array_diff_assoc($after, $before))->toBe(['log_name' => 'medical-edit-rights']);
})->with(MEDICAL_EDIT_ACTIONS);

it('D-600: revoke_assignment dan aksi access lain tetap di access; kelompok lain dengan nama aksi sama tidak tersentuh', function () {
    $stay = [
        oldAuditRow('access', 'revoke_assignment'), oldAuditRow('access', 'create_assistant_invite'), oldAuditRow('access', 'update_user_access'),
        oldAuditRow('schedules', 'update_session'), oldAuditRow('system-settings', 'update_system_setting'),
    ];

    auditGroupMigration()->up();

    expect(DB::table('activity_log')->whereIn('id', $stay)->orderBy('id')->pluck('log_name')->all())
        ->toBe(['access', 'access', 'access', 'schedules', 'system-settings']);
});

it('D-601: update_patient_dentition di patients pindah ke medical-records; aksi patients lain tetap', function () {
    $dentition = oldAuditRow('patients', 'update_patient_dentition');
    $stay = [oldAuditRow('patients', 'update_patient_identity'), oldAuditRow('patients', 'move_patient_to_account'), oldAuditRow('patients', 'link_patient_to_account')];

    auditGroupMigration()->up();

    expect(DB::table('activity_log')->where('id', $dentition)->value('log_name'))->toBe('medical-records')
        ->and(DB::table('activity_log')->whereIn('id', $stay)->pluck('log_name')->unique()->all())->toBe(['patients']);
});

it('D-600, D-601: tidak ada baris yang dihapus atau ditambah; baris penghubung cabang dan praktik tetap utuh', function () {
    $id = oldAuditRow('access', 'grant_medical_edit_delegation');
    oldAuditRow('patients', 'update_patient_dentition');
    DB::table('activity_log_branches')->insert(['activity_log_id' => $id, 'branch_id' => Branch::factory()->create()->id]);
    $count = DB::table('activity_log')->count();
    $links = DB::table('activity_log_branches')->get()->toArray();

    auditGroupMigration()->up();

    expect(DB::table('activity_log')->count())->toBe($count)
        ->and(DB::table('activity_log_branches')->get()->toArray() == $links)->toBeTrue();
});

it('D-600, D-601: idempoten dan aman di database tanpa catatan; dijalankan dua kali hasilnya sama', function () {
    auditGroupMigration()->up();

    $id = oldAuditRow('access', 'reject_medical_edit_delegation_request');
    $dentition = oldAuditRow('patients', 'update_patient_dentition');
    auditGroupMigration()->up();
    $once = DB::table('activity_log')->orderBy('id')->get()->toArray();
    auditGroupMigration()->up();

    expect(DB::table('activity_log')->orderBy('id')->get()->toArray() == $once)->toBeTrue()
        ->and(DB::table('activity_log')->where('id', $id)->value('log_name'))->toBe('medical-edit-rights')
        ->and(DB::table('activity_log')->where('id', $dentition)->value('log_name'))->toBe('medical-records');
});

it('D-600: down() mengembalikan nama kelompok lama berdasarkan nama aksi', function () {
    $grant = oldAuditRow('access', 'grant_medical_edit_delegation');
    $dentition = oldAuditRow('patients', 'update_patient_dentition');
    auditGroupMigration()->up();

    auditGroupMigration()->down();

    expect(DB::table('activity_log')->where('id', $grant)->value('log_name'))->toBe('access')
        ->and(DB::table('activity_log')->where('id', $dentition)->value('log_name'))->toBe('patients');
});

it('D-600: berkas migration tidak memuat perintah DELETE atau hapus tabel', function () {
    $source = file_get_contents(database_path('migrations/2026_12_14_100000_move_audit_log_groups_for_medical_edit_rights_and_dentition.php'));

    expect(strtolower($source))->not->toContain('->delete(')->not->toContain('delete from')->not->toContain('truncate')->not->toContain('drop');
});
