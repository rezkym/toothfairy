<?php

use App\Http\Requests\Admin\IndexUserRequest;
use App\Http\Requests\Admin\PagedSearchListRequest;
use App\Http\Requests\PatientSearchListRequest;
use App\Http\Requests\SearchListRequest;
use App\Http\Requests\Staff\AppointmentApprovalIndexRequest;
use App\Http\Requests\Staff\MedicalChangeRequestIndexRequest;
use App\Http\Requests\Staff\SearchStaffPatientsRequest;
use App\Http\Requests\Staff\SearchWalkInAccountsRequest;
use App\Http\Requests\Staff\SearchWalkInPatientsRequest;
use App\Http\Requests\Staff\SessionIndexRequest;
use App\Http\Requests\Staff\ShowStaffPatientRequest;
use Illuminate\Support\Facades\Validator;

/**
 * T12.7c: satu keluarga kelas request `q`. Batas per kelompok halaman (D-255, keputusan 22 Nov 2026) tetap:
 * halaman admin dan operasional maksimal 100 tanpa minimal; pasien, riwayat, kontrol, dan cari pasien petugas 2–150;
 * walk-in wajib 2–150. Kata cari kosong = daftar penuh.
 */
function qErrors(string $requestClass, mixed $q): array
{
    $request = new $requestClass;

    return Validator::make(['q' => $q], ['q' => $request->rules()['q']], $request->messages())->errors()->get('q');
}

dataset('kelas q admin dan operasional (0–100)', [
    SearchListRequest::class,
    PagedSearchListRequest::class,
    IndexUserRequest::class,
    AppointmentApprovalIndexRequest::class,
    MedicalChangeRequestIndexRequest::class,
    SessionIndexRequest::class,
]);

dataset('kelas q pasien (2–150, boleh kosong)', [
    PatientSearchListRequest::class,
    SearchStaffPatientsRequest::class,
    ShowStaffPatientRequest::class,
]);

dataset('kelas q walk-in (2–150, wajib)', [
    SearchWalkInPatientsRequest::class,
    SearchWalkInAccountsRequest::class,
]);

it('D-255: admin dan operasional menerima q kosong, satu huruf, dan sampai 100 karakter', function (string $class) {
    expect(qErrors($class, null))->toBe([])
        ->and(qErrors($class, 'a'))->toBe([])
        ->and(qErrors($class, str_repeat('a', 100)))->toBe([]);
})->with('kelas q admin dan operasional (0–100)');

it('D-255: admin dan operasional menolak q lebih dari 100 karakter', function (string $class) {
    expect(qErrors($class, str_repeat('a', 101)))->not->toBe([]);
})->with('kelas q admin dan operasional (0–100)');

it('D-255: pasien menerima q kosong dan 2 sampai 150 karakter', function (string $class) {
    expect(qErrors($class, null))->toBe([])
        ->and(qErrors($class, 'ab'))->toBe([])
        ->and(qErrors($class, str_repeat('a', 150)))->toBe([]);
})->with('kelas q pasien (2–150, boleh kosong)');

it('D-255: pasien menolak q satu huruf dengan pesan "Ketik minimal 2 huruf." dan q lebih dari 150', function (string $class) {
    expect(qErrors($class, 'a'))->toBe(['Ketik minimal 2 huruf.'])
        ->and(qErrors($class, str_repeat('a', 151)))->not->toBe([]);
})->with('kelas q pasien (2–150, boleh kosong)');

it('D-128: walk-in mewajibkan q, 2 sampai 150 karakter', function (string $class) {
    expect(qErrors($class, null))->not->toBe([])
        ->and(qErrors($class, 'a'))->not->toBe([])
        ->and(qErrors($class, 'ab'))->toBe([])
        ->and(qErrors($class, str_repeat('a', 150)))->toBe([])
        ->and(qErrors($class, str_repeat('a', 151)))->not->toBe([]);
})->with('kelas q walk-in (2–150, wajib)');

it('D-255: rule page hanya ada pada keluarga admin; halaman lain tidak memvalidasi page', function () {
    expect((new PagedSearchListRequest)->rules()['page'])->toBe(['nullable', 'integer', 'min:1'])
        ->and((new IndexUserRequest)->rules()['page'])->toBe(['nullable', 'integer', 'min:1'])
        ->and((new SearchListRequest)->rules())->not->toHaveKey('page')
        ->and((new PatientSearchListRequest)->rules())->not->toHaveKey('page')
        ->and((new SessionIndexRequest)->rules())->not->toHaveKey('page');
});

it('T12.7c: batas tiap kelompok bersumber dari satu konstanta kelas dasar', function () {
    expect(SearchListRequest::MAX_LENGTH)->toBe(100)
        ->and(SearchListRequest::MIN_LENGTH)->toBe(0)
        ->and(PatientSearchListRequest::MIN_LENGTH)->toBe(2)
        ->and(PatientSearchListRequest::MAX_LENGTH)->toBe(150);
});
