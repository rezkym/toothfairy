<?php

use App\Enums\WhatsappNotSentReason;
use App\Enums\WhatsappResendRejection;
use Tests\TestCase;

uses(TestCase::class);

// Kode alasan "tidak dikirim": domains/12-whatsapp-service/spec.md §4.20 dan §6, D-960, D-965 sampai D-968.

/** @return list<string> tujuh kode `reject` di berkas kontrak yang dibaca juga test layanan */
function contractRejectReasons(): array
{
    $contract = json_decode((string) file_get_contents(base_path('whatsapp-service/test/fixtures/message-check-contract.json')), true, flags: JSON_THROW_ON_ERROR);

    return array_map(fn (array $answer): string => $answer['reason'], $contract['reject']);
}

it('D-965: tujuh kode alasan sama dengan larik reject di berkas kontrak layanan', function () {
    expect(array_map(fn (WhatsappNotSentReason $reason): string => $reason->value, WhatsappNotSentReason::cases()))
        ->toEqualCanonicalizing(contractRejectReasons())
        ->and(WhatsappNotSentReason::cases())->toHaveCount(7);
});

it('D-968: hanya dua kode nomor tujuan yang selalu membunyikan lonceng', function (WhatsappNotSentReason $reason) {
    expect($reason->ringsBellAlways())->toBe(in_array($reason, [WhatsappNotSentReason::RecipientMissing, WhatsappNotSentReason::RecipientChanged], true));
})->with(fn (): array => WhatsappNotSentReason::cases());

it('D-971: values() memuat ketujuh nilai untuk penyaring hitungan gagal 24 jam', function () {
    expect(WhatsappNotSentReason::values())->toEqualCanonicalizing(contractRejectReasons());
});

it('D-966: kode alasan yang dapat dihasilkan untuk Kirim ulang punya pasangan di WhatsappResendRejection', function (WhatsappNotSentReason $reason) {
    expect(WhatsappResendRejection::tryFrom($reason->value))->not->toBeNull()
        ->and(WhatsappResendRejection::fromReason($reason)->value)->toBe($reason->value);
})->with(fn (): array => array_filter(
    WhatsappNotSentReason::cases(),
    fn (WhatsappNotSentReason $reason): bool => ! in_array($reason, [WhatsappNotSentReason::RecipientChanged, WhatsappNotSentReason::MessageUnknown], true),
));

it('D-966: Kirim ulang punya penolakan session_passed', function () {
    expect(WhatsappResendRejection::SessionPassed->value)->toBe('session_passed');
});
