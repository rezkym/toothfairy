<?php

use App\Enums\AssignmentStatus;
use App\Models\Branch;
use App\Models\Doctor;
use App\Models\DoctorAssistantAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

// PK-38, D-695, project_doc/domains/02-access-organization/spec.md (gerbang onboarding asisten):
// gerbang membaca penugasan asisten dengan satu query. Perilaku gerbang (redirect, 403 selain GET/HEAD, flash)
// tidak berubah; test karakterisasi di bawah hijau sebelum dan sesudah penggabungan query.

beforeEach(function () {
    $this->travelTo(now()->setDateTime(2036, 11, 9, 3, 0));
    $this->assistant = User::factory()->withCurrentConsent()->create();
    $this->branch = Branch::factory()->withOpeningHours()->create(['timezone' => 'Asia/Jakarta']);
    $this->assignmentFor = fn (AssignmentStatus $status): DoctorAssistantAssignment => DoctorAssistantAssignment::factory()->create([
        'doctor_id' => Doctor::factory()->create()->id, 'branch_id' => $this->branch->id,
        'assistant_user_id' => $this->assistant->id, 'status' => $status,
    ]);
    $this->actingAs($this->assistant);
});

it('PK-38, D-695: gerbang onboarding membaca doctor_assistant_assignments dengan satu query', function () {
    ($this->assignmentFor)(AssignmentStatus::Active);
    $this->get(route('staff.dashboard'))->assertOk();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->get(route('staff.dashboard'))->assertOk();
    $reads = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'from `doctor_assistant_assignments` where `assistant_user_id` = ?'));

    expect($reads)->toHaveCount(1);
});

it('PK-38, D-695, karakterisasi: Perlu Konfigurasi didahulukan walau Aktif berid lebih kecil', function () {
    ($this->assignmentFor)(AssignmentStatus::Active);
    $pending = ($this->assignmentFor)(AssignmentStatus::PendingConfiguration);
    ($this->assignmentFor)(AssignmentStatus::PendingConfiguration);

    $this->get(route('staff.dashboard'))->assertRedirect(route('staff.onboarding.show', $pending));
});

it('PK-38, D-695, karakterisasi: tanpa penugasan Perlu Konfigurasi dan Aktif diarahkan ke daftar onboarding', function () {
    ($this->assignmentFor)(AssignmentStatus::Revoked);

    $this->get(route('staff.dashboard'))->assertRedirect(route('staff.onboarding.index'));
    $this->post(route('staff.appointments.no-show', 999999), ['whatsapp_send' => false])->assertForbidden();
});

it('PK-38, D-695, karakterisasi: hanya penugasan Aktif meneruskan permintaan', function () {
    ($this->assignmentFor)(AssignmentStatus::Revoked);
    ($this->assignmentFor)(AssignmentStatus::Active);

    $this->get(route('staff.dashboard'))->assertOk();
});
