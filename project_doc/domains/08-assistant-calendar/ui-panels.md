# Kalender asisten — antarmuka: panel

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana panel daftar pasien sesi, panel detail pendaftaran, wizard catatan pemeriksaan, panel riwayat kunjungan, dan panel walk-in tersusun dan berperilaku. |
| Sumber kebenaran | `resources/js/components/assistant-calendar/panels/`, `resources/js/components/booking/walk-in-patient-field.tsx`, `resources/js/types/assistant-calendar.ts` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [ui.md](ui.md), [ui-calendar-grid.md](ui-calendar-grid.md), [spec.md](spec.md), [backend.md](backend.md), [data.md](data.md), [tests.md](tests.md), [../../design/02-design-tokens.md](../../design/02-design-tokens.md), [../../design/05-ux-writing.md](../../design/05-ux-writing.md), [../../design/06-accessibility.md](../../design/06-accessibility.md), [../04-booking/ui.md](../04-booking/ui.md), [../05-queue/ui.md](../05-queue/ui.md) |

Bagian ini adalah lanjutan §3 Komponen domain dari [ui.md](ui.md).

### 3.9 Panel daftar pasien sesi

Entri tumpukan `session-list` (`SessionListPanelProps`), dibuka **hanya** dari tombol teks sesi ([ui-calendar-grid.md](ui-calendar-grid.md) §3.2). Isi dibaca dari props kalender terbaru (tanpa endpoint).

- **Kepala:** judul "Pasien sesi {jam}–{jam}" (`h2`, `tabIndex=-1`) + baris meta 14 px `--muted-foreground` "{doctor_name} · {cabang} · {tanggal}" dan badge sesi + "Terisi {n}/{m}"; tombol `>` atau "×". Badge status sesi = `state_label` server; "Sedang berjalan" dan "Penuh" adalah teks klien (`panels/panel-text.ts`); semua badge kepala bertone `neutral`. Panel menerima props lokal `isFirst` dan `onOpenWalkIn`.
- **Daftar:** `ol` ber-`aria-label` "Pasien sesi {jam}–{jam}"; semua kotak sesi dengan anatomi [ui-calendar-grid.md](ui-calendar-grid.md) §3.4/§3.5, **tinggi 44 px di semua lebar**, nomor, nama, teks status, sumber `source_short_label` dan No. RM boleh tampil di baris kedua; urut `sort_order` lalu pending; klik atau Enter membuka panel detail di atasnya. Baris pending berborder 2 px putus-putus `--input` dan punya Setujui/Tolak yang selalu tampak. Ponsel: baris `flex-wrap`, tombol buka `basis-full md:basis-0`, aksi (Pindahkan, Setujui/Tolak) `ml-auto` turun ke baris kedua rata kanan; isi panel `overflow-x-hidden`. Dialog Tolak dari panel ini menjeda reload (`onSavingChange`).
- **"Daftarkan pasien"** (`outline`) di bawah daftar bila `walk_in.available` (membuka panel walk-in di atasnya); selain itu `walk_in.reason` 14 px.
- **"Atur urutan"** (`outline`, hanya bila sesi `can_reorder` dan ≥2 kotak `can_reorder`): mode urut ulang; hanya kotak `can_reorder` yang bisa dipindah, kotak lain tetap di posisinya dan bertanda "Tidak bisa dipindah". Tiap baris punya pegangan drag (`GripVertical`, `@dnd-kit/sortable`, sensor pointer + keyboard bawaan: Spasi atau Enter mengambil; `aria-label` "Seret {nama}") dan tombol ikon "Naikkan {nama}" / "Turunkan {nama}" (44 px ponsel, 32 px ≥768 px); fokus mengikuti baris yang dipindah + pengumuman `aria-live`. Kolom "Alasan perubahan urutan" (wajib, maksimal 255); "Kembali" (keluar mode tanpa simpan) dan "Simpan urutan" (`default`) → `POST staff/queue/{session}/reorder` dengan seluruh id `can_reorder`. Selama mode, panel memanggil `onSavingChange(true)` dan memakai salinan urutan saat mode dibuka. 422 (daftar berubah): `Alert` `danger` + "Muat ulang".
- **"Pindahkan…"** per baris (tombol ikon `MoveRight`, `aria-label` "Pindahkan {nama}") bila `can_drag` → `onMoveRequest`.

### 3.10 Panel detail pendaftaran

Data dimuat saat dibuka dari `staff.calendar.appointments.show` ([backend.md](backend.md)). Selama memuat: `Skeleton className="bg-muted"` seukuran isi. Galat: `Alert` `danger` "Gagal memuat detail pendaftaran." + "Coba lagi" (`ghost`); 404 di luar scope: panel menutup dan toast `error` "Pendaftaran tidak ditemukan."

- **Dropdown Status** memuat hanya aksi yang diizinkan server (`actions`): "Check-in", "Panggil", "Tandai Tidak Hadir", "Pulihkan ke antrean", "Batalkan pendaftaran". "Batalkan" dan "Tidak Hadir" membuka dialog konfirmasi yang ditulis khusus di `panels/status-confirm-dialog.tsx` (dialog Tidak Hadir berbunyi "Tempat pasien di kuota sesi langsung dibuka kembali. Pasien bisa dipulihkan ke antrean nanti.", dan bagi pasien tersisa setelah sesi lewat kalimat kedua = `no_show_notice` dari server, D-699; "Pulihkan ke antrean" langsung berjalan, kecuali server menjawab sesi penuh: kunci galat `confirm_full_session` membuka varian `restore_full` di berkas yang sama, judul "Sesi sudah penuh", isi = pesan server apa adanya, "Kembali" outline fokus awal dan "Tetap pulihkan" tombol utama yang mengirim ulang pulihkan dengan `confirm_full_session: true`; D-640) (batal: judul "Batalkan pendaftaran {nama}?", "Kuota sesi akan dibuka untuk pasien lain.", "Alasan pembatalan" wajib, "Kembali", "Batalkan pendaftaran"). Dialog batal dan Tidak Hadir memuat fieldset "Pesan WhatsApp ke pasien"; dialog batal menampilkan petunjuk WhatsApp di bawah Alasan bila Kirim (D-845, D-847, [../09-notifications/ui.md](../09-notifications/ui.md) §3.3); varian `restore_full` tanpa pilihan kirim. "Selesai" tidak ada di dropdown. Respons 403 pada aksi status memakai teks 404 "Anda tidak lagi punya akses ke pendaftaran ini."; 403 saat simpan catatan "Anda tidak punya izin menyimpan catatan ini."; keduanya menutup tumpukan + toast `error`.
- **Tombol catatan pemeriksaan:** belum ada isi (`wizard.has_content` false) = "Isi catatan pemeriksaan" `outline` putus-putus, border `--primary`, teks dan ikon `--primary` di atas `--card`, membuka wizard, nonaktif bila `wizard.active` false (alasan `wizard.reason` di teks bantuan, mis. "Catatan pemeriksaan bisa diisi setelah pasien dipanggil."). Sudah ada isi = latar `--success-solid`, teks putih, ikon `Check` 16 px di kanan, "Edit catatan pemeriksaan"; tetap membuka wizard.
- **"Selesai":** `Button` `default` (gradien `--primary-gradient`) penuh lebar 44 px, **aktif hanya bila `actions.complete`**; klik = `POST` `complete` tanpa dialog. Saat nonaktif (`disabled:opacity-50`) di bawahnya baris keterangan (ikon `Info` 16 px + 14 px `--muted-foreground`) berisi `actions.complete_reason` apa adanya dari server; frontend tidak menurunkan teks atau aturan. Saat aktif keterangan tidak dirender. Panel punya satu tombol utama ("Selesai"). **Keadaan kode sekarang:** pasien Terlambat melihat tombol nonaktif dengan alasan `not_checked_in`.
- **"Pindahkan…":** `Button` `outline` (ikon `MoveRight`) tampil bila `actions.reorder` atau `actions.reschedule`; memanggil `onMoveRequest(id, 'button')`. Jalur utama non-drag dan jalur di ponsel.
- **Aksi antrean menurut hari sesi dan pesan Panggil (sebagian sudah di kode, D-636 dan D-638):** dropdown Status dan kaki panel mengikuti [spec.md §4.7](spec.md#47-aksi-dari-kalender), termasuk hari sesi yang diperpanjang; tombol hanya mengikuti flag `actions` dari server, tanpa komponen baru.
  - **Sudah di kode:** pada sesi Dibatalkan tidak ada aksi antrean dan keterangan Selesai nonaktif berbunyi "Sesi ini sudah dibatalkan." Untuk pasien tersisa setelah sesi lewat, panel menawarkan Tandai Tidak Hadir dan Pindah jadwal sesuai haknya. Tombol Selesai tetap tersedia bagi pasien Sedang Diperiksa sesuai [aturan Antrean](../05-queue/spec.md#sisa-pasien-setelah-sesi-lewat). Pesan penolakan Panggil (sesi lain milik dokter yang sama atau pasien yang sama) tampil apa adanya dari server di `Alert` `danger` atas isi panel: galat aksi status disimpan di `errors` (`panels/use-status-actions.ts:51,78`) dan galat pertamanya dirender (`panels/appointment-detail-panel.tsx:180–181`, `:207–211`).
  - **PK-38 (D-696, D-697):** "Batalkan pendaftaran" tidak tampil di dropdown Status bagi pasien tersisa di sesi lewat (flag `cancel` false), dan "Pindahkan…" tampil bagi pasien Menunggu pada sesi lewat.
- **Penanda jadwal mundur (sudah di kode, PK-30, D-717):** di kotak "Sesi", di bawah tanggal, bila `session_delay_minutes` terisi: ikon `ClockAlert` 16 px dan "Jadwal mundur sekitar {N} menit" 14 px/500 `--warning-foreground`, boleh membungkus (`data-test` `appointment-detail-session-delay`). Bukan `Badge`: teks `Badge` tidak membungkus dan kolomnya sempit. Tanpa tombol; memasang dan menghapus hanya di halaman antrean. Teks di `panels/panel-text.ts`.
- **Penanda "Melewati jam praktik" (sudah di kode, PK-37):** di kotak "Sesi", tepat di bawah baris jadwal mundur (atau di bawah tanggal bila tanpa jadwal mundur), bila `session_past_hours_unserved_count` terisi: ikon `TimerOff` 16 px dan "Melewati jam praktik, {N} pasien belum dilayani" 14 px/500 `--warning-foreground`, kelas sama dengan baris jadwal mundur dan boleh membungkus (`data-test` `appointment-detail-session-past-hours`). Kalimat satu sumber dengan bar Antrean (`pastPracticeHoursText` di `resources/js/components/sessions/session-options.ts`). Bukan `Badge` dan bukan tombol; tindak lanjutnya di halaman antrean. Tanda mengikuti sesi, bukan status pendaftaran yang dibuka, jadi tampil juga pada pendaftaran Menunggu Persetujuan; N tidak menghitung pendaftaran yang belum disetujui ([spec.md §4.14](spec.md#414-keterlambatan-jadwal-mundur-dan-jam-praktik-terlewati)).
- **Pendaftaran menunggu persetujuan:** dropdown Status tanpa aksi antrean; No. antrean "—". Bila `reschedule_from` bukan null: kotak info netral (`--muted`, kotak ikon `CalendarClock`) berjudul "Jadwal lama" dengan "{jam}–{jam} {zona} · {tanggal pendek}", "{doctor_name} · {branch_name}", "{reference_number} · {status_label}", lalu `note` server apa adanya (tidak dirender bila null; mis. "Jadwal lama dibatalkan bila permintaan ini disetujui."); judul panel tetap "Detail Pendaftaran" dengan label "Pindah jadwal" di header. Kaki panel berisi "Setujui" (`default`, penuh lebar 44 px, bila `actions.approve`; membuka dialog Setujui dengan pilihan Kirim WhatsApp, D-847; sesudah sukses detail dimuat ulang dan `onChanged()`) dan "Tolak" (`outline` bertulisan merah, bila `actions.reject`; dialog alasan [ui-calendar-grid.md](ui-calendar-grid.md) §3.5), menggantikan tombol catatan dan "Selesai". Tanpa flag: keterangan alasan server bila ada.

### 3.11 Wizard catatan pemeriksaan

**Stepper (4 langkah).** Empat kolom sama lebar; tiap kolom dari atas: lingkaran → label "LANGKAH n" → judul langkah.

| Langkah | Judul di stepper | Ikon |
|---|---|---|
| 1 | Keluhan & Pemeriksaan | `ClipboardList` |
| 2 | Diagnosis & Tindakan | `Stethoscope` |
| 3 | Obat & Lampiran | `Pill` |
| 4 | Ringkasan & Visibilitas | `ClipboardCheck` |

Angka kontras pada tabel keadaan stepper berasal dari token di [../../design/02-design-tokens.md](../../design/02-design-tokens.md); tidak dihitung ulang dari kode `[VERIFIKASI]`.

Judul penuh langkah 4 di isi: "Ringkasan, Rekomendasi & Visibilitas". Label "Langkah n" tampil kapital lewat `uppercase`, `text-caption` 12 px/500 `--muted-foreground` (kontras 7,41), tanpa jarak huruf lebar; ini pengecualian khusus stepper atas aturan "tidak ada label kecil huruf kapital". Judul 14 px/600 `--foreground`, boleh dua baris, rata tengah. Lingkaran `size-8` (32 px), ikon 16 px, tidak interaktif.

| Keadaan | Lingkaran | Kontras ikon |
|---|---|---|
| Belum | Latar `--card`, border 1 px `--input`, ikon `--muted-foreground` | 3,44 / 7,41 |
| Aktif | Latar `--primary-soft`, border 2 px `--primary`, ikon `--primary`; cincin putus-putus 1 px `--primary` berjarak 2 px (dekoratif); `aria-current="step"` | 4,35 |
| Selesai | Latar `--success-soft`, border 1 px `--success-border`, centang `Check` `--success-solid` tergambar (SVG `pathLength=1` + utilitas `stroke-draw`, aktif lewat `data-drawn="true"`); teks tersembunyi "selesai" | 4,79 |

Garis penghubung 2 px antar-lingkaran: belum dilalui `--table-border`; selesai `--success-border`; di kanan langkah aktif lapisan `--primary` `origin-left` berdiri di `scaleX` 1/2, mengisi ke 1 saat Lanjut lalu warnanya berganti `--success-border`. Hanya `transform`, `opacity` (unsur dekoratif), warna, dan `stroke-dashoffset` yang beranimasi; tanpa `width`.

**Gerak Lanjut n→n+1** (total ±450 ms, kurva `--motion-panel-ease`): isi lama memudar keluar 150 ms (`--motion-step-duration`); lingkaran n crossfade ke Selesai 200 ms (`--motion-stepper-duration`) dan centang tergambar; garis n→n+1 mengisi 300 ms (`--motion-stepper-fill`) mulai 100 ms; lingkaran n+1 crossfade ke Aktif + `scale` 0,92→1 mulai 250 ms; isi baru memudar masuk 150 ms. Sebelumnya (n+1→n) kebalikannya. Saat panel baru dibuka tanpa jeda. Saat Simpan sukses semua lingkaran Selesai sesaat sebelum panel menutup. `prefers-reduced-motion: reduce`: semua durasi 0. Pergantian isi langkah memudar keluar → kosong → memudar masuk tanpa skeleton, total ≤0,5 dtk (2 × 150 ms); fokus pindah ke judul langkah (`h3`, `tabIndex=-1`).

**Kotak info** (`Alert` `info`, `rounded-lg`, di semua langkah, tidak bergulir; teks per mode di [ui.md](ui.md) §4): mode `unavailable` memakai `Alert` `warning` berisi alasan + tautan "Buka halaman kunjungan" (`visit_url`).

**Isi tiap langkah:** satu kolom; label di atas field; field `Textarea` (16 px di ponsel); nilai awal = `wizard.record`. Field berubah dihitung dengan membandingkan isian dengan `wizard.record`; null dan string kosong sama dengan "tidak ada". Tiga keadaan field menurut mode: field di `wizard.direct_fields` = simpan langsung (tanpa penanda); field di `wizard.request_fields` = dikirim sebagai permintaan (bantuan 14 px "Dikirim ke dokter sebagai permintaan." dan `Badge` `warning` "Menunggu dokter" bila nilainya berubah); di luar kedua daftar = `readOnly`, latar `--muted`, bantuan "Hanya-baca."

| Langkah | Isi |
|---|---|
| 1 | `complaint` "Keluhan"; `findings` "Hasil pemeriksaan" |
| 2 | `diagnosis` "Diagnosis"; `treatment` "Tindakan"; tombol `outline` "Lihat riwayat kunjungan" (ikon `History`) → panel riwayat. Tanpa odontogram |
| 3 | `medication` "Obat/resep"; "Lampiran": daftar berkas kunjungan (nama, ukuran, "Tampil ke pasien"/"Tidak tampil ke pasien") dan input unggah "Pilih berkas" (JPG, JPEG, PNG, PDF), hanya bila `wizard.can_manage_files`; selain itu "Anda tidak punya izin mengelola lampiran." Lampiran diunggah saat dipilih |
| 4 | `summary` "Ringkasan pemeriksaan"; `recommendation` "Rekomendasi perawatan"; "Visibilitas": satu `Switch` "Tampilkan ke pasien" per bagian (aktif bila `wizard.can_manage_visibility`; selain itu hanya-baca dengan "Anda tidak punya izin mengatur visibilitas."); "Alasan perubahan" (`Textarea`, wajib) hanya bila ada field `request_fields` yang berubah |

Catatan internal (`internal_note`) tidak ada di wizard. Galat validasi server tampil di bawah field dan fokus ke field galat pertama; galat gabungan `change_request` sebagai `Alert` `danger` di atas isi.

**Footer** (garis pemisah di atas):

| Langkah | Kiri | Tengah | Kanan |
|---|---|---|---|
| 1 | "Batal" (`ghost`) | — | "Lanjut" (`default`, ±50 %) |
| 2–3 | "Batal" | "Sebelumnya" (`outline`, ±37 %) | "Lanjut" (`default`, ±37 %) |
| 4 | "Batal" | "Sebelumnya" | "Simpan" (`default`; nonaktif bila mode `unavailable`, alasan terlihat di kotak info) |

- "Lanjut" menampilkan ikon `ArrowRight` 16 px hanya saat hover atau fokus keyboard; "Simpan" tanpa panah. "Lanjut" tidak memvalidasi isi (semua field boleh kosong) kecuali "Alasan perubahan" saat Simpan.
- "Batal" menutup wizard bila tidak ada isian berubah; bila ada, dialog "Buang isian yang belum disimpan?" (kalimat "Perubahan pada catatan pemeriksaan {nama} tidak akan disimpan.", "Kembali" fokus awal, "Buang" `destructive`).
- **Simpan:** rantai berurutan `PATCH` (field `direct_fields` yang berubah; atau `PATCH {}` untuk membuat catatan pertama) → `POST` permintaan perubahan (field `request_fields` yang berubah, `proposed_values` + `reason`, butuh catatan yang sudah ada) → `PUT` visibilitas per sakelar yang berubah; mode `request_change` murni hanya langkah kedua (kontrak di [backend.md](backend.md)). Selama rantai tombol Simpan ber-`Spinner` dan `disabled`, dan panel memanggil `onSavingChange(true)`.
- **Setelah Simpan:** lingkaran 4 hijau → wizard menutup → panel detail menampilkan `Alert` `info` ringkasan "Tersimpan: {bagian}. Menunggu persetujuan dokter: {bagian}." + toast flash server per permintaan → tombol detail menjadi hijau "Edit catatan pemeriksaan".
- **Cek versi** ([spec.md](spec.md) §4.11 butir 8): bila PATCH ditolak karena catatan berubah selama wizard terbuka, atau jawabannya belum pasti, rantai berhenti, wizard tidak menutup, dan pesan dengan tombol "Muat ulang" tampil di atas isi (`data-test="wizard-conflict"`, komponen di [../../design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md) §8); fokus pindah ke pesan dan isian tetap ada. "Muat ulang" memuat ulang detail pendaftaran, lalu wizard dipasang ulang pada langkah yang sama sesudah data baru datang, dengan fokus ke judul langkah; tanpa dialog konfirmasi. Bila memuat gagal, isian tetap ada, "Gagal memuat detail pendaftaran." tampil di pesan yang sama, dan "Muat ulang" dapat ditekan lagi.
- **Bila permintaan gagal setelah PATCH sukses:** bagian PATCH tetap tersimpan; `Alert` `danger` di atas isi "Perubahan langsung sudah tersimpan, tetapi permintaan perubahan belum terkirim. {galat}"; isian `request_fields` tetap ada dan Simpan berikutnya hanya mengirim yang belum; wizard tidak menutup.

### 3.12 Panel riwayat kunjungan

Dimuat saat dibuka dari `staff.calendar.appointments.visit-history` ([backend.md](backend.md)); skeleton `bg-muted` (tiga entri). Judul "Riwayat Kunjungan" + nama pasien; tombol `>`.

- Latar isi `--muted`; tiap kunjungan satu `Card` putih (border `--border`, `rounded-2xl`, padding 16 px, tanpa bayangan), jarak antar-kartu 12 px. Kiri: tanggal dua baris (bulan singkat 12 px `--muted-foreground`, tanggal 20 px/600 `--foreground` `tabular-nums`; tahun di `aria-label`). Kanan: tanggal lengkap "Selasa, 10 November 2026" (zona cabang) + jam, "drg. Rina · Cabang Utama" (14 px `--muted-foreground`), lalu bagian catatan sebagai daftar label–nilai: Keluhan, Hasil pemeriksaan, Diagnosis, Tindakan, Obat/resep, Ringkasan pemeriksaan, Rekomendasi perawatan. Bagian kosong tidak tampil; seluruhnya kosong: "Catatan kunjungan ini belum diisi." Teks panjang memakai `ExpandableText`. Urutan terbaru lebih dulu, maksimal 10 kunjungan.
- Tiap entri punya tautan "Buka kunjungan" (`visit_url`, `Button` `link`, bila ada).
- Kosong: "Belum ada kunjungan sebelumnya." Galat: `Alert` `danger` "Gagal memuat riwayat kunjungan." + "Coba lagi".
- Tampilan hanya apa yang boleh dibaca asisten menurut scope praktik dan tanpa `internal_note`; bagian catatan tidak disaring menurut `is_visible_to_patient`. Aturan data: [backend.md](backend.md) dan [../06-clinical-records/spec.md](../06-clinical-records/spec.md).

### 3.13 Panel walk-in

Dibuka dari slot "Daftarkan" ([ui-calendar-grid.md](ui-calendar-grid.md) §3.3) atau dari tombol "Daftarkan pasien" di panel daftar sesi. Entri tumpukan `{type: 'walk-in', session: CalendarSession | CalendarWalkInAlternative}` membawa ringkasan sesinya sendiri sehingga tetap bekerja untuk sesi alternatif yang tidak tampil di kalender. Memakai form dan route walk-in yang ada: `components/booking/walk-in-patient-field.tsx` dan checklist `booking-checklist` varian petugas.

Form pasien walk-in punya dua pencarian dengan tombol "Cari" masing-masing (submit atau Enter, tanpa cari otomatis): (1) cari pasien, komponen `SearchBox` dengan label "Cari pasien" dan tombol "Cari" (`resources/js/components/booking/walk-in-patient-field.tsx:236,277,352–354`); (2) cari akun keluarga (pemilik akun), `SearchBox` berlabel "Cari akun keluarga" dengan tombol "Cari" bernama aksesibel "Cari akun" (`walk-in-patient-field.tsx:658–662`). Aturan pencarian, privasi hasil, dan cara memilih identitas milik [../04-booking/ui.md](../04-booking/ui.md); pencarian pasien lintas klinik: [../01-auth-account/spec.md](../01-auth-account/spec.md).

Susunan dari atas: judul "Daftarkan pasien" + `>` (atau "×" bila panel pertama) → ringkasan sesi hanya-baca (sumur key-value `grid-cols-[auto_minmax(0,1fr)]` di `panels/walk-in-panel.tsx:141`; tidak ada kelas skala Tailwind yang setara persis dengan `auto minmax(0,1fr)`, perapiannya hal terbuka di [spec.md](spec.md) §8: Dokter, Cabang, Sesi "08.00–12.00 WIB", Tanggal, "Sisa kuota N") → pilih pasien → alert masalah (kuota penuh dengan sesi alternatif, sudah terdaftar) → checklist "Identitas pasien sudah dicek" (wajib) → satu tombol utama "Daftarkan pasien" (nonaktif bila belum ada pasien atau checklist belum dicentang; alasan terlihat).

- Simpan = `POST staff/walk-in` lewat `postJson` (`resources/js/lib/json-post.ts`): sukses `201 {booking}` → ringkasan sukses di panel yang sama ("Pasien terdaftar", badge Terdaftar, "Nomor antrean N", "Daftarkan pasien lain" / "Selesai"); kalender dimuat ulang (`onChanged(id pendaftaran baru)`); kotak baru disorot.
- Galat 422 kapasitas = `Alert` `danger` + sesi alternatif (maksimal 5 tombol); memilih salah satu tidak pindah ke sesi di kalender: panel mengganti `session` pada entri dengan alternatif yang dipilih dan membuka kembali form.
- Isian pasien baru, termasuk NIK dan Tanggal lahir opsional, sama dengan halaman walk-in. Respons 409 pasien mirip membuka dialog "Kemungkinan pasien yang sama" di atas panel ([../01-auth-account/ui.md §5](../01-auth-account/ui.md#5-keadaan)); Esc atau "Kembali" hanya menutup dialog, dan panel beserta isiannya tetap.
- Panel tidak mendeteksi dini "sudah terdaftar" (tidak menerima `activeAppointments`); keadaan itu muncul sebagai galat 422 dari server setelah "Daftarkan pasien". Pembentuk body `walkInPayload` menyalin `payload()` halaman walk-in (hal terbuka [OQ-69](../../09-open-items.md#oq-69) di [09-open-items.md](../../09-open-items.md)). Tanpa wizard dan tanpa langkah.

### 3.14 Panel "Perlu ditangani"

Entri tumpukan `{type: 'needs-attention'}` (`PanelKind` `needs-attention`, data-test `calendar-panel-needs-attention`), dibuka hanya dari tombol "{N} perlu ditangani" ([ui.md](ui.md) §2.2, §2.11; PK-26, D-529). Berdiri sendiri (panel pertama, tombol "×"); fokus kembali ke tombol toolbar saat ditutup.

- **Kepala:** judul "Perlu ditangani" (`h2`, `tabIndex=-1`, fokus awal) ; tanpa subjudul di header (subjudul ada per bagian, 14 px `--muted-foreground`: "Sesi berpasien terdampak perubahan jadwal" dan "Pasien yang tersisa setelah sesi lewat"); tombol "×".
- **Isi:** dibaca dari props kalender terbaru (`needsAttention`, ikut reload periodik, tanpa endpoint): daftar `ul/li` yang sama dengan kartu dashboard ([../04-booking/ui.md](../04-booking/ui.md#27-dashboard-petugas-staffdashboard) butir 1a), baris berlatar `bg-muted` bersudut `rounded-lg`, kalimat sisa bila total melebihi baris. Tombol baris "Buka tanggal" (`outline`, penuh lebar di ponsel, 44 px) memanggil `onOpenAttentionDate(row)`: halaman membuka kalender pada tanggal sesi dan dokter itu lalu menutup panel. Bagian pasien tersisa (PK-38, D-698): satu baris per pasien dengan "Pindah jadwal" (tautan) dan "Tandai Tidak Hadir" (dialog; `onDialogOpenChange` = `onSavingChange` menjeda polling) seperti [../04-booking/ui.md](../04-booking/ui.md#27-dashboard-petugas-staffdashboard) butir 1b: nama pasien 14 px (`font-medium`), dan jarak teks ke tombol 8 px di semua lebar (`xl:gap-2` pada baris menimpa jarak daftar bersama). Tanpa baris di kedua jenis (atau tanpa prop): "Tidak ada lagi yang perlu ditangani."
- Komponen: `panels/needs-attention-panel.tsx`; props tambahan `CalendarPanelsProps.needsAttention` dan `onOpenAttentionDate` (`types/assistant-calendar.ts`).
