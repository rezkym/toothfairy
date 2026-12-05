<?php

use Illuminate\Support\Facades\Schema;

it('D-220 (5): activity_log punya indeks created_at (urutan terbaru, filter tanggal, pembersihan) dan indeks log_name paket', function () {
    expect(Schema::hasIndex('activity_log', ['created_at']))->toBeTrue()
        ->and(Schema::hasIndex('activity_log', 'activity_log_created_at_index'))->toBeTrue()
        ->and(Schema::hasIndex('activity_log', ['log_name']))->toBeTrue();
});
