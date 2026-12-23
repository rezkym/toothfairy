<?php

use App\Models\SessionDelayHistory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.8, D-841: bentuk tabel `appointment_whatsapp_messages` persis domains/09-notifications/data.md §1.2 (kolom, indeks, FK) dan
| 03-data-model.md §Aturan DB umum (enum disimpan string, FK restrict, kecuali peminta yang kosong bila akunnya dihapus).
*/

it('D-841: kolom appointment_whatsapp_messages persis domains/09-notifications/data.md §1.2, tanpa kolom isi pesan dan tanpa nomor lengkap', function () {
    $columns = collect(Schema::getColumns('appointment_whatsapp_messages'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['default'], $column['auto_increment']],
    ])->all();

    expect($columns)->toEqual([
        'id' => ['bigint unsigned', false, null, true],
        'request_id' => ['char(36)', false, null, false],
        'appointment_id' => ['bigint unsigned', false, null, false],
        'type' => ['varchar(40)', false, null, false],
        'recipient_role' => ['varchar(20)', false, null, false],
        'destination_masked' => ['varchar(20)', false, null, false],
        'sender' => ['varchar(40)', true, null, false],
        'reason' => ['varchar(255)', true, null, false],
        'delay_minutes' => ['smallint unsigned', true, null, false],
        'session_delay_history_id' => ['bigint unsigned', true, null, false],
        'requested_by_user_id' => ['bigint unsigned', true, null, false],
        'appointment_status' => ['varchar(30)', false, null, false],
        'appointment_session_id' => ['bigint unsigned', false, null, false],
        'session_starts_at' => ['datetime', false, null, false],
        'session_ends_at' => ['datetime', false, null, false],
        'failure_notified_at' => ['datetime', true, null, false],
        'created_at' => ['timestamp', true, null, false],
        'updated_at' => ['timestamp', true, null, false],
    ]);
});

it('D-841: indeks (unik request_id, (appointment_id, created_at)) dan FK restrict, peminta nullOnDelete', function () {
    $indexes = collect(Schema::getIndexes('appointment_whatsapp_messages'))->map(fn (array $index): array => [
        'columns' => $index['columns'], 'unique' => $index['unique'], 'primary' => $index['primary'],
    ])->all();
    $foreignKeys = collect(Schema::getForeignKeys('appointment_whatsapp_messages'))->map(fn (array $foreignKey): array => [
        'columns' => $foreignKey['columns'], 'foreign_table' => $foreignKey['foreign_table'], 'on_delete' => $foreignKey['on_delete'],
    ])->all();

    $this->assertEqualsCanonicalizing([
        ['columns' => ['id'], 'unique' => true, 'primary' => true],
        ['columns' => ['request_id'], 'unique' => true, 'primary' => false],
        ['columns' => ['appointment_id', 'created_at'], 'unique' => false, 'primary' => false],
        ['columns' => ['appointment_session_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['requested_by_user_id'], 'unique' => false, 'primary' => false],
        ['columns' => ['session_delay_history_id', 'appointment_id'], 'unique' => false, 'primary' => false],
    ], $indexes);
    $this->assertEqualsCanonicalizing([
        ['columns' => ['appointment_id'], 'foreign_table' => 'appointments', 'on_delete' => 'restrict'],
        ['columns' => ['appointment_session_id'], 'foreign_table' => 'appointment_sessions', 'on_delete' => 'restrict'],
        ['columns' => ['requested_by_user_id'], 'foreign_table' => 'users', 'on_delete' => 'set null'],
        ['columns' => ['session_delay_history_id'], 'foreign_table' => 'session_delay_histories', 'on_delete' => 'restrict'],
    ], $foreignKeys);
});

it('D-841: request_id unik menolak baris kedua; pendaftaran yang punya kaitan tidak bisa dihapus (restrict)', function () {
    $scenario = WhatsappScenario::make();
    $link = $scenario->link();

    expect(fn () => $scenario->link(['request_id' => $link->request_id]))->toThrow(QueryException::class);
    expect(fn () => DB::table('appointments')->where('id', $scenario->appointment->id)->delete())->toThrow(QueryException::class);
});

it('D-841: akun peminta yang dihapus mengosongkan requested_by_user_id, baris kaitan tetap ada', function () {
    $scenario = WhatsappScenario::make();
    $requester = User::factory()->create();
    $link = $scenario->link(['requested_by_user_id' => $requester->id]);

    DB::table('users')->where('id', $requester->id)->delete();

    expect($link->fresh()->requested_by_user_id)->toBeNull();
});

it('D-936: menolak penghapusan riwayat jadwal mundur yang dirujuk pesan', function () {
    $scenario = WhatsappScenario::make();
    $history = SessionDelayHistory::factory()->create([
        'appointment_session_id' => $scenario->session->id,
        'actor_user_id' => $scenario->assistant->id,
        'new_minutes' => 40,
    ]);
    $scenario->link(['type' => 'session_delayed', 'delay_minutes' => 40, 'session_delay_history_id' => $history->id]);

    expect(fn () => DB::table('session_delay_histories')->where('id', $history->id)->delete())->toThrow(QueryException::class);
    $this->assertDatabaseHas('session_delay_histories', ['id' => $history->id]);
});
