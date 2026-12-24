<?php

namespace Database\Seeders\NearNow;

use App\Models\ToothCondition;
use App\Models\Treatment;
use App\Models\Visit;

/**
 * Isi rekam medis dan odontogram kunjungan Selesai data demo [D-393 butir 3]: kasus poli gigi yang masuk akal, bervariasi antar
 * kunjungan; anak di bawah 12 tahun memakai kasus gigi susu. Kondisi gigi = kode `ToothConditionSeeder`; pilihan tindakan =
 * kode `TreatmentSeeder`, dengan teks `treatment` sebagai rinciannya.
 */
class NearNowMedicalCases
{
    /** Anak = umur saat kunjungan di bawah ini (gigi susu). */
    private const CHILD_AGE_LIMIT = 12;

    /** @var list<array{record: array<string, string>, treatments: list<string>, teeth: list<array{int, string|null, string, string|null}>}> */
    private const ADULT_CASES = [
        [
            'record' => [
                'complaint' => 'Gigi geraham kiri bawah ngilu saat minum dingin dan sering terselip makanan.',
                'findings' => 'Kavitas oklusal gigi 36 mencapai dentin, tes dingin positif dan hilang setelah rangsang dilepas; gigi 46 tampak karies email.',
                'diagnosis' => 'Karies dentin gigi 36; karies email gigi 46.',
                'treatment' => 'Resin komposit gigi 36 (oklusal).',
                'medication' => 'Tidak diberikan obat.',
                'summary' => 'Gigi 36 sudah ditambal. Gigi 46 berlubang kecil dan direncanakan ditambal pada kunjungan berikutnya.',
                'recommendation' => 'Sikat gigi dua kali sehari dengan pasta berfluoride, kurangi makanan manis, kontrol 2 minggu lagi untuk tambal gigi 46.',
            ],
            'treatments' => ['tooth_filling'],
            'teeth' => [[36, 'occlusal', 'filling', null], [46, 'occlusal', 'caries', 'Rencana tambal']],
        ],
        [
            'record' => [
                'complaint' => 'Gigi geraham kanan bawah sakit berdenyut, terutama malam hari, sejak tiga hari.',
                'findings' => 'Karies profunda gigi 46 dengan pulpa terbuka, nyeri spontan, perkusi positif ringan.',
                'diagnosis' => 'Pulpitis ireversibel gigi 46.',
                'treatment' => 'Gigi 46: pulpektomi, pengisian obat saluran akar, dan tambalan sementara.',
                'medication' => 'Asam mefenamat 500 mg, 3 kali sehari sesudah makan bila nyeri.',
                'summary' => 'Saraf gigi 46 sudah dirawat; perawatan saluran akar dilanjutkan pada kunjungan berikutnya.',
                'recommendation' => 'Hindari mengunyah di sisi kanan dan kontrol 1 minggu lagi untuk lanjutan perawatan saluran akar.',
            ],
            'treatments' => ['root_canal_treatment', 'temporary_filling'],
            'teeth' => [[46, null, 'root_canal_treatment', 'Perawatan saluran akar tahap 1'], [46, 'occlusal', 'temporary_filling', null]],
        ],
        [
            'record' => [
                'complaint' => 'Gusi mudah berdarah saat menyikat gigi dan napas kurang segar.',
                'findings' => 'Karang gigi di lingual gigi depan bawah dan bukal geraham atas, gusi kemerahan; tambalan lama gigi 16 baik; gigi 48 belum tumbuh.',
                'diagnosis' => 'Gingivitis kronis akibat karang gigi.',
                'treatment' => 'Seluruh rahang, dengan pemolesan.',
                'medication' => 'Obat kumur klorheksidin 0,12%, 2 kali sehari selama 7 hari.',
                'summary' => 'Karang gigi sudah dibersihkan. Gusi membaik dalam 1–2 minggu bila kebersihan mulut dijaga.',
                'recommendation' => 'Sikat gigi dengan teknik yang benar, pakai benang gigi setiap hari, dan scaling ulang 6 bulan lagi.',
            ],
            'treatments' => ['scaling'],
            'teeth' => [[16, 'occlusal', 'filling', 'Tambalan lama, kondisi baik'], [48, null, 'unerupted_impacted', null]],
        ],
        [
            'record' => [
                'complaint' => 'Gigi depan bawah goyang dan terasa tidak nyaman saat menggigit.',
                'findings' => 'Gigi 31 goyang derajat 3 dengan resesi gusi; gigi 41 goyang derajat 1.',
                'diagnosis' => 'Periodontitis kronis dengan kegoyangan gigi 31 dan 41.',
                'treatment' => 'Gigi 31, anestesi lokal.',
                'medication' => 'Amoksisilin 500 mg, 3 kali sehari selama 5 hari; parasetamol 500 mg bila nyeri.',
                'summary' => 'Gigi 31 sudah dicabut. Gigi 41 masih dapat dipertahankan dengan perawatan gusi.',
                'recommendation' => 'Gigit kasa 30 menit, jangan berkumur keras hari ini, makan makanan lunak, dan kontrol 1 minggu lagi.',
            ],
            'treatments' => ['permanent_tooth_extraction'],
            'teeth' => [[31, null, 'extracted', null], [41, null, 'mobile', 'Goyang derajat 1']],
        ],
        [
            'record' => [
                'complaint' => 'Ada sisa gigi di geraham kecil kanan atas yang kadang bengkak.',
                'findings' => 'Sisa akar gigi 15 dengan gusi sekitarnya meradang; sisa akar gigi 25 tanpa keluhan.',
                'diagnosis' => 'Gangren radiks gigi 15 dan 25.',
                'treatment' => 'Sisa akar gigi 15, anestesi lokal.',
                'medication' => 'Amoksisilin 500 mg, 3 kali sehari selama 5 hari; asam mefenamat 500 mg bila nyeri.',
                'summary' => 'Sisa akar gigi 15 sudah dicabut. Sisa akar gigi 25 direncanakan dicabut pada kunjungan berikutnya.',
                'recommendation' => 'Jangan mengisap bekas cabutan, makan makanan lunak, dan kontrol 1 minggu lagi.',
            ],
            'treatments' => ['permanent_tooth_extraction'],
            'teeth' => [[15, null, 'extracted', null], [25, null, 'root_remnant', 'Rencana cabut']],
        ],
        [
            'record' => [
                'complaint' => 'Kontrol tambalan gigi geraham kiri bawah, tidak ada keluhan.',
                'findings' => 'Tambalan gigi 36 rapat, tidak ada nyeri tekan; gigi 37 sehat.',
                'diagnosis' => 'Kontrol pascapenambalan gigi 36, kondisi baik.',
                'treatment' => 'Pemeriksaan dan pemolesan tambalan gigi 36.',
                'medication' => 'Tidak diberikan obat.',
                'summary' => 'Tambalan dalam kondisi baik, tidak perlu tindakan tambahan.',
                'recommendation' => 'Pertahankan kebersihan mulut dan periksa gigi rutin 6 bulan sekali.',
            ],
            'treatments' => ['post_treatment_checkup'],
            'teeth' => [[36, 'occlusal', 'filling', null], [37, null, 'healthy', null]],
        ],
    ];

    /** @var list<array{record: array<string, string>, treatments: list<string>, teeth: list<array{int, string|null, string, string|null}>}> */
    private const CHILD_CASES = [
        [
            'record' => [
                'complaint' => 'Anak mengeluh gigi geraham bawah kanan sakit saat makan permen.',
                'findings' => 'Kavitas oklusal gigi 84 mencapai dentin, tidak ada pembengkakan.',
                'diagnosis' => 'Karies dentin gigi 84 (gigi susu).',
                'treatment' => 'Glass ionomer gigi 84.',
                'medication' => 'Tidak diberikan obat.',
                'summary' => 'Gigi susu 84 sudah ditambal.',
                'recommendation' => 'Batasi makanan dan minuman manis, sikat gigi didampingi orang tua dua kali sehari, dan kontrol 6 bulan lagi.',
            ],
            'treatments' => ['tooth_filling'],
            'teeth' => [[84, 'occlusal', 'filling', null]],
        ],
        [
            'record' => [
                'complaint' => 'Gigi depan bawah anak goyang dan gigi baru sudah tumbuh di belakangnya.',
                'findings' => 'Gigi 71 goyang derajat 3, gigi tetap pengganti tumbuh di sisi lidah; gigi 72 goyang derajat 1.',
                'diagnosis' => 'Persistensi gigi 71 (gigi susu).',
                'treatment' => 'Gigi 71, anestesi topikal.',
                'medication' => 'Parasetamol sirup sesuai berat badan bila nyeri.',
                'summary' => 'Gigi susu 71 sudah dicabut agar gigi tetap dapat tumbuh di posisi yang benar.',
                'recommendation' => 'Gigit kasa 30 menit, makan makanan lunak hari ini, dan kontrol 1 bulan lagi untuk memantau gigi tetap.',
            ],
            'treatments' => ['primary_tooth_extraction'],
            'teeth' => [[71, null, 'extracted', null], [72, null, 'mobile', 'Goyang derajat 1']],
        ],
    ];

    /**
     * @return array{record: array<string, string|list<int>>, odontogram: list<array{tooth_number: int, surface: string|null, tooth_condition_id: int, note: string|null}>}
     */
    public function forVisit(Visit $visit): array
    {
        $birthDate = $visit->patient()->firstOrFail()->birth_date;
        $isChild = $birthDate !== null && $birthDate->diffInYears($visit->started_at) < self::CHILD_AGE_LIMIT;
        $cases = $isChild ? self::CHILD_CASES : self::ADULT_CASES;
        $case = $cases[$visit->id % count($cases)];

        return [
            'record' => [...$case['record'], 'treatment_ids' => array_map($this->treatmentId(...), $case['treatments'])],
            'odontogram' => array_values(array_map(fn (array $tooth): array => [
                'tooth_number' => $tooth[0], 'surface' => $tooth[1], 'tooth_condition_id' => $this->conditionId($tooth[2]), 'note' => $tooth[3],
            ], $case['teeth'])),
        ];
    }

    private function treatmentId(string $code): int
    {
        return (int) Treatment::query()->where('code', $code)->valueOrFail('id');
    }

    private function conditionId(string $code): int
    {
        return (int) ToothCondition::query()->where('code', $code)->valueOrFail('id');
    }
}
