<?php

use App\Actions\Admin\ChangeInactiveUserPhone;
use App\Actions\Auth\ChangePhone;
use App\Actions\Auth\ChangeProfileName;
use App\Enums\AccountStatus;
use App\Enums\FamilyRelationship;
use App\Exceptions\SelfPatientLinkedMeanwhile;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * D-1066. Daftar pasien diri sendiri dibaca sebelum akun terkunci, jadi pasien dapat ditautkan atau dipindah di sela. Perubahan itu
 * disisipkan sesudah query pada tabel `patients`, apa pun bentuk query-nya, supaya pemicunya tidak bergantung pada susunan kode.
 */
dataset('jalur simpan akun', ['ganti nama', 'ganti nomor HP', 'ganti nomor HP akun nonaktif']);

beforeEach(function () {
    $this->budi = User::factory()->create(['name' => 'Budi', 'phone' => '6281200000001']);
    $this->budi->assignRole('patient');
    $this->patient = fn (array $attributes): Patient => Patient::factory()->create($attributes + ['name' => 'Budi', 'phone' => '6281200000001']);
});

/** @return array{column: string, value: string, activities: int, save: Closure(): mixed} */
function accountSave(string $path, User $account): array
{
    $phone = ['column' => 'phone', 'value' => '6281200000002', 'activities' => 1];

    return match ($path) {
        'ganti nama' => [
            'column' => 'name', 'value' => 'Budi Santoso', 'activities' => 0,
            'save' => fn () => app(ChangeProfileName::class)->handle($account, 'Budi Santoso'),
        ],
        'ganti nomor HP' => $phone + ['save' => fn () => app(ChangePhone::class)->handle($account, $phone['value'])],
        'ganti nomor HP akun nonaktif' => $phone + ['save' => function () use ($account, $phone) {
            $account->update(['account_status' => AccountStatus::Inactive]);
            app(ChangeInactiveUserPhone::class)->handle($account, $phone['value'], 'Uji', User::factory()->primarySuperadmin()->create());
        }],
    };
}

/**
 * Menjalankan `$change` sesudah query pertama pada `patients` selama `$save`. Bila diulang, juga sesudah tiap query `patients`
 * berikutnya di luar transaksi Action, yaitu bacaan daftar di awal percobaan berikutnya.
 *
 * @return int berapa kali `$change` dijalankan
 */
function changePatientsDuring(Closure $save, Closure $change, bool $isRepeated = false): int
{
    $outerLevel = DB::transactionLevel();
    $fired = 0;
    $isListening = true;
    DB::listen(function (QueryExecuted $query) use ($change, $isRepeated, $outerLevel, &$fired, &$isListening): void {
        $isWaiting = $fired === 0 || ($isRepeated && DB::transactionLevel() === $outerLevel);
        if (! $isListening || ! $isWaiting || ! str_contains($query->sql, '`patients`')) {
            return;
        }
        $isListening = false;
        $fired++;
        $change();
        $isListening = true;
    });

    try {
        $save();
    } finally {
        $isListening = false;
    }

    return $fired;
}

/** Satu percobaan simpan mengunci baris akun tepat satu kali. */
function accountLockCount(): int
{
    return collect(DB::getQueryLog())->filter(fn (array $query): bool => preg_match('/from `users` .*for update$/', $query['query']) === 1)->count();
}

it('D-1066 pasien yang ditautkan sebagai diri sendiri di sela simpanan ikut berubah sesudah satu pengulangan', function (string $path) {
    $linked = ($this->patient)([]);
    $save = accountSave($path, $this->budi);
    DB::enableQueryLog();

    $fired = changePatientsDuring($save['save'], fn () => Patient::query()->whereKey($linked->id)
        ->update(['account_user_id' => $this->budi->id, 'relationship_to_account' => FamilyRelationship::Self]));

    expect($fired)->toBe(1)
        ->and($this->budi->refresh()->getAttribute($save['column']))->toBe($save['value'])
        ->and($linked->refresh()->account_user_id)->toBe($this->budi->id)
        ->and($linked->getAttribute($save['column']))->toBe($save['value'])
        ->and(Activity::query()->where('description', 'change_phone')->count())->toBe($save['activities'])
        ->and(accountLockCount())->toBe(2);
})->with('jalur simpan akun');

it('D-1066 pasien yang terus ditautkan menghentikan simpanan sesudah dua percobaan tanpa menulis apa pun', function (string $path) {
    $candidates = [($this->patient)(['name' => 'Budi Lama']), ($this->patient)(['name' => 'Budi Kecil']), ($this->patient)(['name' => 'Budi Lain'])];
    $save = accountSave($path, $this->budi);
    $oldValue = $this->budi->getAttribute($save['column']);
    $patientValues = Patient::query()->orderBy('id')->pluck($save['column'])->all();
    $exception = null;
    DB::enableQueryLog();

    $fired = changePatientsDuring(function () use ($save, &$exception): void {
        try {
            $save['save']();
        } catch (SelfPatientLinkedMeanwhile $caught) {
            $exception = $caught;
        }
    }, function () use (&$candidates): void {
        Patient::query()->whereKey(array_shift($candidates)->id)
            ->update(['account_user_id' => $this->budi->id, 'relationship_to_account' => FamilyRelationship::Self]);
    }, isRepeated: true);

    expect($exception)->not->toBeNull("SelfPatientLinkedMeanwhile tidak dilempar; pemicu menyala {$fired} kali")
        ->and($fired)->toBe(2)
        ->and(accountLockCount())->toBe(2)
        ->and($this->budi->refresh()->getAttribute($save['column']))->toBe($oldValue)
        ->and(Patient::query()->orderBy('id')->pluck($save['column'])->all())->toBe($patientValues)
        ->and(Activity::query()->count())->toBe(0);
    foreach (['Budi', '6281200000001', '6281200000002'] as $secret) {
        expect($exception->getMessage())->not->toContain($secret);
    }
})->with('jalur simpan akun');

// Untuk dua jalur nomor HP, query `patients` pertama di kode tanpa baca-lebih-dulu adalah penulisan itu sendiri, sehingga pindahnya
// terjadi sesudah tulis: di sana kasus ini penjaga perilaku kode yang membaca daftar lebih dulu.
it('D-1066 pasien diri sendiri yang dipindah ke akun lain di sela simpanan tidak ditulis', function (string $path) {
    $moved = ($this->patient)(['account_user_id' => $this->budi->id, 'relationship_to_account' => FamilyRelationship::Self]);
    $other = User::factory()->create(['name' => 'Rina']);
    $save = accountSave($path, $this->budi);
    $oldValue = $moved->getAttribute($save['column']);
    DB::enableQueryLog();

    $fired = changePatientsDuring($save['save'], fn () => Patient::query()->whereKey($moved->id)->update(['account_user_id' => $other->id]));

    expect($fired)->toBe(1)
        ->and($this->budi->refresh()->getAttribute($save['column']))->toBe($save['value'])
        ->and($moved->refresh()->account_user_id)->toBe($other->id)
        ->and($moved->getAttribute($save['column']))->toBe($oldValue)
        ->and(Activity::query()->where('description', 'change_phone')->count())->toBe($save['activities'])
        ->and(accountLockCount())->toBe(1);
})->with('jalur simpan akun');

it('D-1066 model akun milik pemanggil memuat nilai yang tersimpan sesudah simpanan', function (string $path) {
    $save = accountSave($path, $this->budi);

    $save['save']();

    expect($this->budi->getAttribute($save['column']))->toBe($save['value']);
})->with(['ganti nama', 'ganti nomor HP']);
