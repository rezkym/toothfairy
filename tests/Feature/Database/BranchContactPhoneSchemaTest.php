<?php

use Illuminate\Support\Facades\Schema;

it('D-611: branches memuat kolom contact_phone string 30 karakter yang boleh kosong', function () {
    $column = collect(Schema::getColumns('branches'))->firstWhere('name', 'contact_phone');

    expect($column)->not->toBeNull()
        ->and($column['type'])->toBe('varchar(30)')
        ->and($column['nullable'])->toBeTrue()
        ->and($column['default'])->toBeNull();
});
