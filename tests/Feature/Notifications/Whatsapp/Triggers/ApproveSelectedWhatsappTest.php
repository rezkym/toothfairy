<?php

use App\Enums\AppointmentStatus;
use App\Models\Appointment;
use App\Models\AppointmentWhatsappMessage;
use App\Notifications\AppointmentApproved;
use App\Support\ListPagination;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

/*
| PK-44.P, domains/09-notifications/spec.md §4.4 butir 4-5 (banyak pasien: Kirim atau tidak, pengecualian per pasien, pilihan penerima per
| anggota ber-HP), D-846, D-855; tests.md §3.2 (Pop-up banyak pasien). Contoh Rina: Budi, Ani, Joko; Joko dikecualikan, Budi "Anggota saja".
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse(TriggerData::NOW, 'UTC'));
    Queue::fake();
    Notification::fake();
    $this->scenario = WhatsappScenario::make();
    TriggerData::consent($this->scenario->assistant);
    $this->budi = TriggerData::asPending($this->scenario);
    $this->ani = TriggerData::ani($this->scenario, AppointmentStatus::PendingApproval);
    $this->joko = TriggerData::joko($this->scenario, AppointmentStatus::PendingApproval);
    $this->approveSelected = fn (array $payload) => $this->actingAs($this->scenario->assistant)->from(route('staff.approvals.index'))
        ->post(route('staff.appointments.approve-selected'), $payload);
    $this->toast = function () {
        $toast = null;
        $this->get(route('staff.approvals.index'))->assertInertia(function (Assert $page) use (&$toast): void {
            $toast = $page->toArray()['flash']['toast'] ?? null;
        });

        return $toast;
    };
});

it('D-846: contoh Rina, tiga disetujui, Joko dikecualikan, Budi "anggota saja": dua pesan DISETUJUI atas nama Rina', function () {
    ($this->approveSelected)([
        'ids' => [$this->budi->id, $this->ani->id, $this->joko->id], 'whatsapp_send' => true,
        'whatsapp_excluded_ids' => [$this->joko->id], 'whatsapp_recipients' => [(string) $this->budi->id => 'member'],
    ])->assertRedirect(route('staff.approvals.index'))->assertSessionHasNoErrors();

    foreach ([$this->budi, $this->ani, $this->joko] as $appointment) {
        expect($appointment->refresh()->status)->toBe(AppointmentStatus::Registered);
    }
    expect(TriggerData::phones())->toBe([WhatsappScenario::MEMBER_PHONE, TriggerData::ANI_PHONE]);
    $links = AppointmentWhatsappMessage::query()->orderBy('id')->get();
    expect($links->pluck('appointment_id')->sort()->values()->all())->toBe([$this->budi->id, $this->ani->id])
        ->and($links->pluck('requested_by_user_id')->unique()->all())->toBe([$this->scenario->assistant->id]);
    Notification::assertSentTo($this->scenario->account, AppointmentApproved::class);
});

it('D-846: Jangan kirim membuat nol pesan tetapi semua pendaftaran tetap disetujui', function () {
    ($this->approveSelected)(['ids' => [$this->budi->id, $this->ani->id, $this->joko->id], 'whatsapp_send' => false])->assertSessionHasNoErrors();

    expect(Appointment::query()->where('status', AppointmentStatus::Registered)->count())->toBe(3);
    Queue::assertNothingPushed();
});

it('spec §4.4: whatsapp_excluded_ids kosong mengirim ke semua; berisi semua id mengirim nol tetapi aksi berjalan', function (string $case) {
    $ids = [$this->budi->id, $this->ani->id, $this->joko->id];
    $payload = ['ids' => $ids, 'whatsapp_send' => true, 'whatsapp_recipients' => [(string) $this->budi->id => 'member_and_account']];
    $payload['whatsapp_excluded_ids'] = $case === 'kosong' ? [] : $ids;

    ($this->approveSelected)($payload)->assertSessionHasNoErrors();

    expect(Appointment::query()->where('status', AppointmentStatus::Registered)->count())->toBe(3)
        ->and(TriggerData::jobs()->count())->toBe($case === 'kosong' ? 4 : 0);
})->with(['kosong', 'semua']);

it('D-846: id dikecualikan yang bukan bagian dari ids ditolak 422 tanpa perubahan', function () {
    ($this->approveSelected)([
        'ids' => [$this->ani->id], 'whatsapp_send' => true, 'whatsapp_excluded_ids' => [$this->joko->id],
    ])->assertSessionHasErrors('whatsapp_excluded_ids.0');

    expect($this->ani->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
    Queue::assertNothingPushed();
});

it('D-846: whatsapp_send wajib, id kecuali tidak boleh berulang, dan pilihan penerima harus nilai yang dikenal', function (array $extra, string $errorKey) {
    ($this->approveSelected)(['ids' => [$this->ani->id], ...$extra])->assertSessionHasErrors($errorKey);

    expect($this->ani->refresh()->status)->toBe(AppointmentStatus::PendingApproval);
    Queue::assertNothingPushed();
})->with([
    'tanpa whatsapp_send' => [[], 'whatsapp_send'],
    'id kecuali ganda' => [['whatsapp_send' => true, 'whatsapp_excluded_ids' => [1, 1]], 'whatsapp_excluded_ids.0'],
    'pilihan penerima tidak dikenal' => [['whatsapp_send' => true, 'whatsapp_recipients' => ['1' => 'semua']], 'whatsapp_recipients.1'],
]);

it('D-855: baris anggota ber-HP tanpa pilihan dilewati dengan alasannya; baris lain tetap disetujui dan dikirimi', function () {
    ($this->approveSelected)(['ids' => [$this->budi->id, $this->ani->id], 'whatsapp_send' => true])->assertSessionHasNoErrors();

    expect($this->budi->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and($this->ani->refresh()->status)->toBe(AppointmentStatus::Registered)
        ->and(TriggerData::phones())->toBe([TriggerData::ANI_PHONE]);
    $toast = ($this->toast)();
    expect($toast['message'])->toContain('Pilih penerima pesan WhatsApp untuk Budi Santoso.');
});

it('spec §6: satu nomor yang sama untuk dua pasien berbeda tetap menghasilkan dua pesan (dedup hanya per perubahan)', function () {
    $twin = TriggerData::ani($this->scenario, AppointmentStatus::PendingApproval);

    ($this->approveSelected)(['ids' => [$this->ani->id, $twin->id], 'whatsapp_send' => true])->assertSessionHasNoErrors();

    expect(TriggerData::phones())->toBe([TriggerData::ANI_PHONE, TriggerData::ANI_PHONE]);
});

it('D-846: lintas cabang, id pendaftaran cabang lain dilewati dengan alasan netral dan tidak mendapat pesan', function () {
    $foreign = TriggerData::foreignAni();
    $foreign->forceFill(['status' => AppointmentStatus::PendingApproval, 'queue_number' => null, 'sort_order' => null])->save();

    ($this->approveSelected)(['ids' => [$this->ani->id, $foreign->id], 'whatsapp_send' => true])->assertSessionHasNoErrors();

    expect($foreign->refresh()->status)->toBe(AppointmentStatus::PendingApproval)
        ->and(TriggerData::jobs()->count())->toBe(1);
});

it('D-286: tepat 50 id lulus validasi, 51 id ditolak 422', function () {
    $ids = range($this->ani->id + 1000, $this->ani->id + 999 + ListPagination::MAX_PER_PAGE);
    ($this->approveSelected)(['ids' => $ids, 'whatsapp_send' => false])->assertSessionHasNoErrors();

    ($this->approveSelected)(['ids' => [...$ids, $ids[0] + 100], 'whatsapp_send' => false])->assertSessionHasErrors('ids');
});

it('tanpa N+1: biaya query tambahan pembuatan pesan per baris tetap sama untuk 1, 2, dan 6 pasien', function () {
    $queries = function (int $rows, bool $send): int {
        $ids = collect(range(1, $rows))->map(fn () => TriggerData::ani($this->scenario, AppointmentStatus::PendingApproval)->id)->all();
        DB::flushQueryLog();
        DB::enableQueryLog();
        ($this->approveSelected)(['ids' => $ids, 'whatsapp_send' => $send])->assertSessionHasNoErrors();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };
    $queries(1, false); // pemanasan cache izin dan Gate
    $extra = fn (int $rows): int => $queries($rows, true) - $queries($rows, false);

    [$one, $two, $six] = [$extra(1), $extra(2), $extra(6)];

    expect($two - $one)->toBeGreaterThan(0)
        ->and($six - $two)->toBe(4 * ($two - $one));
});

it('50 id sekaligus: setiap pendaftaran disetujui dan dikirimi tepat satu pesan', function () {
    $ids = collect(range(1, ListPagination::MAX_PER_PAGE))->map(fn () => TriggerData::ani($this->scenario, AppointmentStatus::PendingApproval)->id)->all();

    ($this->approveSelected)(['ids' => $ids, 'whatsapp_send' => true])->assertSessionHasNoErrors();

    expect(TriggerData::jobs()->count())->toBe(ListPagination::MAX_PER_PAGE)
        ->and(Appointment::query()->whereIn('id', $ids)->where('status', AppointmentStatus::Registered)->count())->toBe(ListPagination::MAX_PER_PAGE);
});
