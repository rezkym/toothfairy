<?php

use App\Enums\ConsentType;
use App\Models\ConsentText;
use Database\Seeders\ConsentTextSeeder;

it('OPS-09, domains/11-admin-settings/spec.md §4: membuat draf persetujuan versi satu aktif apa adanya', function () {
    $expectedBody = <<<'MARKDOWN'
**Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi**

Dengan membuat akun dan mencentang persetujuan ini, saya menyatakan bahwa:

1. **Data yang diberikan.** Saya memberikan data pribadi saya, dan data anggota keluarga yang saya daftarkan melalui akun ini, secara sukarela kepada Poli Gigi Klinik Dr. Edrizal Anis ("Klinik"). Data tersebut dapat meliputi nama, nomor HP, data identitas (seperti NIK, tanggal lahir, jenis kelamin, alamat), data pendaftaran dan antrean, serta data kesehatan gigi dan mulut yang dicatat oleh tenaga medis.
2. **Tujuan penggunaan.** Data digunakan untuk: (a) pendaftaran, penjadwalan, dan antrean; (b) pelayanan pemeriksaan dan perawatan gigi; (c) pencatatan rekam medis; (d) tindak lanjut dan jadwal kontrol; (e) pemulihan akun melalui kode OTP WhatsApp; dan (f) laporan operasional internal Klinik.
3. **Perlindungan dan akses.** Data disimpan secara aman dan hanya dapat diakses oleh dokter dan petugas Klinik yang berwenang sesuai tugasnya. Klinik tidak menjual data saya dan tidak memberikannya kepada pihak lain, kecuali diwajibkan oleh peraturan perundang-undangan.
4. **Anggota keluarga.** Jika saya mendaftarkan anggota keluarga, saya menyatakan berwenang melakukannya (sebagai orang tua/wali atau telah mendapat izin dari yang bersangkutan) dan memahami bahwa informasi pendaftaran dan ringkasan pemeriksaan mereka akan tampil di akun saya. Anggota keluarga dapat meminta dipindahkan ke akun sendiri melalui petugas Klinik.
5. **Hak saya.** Saya berhak mengakses, memperbaiki, dan meminta informasi atas data saya, serta menarik persetujuan ini, sesuai ketentuan hukum yang berlaku. Penarikan persetujuan tidak menghapus rekam medis yang wajib disimpan Klinik menurut peraturan.
6. **Perubahan.** Klinik dapat memperbarui pemberitahuan ini. Jika ada perubahan, saya akan diminta membaca dan menyetujui versi terbaru.
7. **Kontak.** Pertanyaan atau permintaan terkait data pribadi dapat disampaikan kepada petugas Klinik di [alamat klinik] atau [nomor kontak klinik].
MARKDOWN;

    $this->seed(ConsentTextSeeder::class);

    $this->assertDatabaseCount('consent_texts', 1);
    $consentText = ConsentText::query()->sole();
    expect($consentText->consent_type)->toBe(ConsentType::PrivacyNotice)
        ->and($consentText->version)->toBe(1)
        ->and($consentText->title)->toBe('Pemberitahuan Privasi dan Persetujuan Penggunaan Data Pribadi')
        ->and($consentText->body)->toBe($expectedBody)
        ->and($consentText->is_active)->toBeTrue()
        ->and($consentText->published_by_user_id)->toBeNull()
        ->and($consentText->published_at)->toBeNull();
});

it('T1.3: seed ulang tidak menggandakan teks persetujuan', function () {
    $this->seed(ConsentTextSeeder::class);
    $consentTexts = ConsentText::query()->get()->toArray();

    $this->seed(ConsentTextSeeder::class);

    expect(ConsentText::query()->get()->toArray())->toBe($consentTexts);
    $this->assertDatabaseCount('consent_texts', 1);
});

it('D-53: seed ulang mempertahankan teks dan versi aktif pilihan admin', function () {
    $this->seed(ConsentTextSeeder::class);
    $draft = ConsentText::query()->sole();
    $draft->update(['is_active' => false, 'body' => 'Draf yang diperbarui admin']);
    $publishedText = ConsentText::factory()->create([
        'consent_type' => ConsentType::PrivacyNotice,
        'version' => 2,
        'is_active' => true,
    ]);

    $this->seed(ConsentTextSeeder::class);

    expect($draft->fresh()->is_active)->toBeFalse()
        ->and($draft->fresh()->body)->toBe('Draf yang diperbarui admin')
        ->and(ConsentText::query()->where('is_active', true)->sole()->id)->toBe($publishedText->id);
    $this->assertDatabaseCount('consent_texts', 2);
});
