<?php

use App\Enums\FamilyRelationship;
use App\Enums\WhatsappRecipientChoice;
use App\Enums\WhatsappRecipientRole;
use App\Models\Patient;
use App\Models\User;
use App\Support\AppointmentWhatsappRecipients;
use Illuminate\Support\Facades\DB;

/*
| PK-44.8, domains/01-auth-account/spec.md §HP anggota dan penerima pemberitahuan (tabel penerima, D-480, D-659, D-667) dan
| domains/09-notifications/tests.md §3.2 "Penerima". Nomor, nama, dan hubungan sengaja tetap.
*/

const RCP_MEMBER = '6281234567890';
const RCP_ACCOUNT = '6281299990000';

/** @return array{0: Patient, 1: User|null} */
function recipientPatient(?string $accountPhone, ?string $relationship, ?string $patientPhone): array
{
    $account = $accountPhone === null ? null : User::factory()->create(['name' => 'Siti Aminah', 'phone' => $accountPhone]);
    $patient = Patient::factory()->create([
        'account_user_id' => $account?->id, 'name' => 'Budi Santoso', 'phone' => $patientPhone,
        'relationship_to_account' => $relationship === null ? null : FamilyRelationship::from($relationship),
    ]);

    return [$patient, $account];
}

/**
 * @param  list<array{role: string, phone: string}>  $expected
 * @return list<array{role: WhatsappRecipientRole, phone: string}>
 */
function expectedRecipients(array $expected): array
{
    return array_map(fn (array $row): array => ['role' => WhatsappRecipientRole::from($row['role']), 'phone' => $row['phone']], $expected);
}

it('01-auth-account/spec.md §HP anggota dan penerima, D-480, D-659, D-667: nomor tujuan menurut profil pasien dan jenis kiriman', function (array $case) {
    [$patient] = recipientPatient($case['account'], $case['relationship'], $case['patient']);

    $recipients = app(AppointmentWhatsappRecipients::class)->resolve(
        $patient,
        $case['choice'] === null ? null : WhatsappRecipientChoice::from($case['choice']),
        $case['automatic'],
    );

    expect($recipients)->toBe(expectedRecipients($case['expected']));
})->with([
    'pasien tanpa akun ber-HP → HP pasien' => [['account' => null, 'relationship' => null, 'patient' => RCP_MEMBER, 'choice' => null, 'automatic' => false,
        'expected' => [['role' => 'patient', 'phone' => RCP_MEMBER]]]],
    'pasien tanpa akun tanpa HP → tidak ada penerima' => [['account' => null, 'relationship' => null, 'patient' => null, 'choice' => null, 'automatic' => false,
        'expected' => []]],
    'Diri sendiri dengan HP pasien lain → hanya HP akun' => [['account' => RCP_ACCOUNT, 'relationship' => 'self', 'patient' => '6281111111111', 'choice' => null, 'automatic' => false,
        'expected' => [['role' => 'account', 'phone' => RCP_ACCOUNT]]]],
    'anggota tanpa HP → HP akun induk' => [['account' => RCP_ACCOUNT, 'relationship' => 'child', 'patient' => null, 'choice' => null, 'automatic' => false,
        'expected' => [['role' => 'account', 'phone' => RCP_ACCOUNT]]]],
    'anggota tanpa HP, kiriman otomatis → HP akun induk' => [['account' => RCP_ACCOUNT, 'relationship' => 'child', 'patient' => null, 'choice' => null, 'automatic' => true,
        'expected' => [['role' => 'account', 'phone' => RCP_ACCOUNT]]]],
    'anggota ber-HP, petugas memilih anggota saja → hanya anggota' => [['account' => RCP_ACCOUNT, 'relationship' => 'child', 'patient' => RCP_MEMBER, 'choice' => 'member', 'automatic' => false,
        'expected' => [['role' => 'patient', 'phone' => RCP_MEMBER]]]],
    'anggota ber-HP, petugas memilih anggota dan akun induk → anggota lalu akun' => [['account' => RCP_ACCOUNT, 'relationship' => 'child', 'patient' => RCP_MEMBER, 'choice' => 'member_and_account', 'automatic' => false,
        'expected' => [['role' => 'patient', 'phone' => RCP_MEMBER], ['role' => 'account', 'phone' => RCP_ACCOUNT]]]],
    'anggota ber-HP, kiriman otomatis → anggota lalu akun' => [['account' => RCP_ACCOUNT, 'relationship' => 'child', 'patient' => RCP_MEMBER, 'choice' => null, 'automatic' => true,
        'expected' => [['role' => 'patient', 'phone' => RCP_MEMBER], ['role' => 'account', 'phone' => RCP_ACCOUNT]]]],
    'anggota ber-HP, kiriman otomatis, pilihan diabaikan → anggota lalu akun' => [['account' => RCP_ACCOUNT, 'relationship' => 'child', 'patient' => RCP_MEMBER, 'choice' => 'member', 'automatic' => true,
        'expected' => [['role' => 'patient', 'phone' => RCP_MEMBER], ['role' => 'account', 'phone' => RCP_ACCOUNT]]]],
    'anggota ber-HP sama dengan HP akun (0812…) → satu kiriman' => [['account' => RCP_ACCOUNT, 'relationship' => 'child', 'patient' => '081299990000', 'choice' => 'member_and_account', 'automatic' => false,
        'expected' => [['role' => 'patient', 'phone' => RCP_ACCOUNT]]]],
    'anggota ber-HP sama dengan HP akun (+62 812-…) → satu kiriman' => [['account' => RCP_ACCOUNT, 'relationship' => 'child', 'patient' => '+62 812-9999-0000', 'choice' => null, 'automatic' => true,
        'expected' => [['role' => 'patient', 'phone' => RCP_ACCOUNT]]]],
    'HP akun induk kosong (data lama), anggota tanpa HP → tidak ada penerima' => [['account' => '', 'relationship' => 'child', 'patient' => null, 'choice' => null, 'automatic' => false,
        'expected' => []]],
    'HP akun induk kosong (data lama), anggota ber-HP otomatis → hanya anggota' => [['account' => '', 'relationship' => 'child', 'patient' => RCP_MEMBER, 'choice' => null, 'automatic' => true,
        'expected' => [['role' => 'patient', 'phone' => RCP_MEMBER]]]],
]);

it('01-auth-account/spec.md §HP anggota dan penerima: anggota ber-HP pada kiriman petugas tanpa pilihan ditolak, tanpa bawaan diam-diam', function () {
    [$patient] = recipientPatient(RCP_ACCOUNT, 'child', RCP_MEMBER);

    app(AppointmentWhatsappRecipients::class)->resolve($patient, null, false);
})->throws(InvalidArgumentException::class);

it('01-auth-account/spec.md §HP anggota dan penerima: anggota tanpa HP pada kiriman petugas tanpa pilihan tidak membutuhkan pilihan', function () {
    [$patient] = recipientPatient(RCP_ACCOUNT, 'child', null);

    expect(app(AppointmentWhatsappRecipients::class)->resolve($patient, null, false))
        ->toBe(expectedRecipients([['role' => 'account', 'phone' => RCP_ACCOUNT]]));
});

it('06-testing-konvensi.md §Bukti tanpa N+1: 20 pasien campuran memuat akun dengan satu query (preventLazyLoading aktif di test)', function () {
    $account = User::factory()->create(['phone' => RCP_ACCOUNT]);
    $rows = [];
    foreach (range(1, 20) as $number) {
        $rows[] = Patient::factory()->create([
            'account_user_id' => $number % 4 === 0 ? null : $account->id,
            'phone' => $number % 2 === 0 ? '62812000'.str_pad((string) $number, 4, '0', STR_PAD_LEFT) : null,
            'relationship_to_account' => $number % 3 === 0 ? FamilyRelationship::Self : FamilyRelationship::Child,
        ])->id;
    }

    $patients = Patient::query()->whereIn('id', $rows)->orderBy('id')->get();
    DB::enableQueryLog();
    $result = app(AppointmentWhatsappRecipients::class)->resolveMany($patients, WhatsappRecipientChoice::MemberAndAccount, false);
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($result)->toHaveCount(20)->and($queryCount)->toBe(1);
    expect($result[$rows[0]])->toBe(expectedRecipients([['role' => 'account', 'phone' => RCP_ACCOUNT]]));
    expect($result[$rows[3]])->toBe([['role' => WhatsappRecipientRole::Patient, 'phone' => '628120000004']]);
});
