<?php

use App\Enums\AdditionalToothSurface;
use App\Enums\ToothSurface;
use App\Models\Appointment;
use App\Models\AppointmentSession;
use App\Models\OdontogramEntry;
use App\Models\ToothCondition;
use App\Models\User;
use App\Models\Visit;

beforeEach(function () {
    $this->doctor = User::factory()->doctor()->withCurrentConsent()->create();
    $session = AppointmentSession::factory()->for($this->doctor->doctor()->sole())->create();
    $this->visit = Visit::factory()->for(Appointment::factory()->for($session, 'session'))->create();
    $this->condition = ToothCondition::factory()->create(['is_active' => true]);
});

it('D-253: satu odontogram menyimpan permukaan lama, akar, servikal, kelas 4 dan seluruh gigi', function () {
    $payload = [
        [16, 'root'], [16, 'occlusal'], [16, 'cervical_buccal'], [16, 'cervical_lingual'],
        [16, null], [51, 'class_four_mesial'], [43, 'class_four_distal'],
    ];
    $entries = array_map(fn (array $entry): array => [
        'tooth_number' => $entry[0], 'surface' => $entry[1], 'tooth_condition_id' => $this->condition->id,
    ], $payload);

    $this->actingAs($this->doctor)->putJson(route('staff.visits.odontogram.update', $this->visit), ['entries' => $entries, 'base_version' => 0])
        ->assertRedirect()->assertSessionHasNoErrors();

    $surfaces = OdontogramEntry::query()->active()->orderBy('id')->get()->map(fn (OdontogramEntry $entry) => $entry->surface)->all();
    expect($surfaces)->toBe([
        null, ToothSurface::Occlusal, AdditionalToothSurface::Root, AdditionalToothSurface::CervicalBuccal,
        AdditionalToothSurface::CervicalLingual, AdditionalToothSurface::ClassFourDistal, AdditionalToothSurface::ClassFourMesial,
    ]);
});

it('D-253: seluruh set ditolak jika kelas 4 dipasang pada gigi belakang', function (int $tooth, string $surface) {
    $this->actingAs($this->doctor)->putJson(route('staff.visits.odontogram.update', $this->visit), ['entries' => [
        ['tooth_number' => $tooth, 'surface' => $surface, 'tooth_condition_id' => $this->condition->id],
    ]])->assertUnprocessable()->assertJsonValidationErrors([
        'entries.0.surface' => 'Permukaan '.($surface === 'class_four_mesial' ? 'Kelas 4 mesial' : 'Kelas 4 distal').' tidak berlaku untuk gigi '.$tooth.'. Pilih permukaan lain.',
    ]);

    $this->assertDatabaseCount('odontogram_entries', 0);
})->with([[14, 'class_four_mesial'], [55, 'class_four_distal']]);
