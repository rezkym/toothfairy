<?php

use App\Enums\WhatsappDeliveryState;
use App\Models\OtpChallenge;
use App\Models\WhatsappDeliveryAttempt;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('OPS-03: kolom whatsapp_delivery_attempts persis domains/12-whatsapp-service/data.md §A. Keadaan sekarang: `whatsapp_delivery_attempts`', function () {
    $columns = collect(Schema::getColumns('whatsapp_delivery_attempts'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'otp_challenge_id' => ['bigint unsigned', true, null, false],
        'kind' => ['varchar(20)', false, 'otp', false],
        'sender' => ['varchar(40)', false, 'main', false],
        'destination_masked' => ['varchar(20)', true, null, false],
        'request_id' => ['char(36)', false, null, false],
        'attempt_number' => ['tinyint unsigned', false, null, false],
        'delivery_state' => ['varchar(30)', false, null, false],
        'error_code' => ['varchar(50)', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('OPS-03, D-828: indeks (termasuk indeks biasa created_at untuk perkiraan dan pembersihan masa simpan), unique (request_id, attempt_number) dan FK restrict persis domains/12-whatsapp-service/data.md §A. Keadaan sekarang: `whatsapp_delivery_attempts` dan 03-data-model.md §1', function () {
    $indexes = collect(Schema::getIndexes('whatsapp_delivery_attempts'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('whatsapp_delivery_attempts'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'],
        'foreign_columns' => $foreignKey['foreign_columns'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['request_id', 'attempt_number'], 'unique' => true, 'primary' => false],
        ['columns' => ['otp_challenge_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['created_at'], 'unique' => false, 'primary' => false],
    ], $indexes);
    expect($foreignKeys)->toEqual([
        ['columns' => ['otp_challenge_id'], 'foreign_table' => 'otp_challenges', 'foreign_columns' => ['id'], 'on_delete' => 'restrict'],
    ]);
});

it('03-data-model.md §1: FK WhatsappDeliveryAttempt menolak challenge yang tidak ada dan melindungi challenge', function () {
    $attributes = WhatsappDeliveryAttempt::factory()->raw();
    $attributes['otp_challenge_id'] = (int) DB::table('otp_challenges')->max('id') + 1;
    expect(fn () => WhatsappDeliveryAttempt::query()->create($attributes))->toThrow(QueryException::class);

    $attempt = WhatsappDeliveryAttempt::factory()->create();
    expect(fn () => $attempt->otpChallenge()->sole()->delete())->toThrow(QueryException::class);
    $this->assertModelExists($attempt);
});

it('OPS-03, D-196: unique (request_id, attempt_number) menolak duplikat, request_id sama boleh beda nomor percobaan', function () {
    $first = WhatsappDeliveryAttempt::factory()->create();
    $attributes = ['otp_challenge_id' => $first->otp_challenge_id, 'request_id' => $first->request_id];

    $second = WhatsappDeliveryAttempt::factory()->create([...$attributes, 'attempt_number' => 2]);
    expect($second->request_id)->toBe($first->request_id);
    expect(fn () => WhatsappDeliveryAttempt::factory()->create([...$attributes, 'attempt_number' => 2]))
        ->toThrow(QueryException::class);
});

it('OPS-03: factory valid, relasi dua arah, dan cast delivery_state', function () {
    $attempt = WhatsappDeliveryAttempt::factory()->create()->refresh();

    expect($attempt->otpChallenge()->sole())->toBeInstanceOf(OtpChallenge::class)
        ->and($attempt->request_id)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/')
        ->and($attempt->attempt_number)->toBe(1)
        ->and($attempt->delivery_state)->toBe(WhatsappDeliveryState::Queued)
        ->and($attempt->error_code)->toBeNull()
        ->and($attempt->otpChallenge->deliveryAttempts()->sole()->is($attempt))->toBeTrue();

    foreach (WhatsappDeliveryState::cases() as $state) {
        $attempt->update(['delivery_state' => $state, 'error_code' => 'sample_error']);
        expect($attempt->refresh()->delivery_state)->toBe($state)->and($attempt->error_code)->toBe('sample_error');
    }
});

it('PK-44.5: baris tanpa tantangan OTP boleh disimpan, jenis dan pengirim bawaan otp dan main', function () {
    $id = DB::table('whatsapp_delivery_attempts')->insertGetId([
        'request_id' => '0b7e3f52-6c1d-4a8e-9f21-3d5c8e7a1b40', 'attempt_number' => 1, 'delivery_state' => 'accepted_by_client',
    ]);

    $row = DB::table('whatsapp_delivery_attempts')->find($id);
    expect($row->otp_challenge_id)->toBeNull()->and($row->kind)->toBe('otp')->and($row->sender)->toBe('main')->and($row->destination_masked)->toBeNull();
});

it('PK-44.5: baris dengan tantangan OTP tetap terlindungi dan baris tanpa tantangan tidak menghalangi hapus tantangan lain', function () {
    $withChallenge = WhatsappDeliveryAttempt::factory()->create();
    WhatsappDeliveryAttempt::factory()->create(['otp_challenge_id' => null, 'kind' => 'notification', 'sender' => 'branch:3', 'destination_masked' => '0812••••7890']);

    expect(fn () => $withChallenge->otpChallenge()->sole()->delete())->toThrow(QueryException::class);
    $this->assertModelExists($withChallenge);
    expect(OtpChallenge::factory()->create()->delete())->toBeTrue();
});

it('PK-44.5: down() menolak dengan galat jelas bila ada baris tanpa otp_challenge_id dan tidak mengubah tabel', function () {
    WhatsappDeliveryAttempt::factory()->create(['otp_challenge_id' => null, 'kind' => 'notification', 'sender' => 'main', 'destination_masked' => '0812••••7890']);
    $migration = require database_path('migrations/2026_12_18_200000_extend_whatsapp_delivery_attempts_table.php');

    expect(fn () => $migration->down())->toThrow(RuntimeException::class, 'otp_challenge_id');
    expect(Schema::hasColumns('whatsapp_delivery_attempts', ['kind', 'sender', 'destination_masked']))->toBeTrue();
});
