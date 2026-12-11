<?php

// Tanpa Storage::fake: file ini memeriksa konfigurasi disk medical yang sebenarnya [04-security-privacy.md §File, FILE-04].

it('FILE-04, 04-security-privacy.md §File: disk medical privat di storage/app/private/medical, tanpa URL, tanpa storage:link', function () {
    $disk = config('filesystems.disks.medical');

    expect($disk)->toBeArray()
        ->and($disk['driver'])->toBe('local')
        ->and($disk['root'])->toBe(storage_path('app/private/medical'))
        ->and($disk['visibility'])->toBe('private')
        ->and($disk['throw'])->toBeTrue()
        ->and($disk)->not->toHaveKey('url')
        ->and(array_key_exists('serve', $disk) ? $disk['serve'] : false)->toBeFalse();
});

it('FILE-04, 04-security-privacy.md §File: root disk medical tidak berada di public dan tidak ada tautan simbolik ke sana', function () {
    $root = (string) config('filesystems.disks.medical.root');

    expect($root)->not->toStartWith(public_path())
        ->and($root)->not->toStartWith(storage_path('app/public'));
    foreach (config('filesystems.links') as $target) {
        expect($root)->not->toStartWith((string) $target)->and((string) $target)->not->toStartWith($root);
    }
});
