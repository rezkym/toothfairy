<?php

use Illuminate\Support\Facades\Schema;

it('D-28: tabel notifications memakai skema database notifications Laravel', function () {
    expect(Schema::hasTable('notifications'))->toBeTrue();
    expect(Schema::hasColumns('notifications', [
        'id', 'type', 'notifiable_type', 'notifiable_id', 'data', 'read_at', 'created_at', 'updated_at',
    ]))->toBeTrue();

    $columns = collect(Schema::getColumns('notifications'))->mapWithKeys(fn (array $column): array => [
        $column['name'] => [$column['type'], $column['nullable'], $column['auto_increment']],
    ])->all();
    expect($columns)->toEqual([
        'id' => ['char(36)', false, false],
        'type' => ['varchar(255)', false, false],
        'notifiable_type' => ['varchar(255)', false, false],
        'notifiable_id' => ['bigint unsigned', false, false],
        'data' => ['text', false, false],
        'read_at' => ['timestamp', true, false],
        'created_at' => ['timestamp', true, false],
        'updated_at' => ['timestamp', true, false],
    ]);
    expect(Schema::hasIndex('notifications', ['id'], 'primary'))->toBeTrue()
        ->and(Schema::hasIndex('notifications', ['notifiable_type', 'notifiable_id']))->toBeTrue();
});
