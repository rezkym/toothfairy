<?php

use App\Enums\AppointmentWhatsappType;
use Tests\TestCase;

uses(TestCase::class);

// Kelompok pengganti pesan: domains/12-whatsapp-service/spec.md §4.19 dan D-937.

it('kelompok pengganti pesan memuat semua jenis, masing-masing tepat sekali (domains/12-whatsapp-service/spec.md §4.19, D-937)', function () {
    $values = array_map(
        fn (AppointmentWhatsappType $type) => $type->value,
        array_merge(...AppointmentWhatsappType::replacementGroups()),
    );

    expect($values)->toEqualCanonicalizing(array_map(
        fn (AppointmentWhatsappType $type) => $type->value,
        AppointmentWhatsappType::cases(),
    ))->and($values)->toHaveCount(count(AppointmentWhatsappType::cases()));
});

it('replacementGroup() setiap jenis memuat jenis itu (domains/12-whatsapp-service/spec.md §4.19, D-937)', function (AppointmentWhatsappType $type) {
    expect($type->replacementGroup())->toContain($type);
})->with(AppointmentWhatsappType::cases());

it('jadwal mundur sendirian di kelompoknya dan tujuh jenis lain satu kelompok (domains/12-whatsapp-service/spec.md §4.19, D-937)', function () {
    expect(AppointmentWhatsappType::SessionDelayed->replacementGroup())->toBe([AppointmentWhatsappType::SessionDelayed]);

    $others = array_values(array_filter(
        AppointmentWhatsappType::cases(),
        fn (AppointmentWhatsappType $type) => $type !== AppointmentWhatsappType::SessionDelayed,
    ));

    expect($others)->toHaveCount(7);

    foreach ($others as $type) {
        expect($type->replacementGroup())->toEqualCanonicalizing($others);
    }
});
