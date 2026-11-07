<?php

use App\Enums\MedicalRecordField;
use Tests\TestCase;

uses(TestCase::class);

it('memiliki nilai sesuai glossary §7', function () {
    expect(array_map(fn (MedicalRecordField $case) => $case->value, MedicalRecordField::cases()))
        ->toEqualCanonicalizing([
            'complaint',
            'findings',
            'diagnosis',
            'treatment',
            'medication',
            'summary',
            'recommendation',
            'odontogram',
            'internal_note',
        ]);
});

it('menampilkan label UI sesuai glossary §7', function (MedicalRecordField $case, string $label) {
    expect($case->label())->toBe($label);
})->with([
    [MedicalRecordField::Complaint, 'Keluhan'],
    [MedicalRecordField::Findings, 'Hasil pemeriksaan'],
    [MedicalRecordField::Diagnosis, 'Diagnosis'],
    [MedicalRecordField::Treatment, 'Tindakan'],
    [MedicalRecordField::Medication, 'Obat/resep'],
    [MedicalRecordField::Summary, 'Ringkasan pemeriksaan'],
    [MedicalRecordField::Recommendation, 'Rekomendasi perawatan'],
    [MedicalRecordField::Odontogram, 'Odontogram'],
    [MedicalRecordField::InternalNote, 'Catatan internal'],
]);

it('DL-26: menentukan default terlihat pasien sesuai glossary §7', function (MedicalRecordField $field, bool $visible) {
    expect($field->isVisibleToPatientByDefault())->toBe($visible);
})->with([
    [MedicalRecordField::Complaint, false],
    [MedicalRecordField::Findings, false],
    [MedicalRecordField::Diagnosis, false],
    [MedicalRecordField::Treatment, false],
    [MedicalRecordField::Medication, false],
    [MedicalRecordField::Summary, true],
    [MedicalRecordField::Recommendation, true],
    [MedicalRecordField::Odontogram, false],
    [MedicalRecordField::InternalNote, false],
]);
