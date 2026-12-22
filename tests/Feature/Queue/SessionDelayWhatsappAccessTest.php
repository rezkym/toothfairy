<?php

use App\Enums\AssignmentStatus;
use App\Enums\SessionDelayAction;
use App\Models\AppointmentWhatsappMessage;
use App\Models\Branch;
use App\Models\DoctorAssistantAssignment;
use App\Models\DoctorBranch;
use App\Models\SessionDelayHistory;
use App\Models\User;
use App\Support\ListPagination;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;
use Tests\Feature\Notifications\Whatsapp\Triggers\TriggerData;
use Tests\Feature\Notifications\Whatsapp\WhatsappScenario;

// 02-access-organization/spec §4.3, 03-schedule-sessions/backend §4
beforeEach(function () {
    Queue::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-28 02:10', 'UTC'));
    $s = $this->s = WhatsappScenario::make();
    $s->branch->update(['timezone' => 'Asia/Jakarta']);
    $s->session->update(['starts_at' => '2026-12-28 02:00', 'ends_at' => '2026-12-28 05:00']);
    $this->admin = User::factory()->adminOf($s->branch)->withCurrentConsent()->create();
    $this->other = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    DoctorBranch::factory()->create(['doctor_id' => $s->doctor->id, 'branch_id' => $this->other->id]);
    $this->actingAs($this->admin)->put(route('staff.queue.delay.update', $s->session), ['minutes' => 40, 'reason' => 'doctor_late'])->assertSessionHasNoErrors();
    $this->id = $s->session->delayHistories()->sole()->id;
    $this->sendTicket = fn ($ids) => $this->postJson(route('staff.queue.delay.whatsapp', $s->session), ['history_ids' => $ids]);
    $this->unchanged = function () use ($s) {
        expect(AppointmentWhatsappMessage::count())->toBe(0)->and($s->session->refresh()->delay_minutes)->toBe(40);
        Queue::assertNothingPushed();
    };
});

it('menolak akses tanpa membocorkan data', function (string $role, int $code) {
    $s = $this->s;
    $actor = match ($role) {
        'pasien' => User::factory()->patientWithSelfProfile()->withCurrentConsent()->create(),
        'dokter' => User::factory()->doctor()->withCurrentConsent()->create(),
        'admin kosong' => User::factory()->adminOf()->withCurrentConsent()->create(),
        'admin lain' => User::factory()->adminOf($this->other)->withCurrentConsent()->create(),
        'asisten lain' => User::factory()->assistantOf($s->doctor, $this->other)->withCurrentConsent()->create(),
        'admin nonaktif' => $this->admin,
        'pemilik nonaktif' => TriggerData::consent($s->doctor->user->assignRole('doctor')),
        default => TriggerData::consent($s->assistant),
    };
    if ($role === 'dokter') {
        Role::findByName('doctor')->revokePermissionTo('queue.manage');
    }
    if (str_starts_with($role, 'dicabut')) {
        DoctorAssistantAssignment::where('assistant_user_id', $actor->id)->update(['status' => AssignmentStatus::Revoked]);
    }
    if ($role === 'dicabut') {
        DoctorAssistantAssignment::factory()->create([
            'doctor_id' => $s->doctor->id, 'assistant_user_id' => $actor->id, 'branch_id' => $this->other->id,
            'status' => AssignmentStatus::Active, 'configured_at' => now(),
        ]);
    }
    if (str_ends_with($role, 'nonaktif')) {
        $s->doctor->update(['is_active' => false]);
    }
    $this->actingAs($actor);
    ($this->sendTicket)([$this->id])->assertStatus($code)->assertDontSee('Budi Santoso');
    ($this->unchanged)();
})->with([['pasien', 403], ['dokter', 403], ['admin kosong', 403], ['admin lain', 404], ['asisten lain', 404], ['dicabut', 404], ['dicabut seluruhnya', 403], ['admin nonaktif', 404], ['pemilik nonaktif', 404], ['asisten nonaktif', 404]]);

it('mengizinkan Superadmin untuk dokter nonaktif', function () {
    $this->s->doctor->update(['is_active' => false]);
    $this->actingAs(User::factory()->primarySuperadmin()->withCurrentConsent()->create());
    ($this->sendTicket)([$this->id])->assertRedirect();
    expect(AppointmentWhatsappMessage::count())->toBe(2);
});

it('menolak seluruh permintaan jika satu riwayat tidak memenuhi syarat', function (string $case) {
    $s = $this->s;
    $session = match ($case) {
        'lebih awal' => TriggerData::laterSession($s, '2026-12-28 00:00', '2026-12-28 01:00'),
        'hari lain' => TriggerData::laterSession($s, '2026-12-29 06:00', '2026-12-29 08:00'),
        'cabang lain','di luar hak' => TriggerData::laterSession($s, '2026-12-28 06:00', '2026-12-28 08:00'),
        'dokter lain' => TriggerData::foreignAni()->session,
        default => $s->session,
    };
    if (in_array($case, ['cabang lain', 'di luar hak'], true)) {
        $session->update(['branch_id' => $this->other->id]);
        if ($case === 'di luar hak') {
            $this->actingAs(TriggerData::consent($s->assistant));
        }
    }
    $id = $case === 'hilang' ? $this->id + 1000 : SessionDelayHistory::factory()->create([
        'appointment_session_id' => $session->id, 'action' => match ($case) {
            'hapus' => SessionDelayAction::Removed,'alasan' => SessionDelayAction::Changed,default => SessionDelayAction::Set
        },
        'old_minutes' => in_array($case, ['hapus', 'alasan'], true) ? 40 : null, 'new_minutes' => $case === 'hapus' ? null : 40,
    ])->id;
    $before = $session->refresh()->getRawOriginal();
    ($this->sendTicket)([$this->id, $id])->assertNotFound()->assertDontSee('Budi Santoso');
    expect($session->refresh()->getRawOriginal())->toBe($before);
    ($this->unchanged)();
})->with(['lebih awal', 'hari lain', 'dokter lain', 'cabang lain', 'di luar hak', 'hilang', 'hapus', 'alasan']);

it('memvalidasi history_ids', function (string $case) {
    $ids = match ($case) {
        'kosong' => [],'skalar' => 1,'pecahan' => [1.2],'ganda' => [$this->id, $this->id],'berlebih' => range(1, ListPagination::MAX_PER_PAGE + 1)
    };
    ($this->sendTicket)($ids)->assertUnprocessable()->assertJsonValidationErrors(match ($case) {
        'pecahan','ganda' => 'history_ids.0',default => 'history_ids'
    });
    ($this->unchanged)();
})->with(['kosong', 'skalar', 'pecahan', 'ganda', 'berlebih']);

it('menerima satu sampai batas id', function (int $size) {
    $ids = [$this->id];
    for ($i = 1; $i < $size; $i++) {
        $ids[] = SessionDelayHistory::factory()->create(['appointment_session_id' => $this->s->session->id, 'new_minutes' => 40])->id;
    }
    ($this->sendTicket)($ids)->assertRedirect();
    expect(AppointmentWhatsappMessage::count())->toBe(2);
})->with([1, ListPagination::MAX_PER_PAGE]);

it('mengarahkan tamu dan akun bersandi sementara', function (bool $guest) {
    if ($guest) {
        auth()->logout();
    } else {
        $this->admin->update(['must_change_password' => true]);
    }
    $this->post(route('staff.queue.delay.whatsapp', $this->s->session), ['history_ids' => [$this->id]])->assertRedirect(route($guest ? 'login' : 'temporary-password.edit'));
    ($this->unchanged)();
})->with([true, false]);
