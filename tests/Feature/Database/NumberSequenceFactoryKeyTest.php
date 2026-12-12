<?php

use App\Models\NumberSequence;

// D-547 (06-testing-konvensi.md §Factory dan data uji): kunci bawaan NumberSequenceFactory berada di wilayah nama "factory:"
// yang tidak pernah dipakai aplikasi, jadi tidak mungkin sama dengan medical_record:{tahun} atau appointment_reference:{Ymd}
// (03-data-model.md §5, tabel Kunci deret yang dipakai).

it('D-547: kunci bawaan factory memakai awalan factory: dan unik serta tidak pernah cocok kunci aplikasi', function () {
    $keys = NumberSequence::factory()->count(30)->create()->pluck('key');

    expect($keys->unique())->toHaveCount(30);
    foreach ($keys as $key) {
        expect($key)->toStartWith('factory:')
            ->and($key)->not->toStartWith('medical_record:')
            ->and($key)->not->toStartWith('appointment_reference:');
    }
});
