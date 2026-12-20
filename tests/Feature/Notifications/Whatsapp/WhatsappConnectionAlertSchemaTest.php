<?php

declare(strict_types=1);

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// 12-whatsapp-service §4.15, D-916.
it('menyimpan paling banyak satu gangguan terbuka per sesi', function () {
    $table = 'whatsapp_connection_alerts';
    $columns = collect(Schema::getColumns($table))->keyBy('name');
    expect($columns->keys()->all())->toBe(['id', 'session_key', 'problem_since', 'alerted_at', 'recipient_ids', 'created_at', 'updated_at']);
    expect($columns['problem_since']['nullable'])->toBeFalse()->and($columns['alerted_at']['nullable'])->toBeTrue()->and($columns['recipient_ids']['nullable'])->toBeTrue();
    $row = ['session_key' => 'branch:3', 'problem_since' => '2026-12-21 03:02:00'];
    DB::table($table)->insert($row);
    expect(fn () => DB::table($table)->insert($row))->toThrow(UniqueConstraintViolationException::class);
});
