# Design 07 — Teks UI & Aksesibilitas

| Metadata | Nilai |
|---|---|
| Status | Baseline v1.0 — 6 November 2026; diselaraskan dengan hasil M12 (D-252..D-263) pada 22 November 2026 (T12.8a); 24 November 2026 — diselaraskan dengan kode `staging` `d37ed82` [D-276]; 30 November 2026 — teks bar atas, bar info, paginasi bernomor, dan pemilih tanggal, teks jumlah daftar dihapus, §5 filter berlabel dan paginasi [D-285..D-299]; 2 Desember 2026 — §5 urutan Tab bar atas dua baris [D-331]; 4 Desember 2026 — §2a kalimat kosong yang diakhiri nama pasien tidak menggandakan titik [D-392 (S3)] |
| Sumber | `[PRD §11.5]`, `[D-01]`, karakter produk di `SOUL.md` bagian B, WCAG 2.1 AA, `[DL-52]` |

## 1. Suara dan nada

Pengguna: pasien segala usia (termasuk lansia dan orang tua yang mendaftarkan anak), serta petugas klinik yang bekerja cepat.

| Prinsip | Benar | Salah |
|---|---|---|
| Kalimat pendek, satu gagasan | "Kuota sesi ini sudah penuh." | "Mohon maaf, dikarenakan kapasitas sesi yang Anda pilih telah mencapai batas maksimum, maka…" |
| Sapaan "Anda", sopan tanpa berlebihan | "Password Anda berhasil diubah." | "Selamat!! Password kamu udah ganti 🎉" |
| Tidak menyalahkan pengguna | "Nomor HP atau password salah." (pesan netral 07-security §2) | "Anda salah memasukkan password." |
| Katakan apa yang terjadi **dan** apa yang bisa dilakukan | "Sesi ini sudah penuh. Pilih sesi lain di bawah." | "Error 422." |
| Istilah dari glossary, konsisten di semua layar | "Pendaftaran", "Menunggu Persetujuan", "No. RM" | Campur "booking/appointment/reservasi" di teks UI |
| Bahasa Indonesia baku sehari-hari; istilah teknis diterjemahkan | "Kode verifikasi", "Masuk", "Keluar" | "OTP code", "Login", "Logout" (kecuali kata yang sudah umum: "password") |
| Tanpa emoji, tanpa tanda seru beruntun | "Pendaftaran terkirim." | "Pendaftaran terkirim!!! ✅" |

Istilah "booking" dipakai **di kode dan dokumen teknis**; teks UI memakai **"pendaftaran"**.

## 2. Kata baku tombol dan aksi

| Aksi | Teks tombol | Jangan |
|---|---|---|
| Mendaftar ke sesi (pasien) | Daftar | Book, Submit, Kirim |
| Mendaftarkan pasien (petugas) | Daftarkan pasien | Simpan |
| Pintasan ke walk-in (kepala halaman `staff/patients/index`; hanya bila `auth.user.can_walk_in`, tidak untuk dokter [D-266]) | Daftar walk-in | Tambah pasien |
| Menyimpan form | Simpan | OK, Submit |
| Menutup dialog tanpa aksi | Kembali | Batal (rancu dengan "batalkan pendaftaran"), Tidak |
| Membatalkan pendaftaran `registered` | Batalkan pendaftaran | Hapus |
| Menarik pendaftaran `pending_approval` | Tarik pendaftaran | Batal |
| Mengubah jadwal | Ubah jadwal | Reschedule |
| Persetujuan | Setujui / Tolak | Approve / Reject, Terima |
| Antrean | Check-in · Panggil · Selesai · Tandai Tidak Hadir · Pulihkan ke antrean · Atur urutan | Proses, Next |
| Masuk/keluar | Masuk · Keluar | Login, Logout, Sign in |
| Mencari di daftar [D-287, D-291] | Tanpa tombol: kolom cari otomatis (label `sr-only`, ikon cari, placeholder). ~~Cari (label tombol kolom cari)~~ dihapus dari semua daftar; satu-satunya tombol "Cari" yang tersisa ada di pencarian pasien halaman walk-in (pemilih pasien, bukan daftar) | Temukan, Go, Filter |
| Mengosongkan cari dan filter [D-291] | Reset (tombol `ghost` berikon X di bar atas, hanya bila cari atau filter aktif) | Hapus, Bersihkan, Hapus filter |
| Halaman daftar [D-304; ~~Sebelumnya · Berikutnya · Ke halaman N, D-294~~ diganti] | Ke halaman pertama/sebelumnya/berikutnya/terakhir · Halaman x dari y | Prev/Next, Lanjut |
| Jumlah baris per halaman (baris atas tabel, D-331) dan rentang (baris bawah) [D-286, D-291] | Baris per halaman · "1–10 dari 46" | Tampilkan N entri, Page size |
| Filter pilihan di bar atas [D-291] | "{label}: {nilai}" di pemicu, mis. Dokter: Semua | Label terpisah di atas pemicu |
| Pemilih tanggal [D-292] | Tanggal: {nilai} · Pilihan cepat · Hari ini · Besok · N hari terakhir · Kustom · Hapus tanggal · Semua tanggal | Reset tanggal, Pilih tanggal |
| Ringkasan pasien `staff/patients/show` [D-340, D-342] | Judul blok panel: Identitas · Kontak & akun. Judul kartu: Pendaftaran mendatang · Kunjungan terakhir. Tautan: Lihat semua kunjungan. `aria-label` menu bagian: Bagian pasien | Detail pasien, Riwayat terakhir, Lihat semua (tanpa objek), Tidak ada data |
| Teks panjang di sel | Tampilkan selengkapnya · Tampilkan lebih sedikit | Selengkapnya, Lihat semua |
| Odontogram (layar detail gigi) | Grafik (kembali ke grafik) · Kosongkan · Batal · Terapkan (mengubah draf, belum menyimpan) · Sembunyikan/Tampilkan (legenda) | Simpan di layar detail (Simpan hanya pada tombol tab, `04` §12.5) |
| Ekspor | Ekspor PDF · Ekspor Excel (XLSX) · Ekspor CSV | Download |
| Menutup sheet/toast | Dialog dan sheet: Tutup (ikon ×, teks tersembunyi "Tutup" untuk pembaca layar). Toast: tombol tutup bawaan Sonner, label masih "Close toast" (`04-components.md` §9.1 catatan). | — |
| Sidebar (tombol ikon, `aria-label` + tooltip) [D-46] | Desktop: Ciutkan menu · Lebarkan menu. Ponsel/tablet: Buka menu (judul sheet tersembunyi: "Menu") | Toggle sidebar |
| Menu bersarang (tombol chevron induk) [D-262] | Buka submenu {nama induk} · Tutup submenu {nama induk} (mis. "Buka submenu Jadwal"), `aria-label` pada tombol chevron | Expand, Collapse, Toggle |
| Badge hitungan di item menu [D-122, D-262] | `aria-label` tautan: "{nama item}, {N} menunggu" (hanya bila N > 0); induk tertutup memakai jumlah anaknya | "{N} baru", "{N} pending" |
| Menu avatar [D-262, D-264] | Pengaturan akun · Keluar; di kerangka pasien ponsel hanya Keluar | Profil, Logout, Sign out |

Tombol berisi **kata kerja + objek** bila objeknya tidak jelas dari konteks ("Batalkan pendaftaran", bukan "Ya").

### 2a. Kolom cari, paginasi, dan kalimat kosong [D-255]

Pola (komponen: `04` §7.4–§7.6) [D-287, D-288, D-291, D-294]: **tanpa tombol "Cari"** (cari otomatis 300 ms; Enter mengirim langsung); kolom cari berikon dengan label `sr-only` (kolom "Label" di tabel di bawah = nama aksesibel, tidak tampil) dan placeholder; rentang paginasi "1–10 dari 32" tanpa kata benda, di kiri baris bawah tabel [D-304; ~~di bar info di atas tabel~~ diganti]; "Baris per halaman" di kiri baris atas tabel dan "Cari" di kanannya [D-331]; **tanpa teks jumlah berkata benda di atas daftar** ("32 pasien", "{n} pendaftaran", "{n} sesi", "{n} catatan", "{n} pengguna", "{n} lampiran/kunjungan/jadwal kontrol" di tab dan panel dihapus; `{id}-count` hilang); `aria-label` nav paginasi "Halaman daftar {objek}". **Tidak disentuh:** "{n} lampiran" di detail kunjungan pasien (`components/visits-history/patient-visit-file-list.tsx:37`, D-192; bukan daftar Data Table). Kalimat saat kata kunci tidak cocok: "Tidak ada {objek} yang cocok. Periksa kata kunci." Kalimat saat belum ada data: "Belum ada …" (§4 pola Kosong). Teks tiap halaman (sumber: kode, T12.8a):

| Halaman | Label | Placeholder | Kalimat tanpa hasil | `aria-label` paginasi |
|---|---|---|---|---|
| `staff/patients/index` | Cari pasien | Nama, nomor HP, No. RM, atau NIK | Pasien tidak ditemukan. Periksa ejaan atau Daftarkan walk-in (tautan, bila boleh) / Pasien tidak ditemukan. Periksa ejaan kata kunci. | Halaman daftar pasien |
| `staff/patients/show` tab Kunjungan | Cari kunjungan | Dokter atau cabang | Kunjungan tidak ditemukan. Periksa ejaan kata kunci. | Halaman kunjungan pasien |
| tab Lampiran | Cari lampiran | Nama berkas atau dokter | Lampiran tidak ditemukan. Periksa ejaan kata kunci. | Halaman lampiran pasien |
| tab Kontrol | Cari jadwal kontrol | Nama dokter | Jadwal kontrol tidak ditemukan. Periksa ejaan kata kunci. | Halaman jadwal kontrol pasien |
| `patient/visits/index` | Cari riwayat kunjungan | Anggota keluarga, dokter, atau cabang | Riwayat kunjungan tidak ditemukan. Periksa ejaan kata kunci. | Halaman riwayat kunjungan |
| `patient/follow-ups/index` | Cari jadwal kontrol | Anggota keluarga, dokter, atau cabang | Jadwal kontrol tidak ditemukan. Periksa ejaan kata kunci. | Halaman jadwal kontrol |
| `admin/users` | Cari pengguna | Nama atau nomor HP | Tidak ada pengguna yang cocok. Periksa kata kunci atau pilih Semua role. | Halaman daftar pengguna |
| `admin/branches` | Cari cabang | Nama atau alamat cabang | Tidak ada cabang yang cocok. Periksa kata kunci. | Halaman daftar cabang |
| `admin/doctors` | Cari dokter | Nama dokter | Tidak ada dokter yang cocok. Periksa kata kunci. | Halaman daftar dokter |
| `admin/consent-texts` | Cari teks persetujuan | Judul atau nomor versi | Tidak ada versi yang cocok. Periksa kata kunci. | Halaman daftar versi teks persetujuan |
| `admin/whatsapp` | Cari pengiriman | Status atau kode galat | Tidak ada pengiriman yang cocok. Periksa kata kunci. | Halaman daftar pengiriman OTP |
| `admin/audit-log` (kolom cari = filter pelaku `causer`, bukan `q`) | Pengguna | Nama pengguna | Tidak ada catatan yang cocok. Periksa filter atau pilih Semua jenis log. | Halaman daftar catatan audit |
| `staff/sessions/index` | Cari | Cari nama dokter atau cabang | Tidak ada sesi yang cocok. Periksa kata kunci. | Halaman daftar sesi |
| `staff/delegations/index` (dokter) | Cari | Cari nama asisten atau cabang | Tidak ada delegasi yang cocok. Periksa kata kunci. / Tidak ada permintaan yang cocok. Periksa kata kunci. | Halaman daftar delegasi · Halaman daftar permintaan delegasi |
| `staff/delegations/index` (asisten) | Cari | Cari nama dokter atau cabang | idem | Halaman daftar delegasi · Halaman daftar permintaan saya |
| `staff/assistants/index` | Cari | Cari nama asisten atau cabang | Tidak ada asisten yang cocok. Periksa kata kunci. / Tidak ada undangan yang cocok. Periksa kata kunci. | Halaman daftar asisten · Halaman daftar undangan |
| `staff/schedules/index` | Cari | Cari nama dokter atau cabang (rutin) · Cari alasan, nama dokter, atau cabang (pengecualian) | Tidak ada jadwal yang cocok. Periksa kata kunci. / Tidak ada pengecualian yang cocok. Periksa kata kunci. | Halaman daftar jadwal rutin · Halaman daftar pengecualian |
| `admin/tooth-conditions` (tanpa kolom cari dan paginasi) | — | — | Belum ada kondisi gigi. Tambah kondisi agar dokter bisa mengisi odontogram. | — |
| `staff/visits/show` tab Lampiran (tanpa cari dan paginasi, judul "Lampiran kunjungan") | — | — | Belum ada lampiran untuk kunjungan ini. | — |
| `staff/visits/show` tab Kontrol (tanpa cari dan paginasi, judul "Jadwal kontrol") | — | — | Belum ada jadwal kontrol untuk kunjungan ini. | — |
| `staff/visits/show` "Riwayat kunjungan dari dokter lain" (tanpa cari dan paginasi; hanya dirender bila ada riwayat) | — | — | — | — |
| `staff/reports/index` tabel laporan (tanpa kolom cari) | — | — | Belum ada kunjungan selesai pada rentang ini. (per dokter dan per cabang) · Tidak ada data (tindakan terbanyak) | — |
| `staff/approvals/index` | Cari | Cari nama pasien atau No. RM | Tidak ada pendaftaran yang cocok. Periksa kata kunci. | Halaman daftar persetujuan |
| `staff/change-requests/index` | Cari | Cari nama pasien, No. RM, atau pengaju | Tidak ada permintaan perubahan yang cocok. Periksa kata kunci. | Halaman daftar permintaan perubahan |

**Kalimat kosong yang diakhiri nama pasien [D-392 (S3)]:** kalimat "Belum ada kunjungan/lampiran/jadwal kontrol untuk {nama pasien}." (kartu Ringkasan "Kunjungan terakhir" dan tab Kunjungan, Lampiran, Kontrol di `staff/patients/show`) ditutup satu titik. Bila nama pasien **sudah berakhir titik** (gelar atau singkatan, mis. "Budi Santoso, S.E."), kalimat **tidak ditambah titik lagi** ("…untuk Budi Santoso, S.E." dan bukan "…S.E.."); nama lain tetap diakhiri titik ("…untuk Siti Aminah."). Satu pembantu bersama (`sentenceEndingWithName`, `components/patients/patient-options.ts`) dipakai semua kalimat berpola ini di halaman profil pasien; kalimat yang menyebut nama di tengah ("Permintaan perubahan catatan medis untuk {nama} mengalami konflik. …") tidak terkena.

**Segmen daftar `staff/assistants` (ponsel, <768px) [D-330]:** kontrol `aria-label` **"Tampilkan daftar"** berisi dua item **"Asisten (n)"** dan **"Undangan (n)"** (`n` = jumlah hasil daftar itu, ikut hasil cari). Judul seksi "Asisten" dan "Undangan" tetap ada tetapi hanya terbaca pembaca layar di ponsel (`sr-only`) karena segmen sudah menyebut namanya; terlihat mulai 768px.

**Tab `staff/delegations` [D-333, mengganti segmen ponsel dan tombol "Detail" D-332]:** dua tab bergaris di semua lebar (`role="tablist"` bernama "Daftar delegasi", Radix `@radix-ui/react-tabs`): "Delegasi" dan "Permintaan"; tab aktif `aria-selected="true"` dan panelnya (`role="tabpanel"`) bernama oleh tabnya; panel tab tidak aktif kosong. Panah kiri/kanan memindahkan fokus antartab (roving tabindex Radix); **panel `tabIndex={-1}` (R6) sehingga Tab dari tab aktif langsung menuju kolom cari panelnya** (`#delegation-search` / `#delegation-request-search`). **Pil merah** `aria-hidden` (angka tidak dibaca dua kali), **di dalam pemicu tab** sehingga area klik dan cincin fokus mencakup pil [R6]: angka masuk nama tab — "Delegasi, {n} segera berakhir" (delegasi Aktif berakhir ≤24 jam) dan "Permintaan, {n} menunggu"; tanpa angka (0) nama tab hanya "Delegasi"/"Permintaan". Kontras pil: `bg-destructive` dengan `text-primary-foreground` (periksa di `design/02` §kontras). Target fokus cadangan sesudah aksi (Cabut, Setujui, Tolak) = pemicu tab (`delegations-tab-delegasi` / `delegations-tab-permintaan`, D-87). Kalimat kosong Permintaan dokter: "Belum ada permintaan delegasi." (tanpa cari) atau "Tidak ada permintaan yang cocok. Periksa kata kunci." (dengan cari).

### 2b. Data Table: urut, pilih baris, bar atas, baris bawah paginasi, dan pemilih tanggal [D-265, D-286, D-287, D-291, D-292, D-304]

Teks komponen (`components/data-table/data-table-text.ts`, satu berkas; komponen `04` §7.1a):

| Elemen | Teks |
|---|---|
| Label pilihan urut di ponsel (<768px) | Urutkan menurut |
| Pilihan pertama | Urutan bawaan |
| Pilihan per kolom | {judul}, menaik · {judul}, menurun |
| `aria-label` tombol judul kolom (≥768px) | Urutkan {judul} |
| `aria-label` kotak pilih di judul | Pilih semua baris di halaman ini |
| `aria-label` kotak pilih per baris | Pilih {nama baris} |
| Ringkasan di bawah tabel | {n} dari {m} baris dipilih |

Teks bar atas dan baris bawah paginasi (`data-table-text.ts`; komponen `04` §7.4–§7.5a). Semua disalin dari kode:

| Elemen | Teks |
|---|---|
| Tombol bar atas yang mengosongkan cari dan filter (hanya bila cari atau filter aktif) | Reset |
| Nama aksesibel kolom cari (label `sr-only`) | per halaman, §2a (mis. "Cari pasien", "Cari") |
| Indikator memuat di dalam kolom cari (`aria-label` spinner) | Memuat hasil |
| Pemicu filter pilihan | {label}: {nilai}, mis. Dokter: Semua · Cabang: Semua · Role: Semua · Jenis log: Semua · Status: Semua · Sumber: Semua |
| Nilai "semua" di pemicu | Semua |
| Pilihan pertama di daftar filter | Semua dokter · Semua cabang · Semua role · Semua jenis log · Semua status · Semua sumber |
| Rentang di kiri baris bawah [D-304] | 1–10 dari 46 (halaman kosong atau di luar batas: 0 dari 46) |
| Label pilihan jumlah baris | Baris per halaman (pilihan 10, 20, 25, 30, 40, 50) |
| Tombol paginasi (`aria-label`; ikon `« ‹ › »`, tanpa teks tampil) | Ke halaman pertama · Ke halaman sebelumnya · Ke halaman berikutnya · Ke halaman terakhir |
| Teks halaman di baris bawah (semua lebar) | Halaman {x} dari {y} |
| ~~Teks tombol paginasi (mulai 640px) "Sebelumnya · Berikutnya", `aria-label` "Ke halaman {N}", elipsis "Halaman lainnya"~~ | dihapus D-304 (tanpa nomor halaman) |
| Elipsis (teks `sr-only`) | Halaman lainnya |

Teks pemilih tanggal (`components/date-range-filter.tsx`, `date-picker-filter.tsx`; komponen `04` §7.5b):

| Elemen | Teks |
|---|---|
| Pemicu | Tanggal: {nilai}; nilai = nama pilihan cepat, rentang "1 Nov – 12 Nov 2026" (tahun berbeda "28 Des 2026 – 3 Jan 2027"), satu hari "12 Nov 2026", atau "Semua tanggal" |
| Nilai tanpa tanggal (filter tidak wajib) | Semua tanggal |
| Judul grup pilihan cepat (`aria-label`) | Pilihan cepat |
| Pilihan cepat rentang (Audit log, Laporan) | Hari ini · 7 hari terakhir · 14 hari terakhir · 30 hari terakhir · 90 hari terakhir · Kustom |
| Pilihan cepat satu tanggal (Persetujuan, Sesi) | Hari ini · Besok |
| Tombol di bawah kalender (hanya bila ada nilai dan filter tidak wajib) | Hapus tanggal |
| Kalimat bantuan setelah tanggal pertama diklik (`aria-live="polite"`) | Pilih tanggal akhir, atau klik tanggal yang sama untuk satu hari. |

Label filter per halaman (teks di pemicu = "{label}: {nilai}"): Persetujuan = Dokter, Cabang, Tanggal; Sesi = Tanggal (wajib), Dokter, Cabang; Pengguna = Role; Audit log = Jenis log, Tanggal (pasangan `date_from`/`date_to`) dan kolom cari "Pengguna"; Laporan = Periode (Hari · Minggu · Bulan, segmen yang tetap terlihat), Tanggal (wajib), Cabang, Dokter, Status, Sumber. Teks lama yang **dihapus**: tombol "Cari" pada semua kolom cari daftar, "Tanggal mulai" dan "Tanggal akhir" (tidak lagi tampil di halaman; tetap di berkas ekspor dari server), kalimat bantuan "Isi kedua tanggal untuk memakai rentang." dan "Hapus filter", dan semua teks jumlah daftar (§2a).

`{nama baris}` (`getRowLabel` per halaman; nama aksesibel kotak pilih). **Hanya halaman yang punya kotak pilih (aksi massal): Persetujuan dan Antrean.** Pasien, Permintaan perubahan, Sesi, Asisten (dan Undangan), Delegasi (keempat tabelnya: dua untuk dokter, dua untuk asisten), dan Audit log tanpa kotak pilih sehingga tanpa `getRowLabel` dan tanpa ringkasan "{n} dari {m} baris dipilih" [D-271 (4)]:

| Halaman / tabel | `getRowLabel` → "Pilih …" |
|---|---|
| `staff/queue`, `staff/approvals` | nama pasien → "Pilih {nama pasien}" |

- Judul kolom yang dapat diurutkan wajib teks (dipakai tombol, `aria-label`, dan pilihan ponsel). Kolom Aksi bersifat `sr-only` ("Aksi").
- Keadaan kosong **semua tabel daftar** (Data Table, §7.1a) dan tabel laporan [D-273, D-285, menggantikan "menggantikan tabel dan paginasi"]: teks di §2a tampil di dalam satu baris isi tabel (`TableEmpty`, rata tengah juga di ponsel [D-290]); judul kolom tetap tampil; **baris bawah paginasi selalu tampil** pada tabel berpaginator [D-290], tidak hanya bila halaman melewati batas. Tidak ada teks baru: tiap halaman sudah membedakan "belum ada data" dan "tidak ada yang cocok" (delegasi permintaan dan antrean hanya punya satu kalimat karena seksinya hanya tampil bila ada isi / satu sesi).

- Aturan `q`: halaman pasien, riwayat, dan kontrol 2–150 karakter (pesan "Ketik minimal 2 huruf."); semua daftar lain 0–100 (boleh kosong); `%`, `_`, `\` dianggap teks. Batas diberi `maxLength` di kolom (`04` §7.5).
- **Teks tombol "Tampilkan selengkapnya"/"Tampilkan lebih sedikit"** hanya muncul bila teks terpotong (`04` §7.6).
- **`[TERBUKA]` dua gaya kalimat dan label.** (1) Kalimat tanpa hasil: halaman pasien, riwayat, dan kontrol "… tidak ditemukan. Periksa ejaan kata kunci." (jalur F1), halaman lain "Tidak ada … yang cocok. Periksa kata kunci." (jalur F2). (2) Label/placeholder: jalur F1 dan F2a memakai label bersebutan objek ("Cari pasien") dan placeholder tanpa kata "Cari"; jalur F2b memakai label "Cari" dan placeholder berawalan "Cari …". Dokumen ini mencatat keadaan kode apa adanya dan tidak memilih satu gaya; butuh keputusan bila ingin diseragamkan. Label `aria-label` paginasi juga belum satu pola (mis. "Halaman kunjungan pasien" dan "Halaman daftar pasien").

### 2c. Aksi massal baris terpilih [D-271]

Teks di `components/appointments/selected-appointments-text.ts`, `approval-selected-actions.tsx`, `components/queue/queue-selected-actions.tsx`; pesan hasil di `lang/id/{appointments,queue,validation}.php`. Komponen: `04` §7.1a "Bilah aksi pilihan".

| Elemen | Persetujuan | Antrean |
|---|---|---|
| Nama bilah (`aria-label` region) | Aksi untuk baris yang dipilih | sama |
| Teks bilah | {n} dipilih | sama |
| Tombol di bilah | Setujui yang dipilih | Tandai tidak hadir |
| Judul dialog | Setujui {n} pendaftaran? | Tandai {n} pasien tidak hadir? |
| Kalimat akibat | Pendaftaran yang tidak dapat disetujui akan dilewati dan dilaporkan. | Kuota sesi tetap terpakai. Pasien yang tidak dapat ditandai akan dilewati dan dilaporkan. |
| Tombol dialog | Kembali · Setujui | Kembali · Tandai Tidak Hadir |
| Toast semua berhasil (`success`) | {n} pendaftaran disetujui. | {n} pasien ditandai tidak hadir. |
| Toast sebagian (`warning`) | {n} pendaftaran disetujui, {m} dilewati. Alasan: {alasan (jumlah); alasan (jumlah)} | {n} pasien ditandai tidak hadir, {m} dilewati. Alasan: … |
| Toast tidak ada yang berhasil (`warning`) | Tidak ada pendaftaran yang disetujui. {m} dilewati. Alasan: … | Tidak ada pasien yang ditandai tidak hadir. {m} dilewati. Alasan: … |

- **Alasan dilewati** memakai pesan galat Action satu-satu yang sudah ada, tanpa teks aturan baru (mis. status tidak lagi boleh diproses [D-48], sesi sudah ditutup, jadwal lama sudah berjalan), dikelompokkan per teks dengan jumlahnya. Id yang tidak ada **atau** di luar cakupan/izin pengguna mendapat **satu alasan yang sama**, agar keberadaan data tidak bocor: "Pendaftaran tidak ditemukan atau tidak dapat diproses."
- Galat validasi permintaan (daftar kosong, lebih dari 20 id, id ganda): alert danger di dalam dialog; atribut Indonesia "pendaftaran yang dipilih".
- Kata baku: "yang dipilih" (bukan "terpilih") pada tombol; "dilewati" (bukan "gagal") untuk baris yang tidak diproses; tidak ada tombol "Tolak" atau "Pulihkan" massal [D-271 butir 1].
- Aksesibilitas: bilah = region bernama (bukan live region, D-158); dialog: fokus awal di "Kembali", Esc menutup, fokus kembali ke pemicu atau (bila pemicu hilang) ke total/kotak "Pilih semua"; tombol aksi `disabled` + `Spinner` saat memproses; hasil diumumkan lewat toast (live region Sonner, §9).

### 2d. Kalender sesi asisten, wizard, dan panel [D-306..D-311]

Teks di **dua berkas** (pola `data-table-text.ts`) agar K dan P tidak bertabrakan [R0 S1]: **`components/assistant-calendar/calendar-text.ts` (milik K)** untuk baris sampai "Galat memuat" di tabel (toolbar, header kolom, blok sesi, kartu, ruang kosong, Tidak tersedia/Cuti, garis waktu, kosong, galat memuat); **`components/assistant-calendar/panels/panel-text.ts` (milik P)** untuk baris "Panel detail" sampai "Tombol tutup panel" (detail, dropdown, dialog, wizard, stepper, riwayat, walk-in). Teks server (`status_label`, `source_label`, `source_short_label`, `walk_in.reason`, `actions.complete_reason`) **tidak** ditulis ulang di berkas mana pun. Komponen: `04` §14–§19. Format jam/tanggal: §3.

| Elemen | Teks |
|---|---|
| `h1`/`<title>`/breadcrumb | Dashboard |
| Jumlah di toolbar | "{n} janji temu" (angka `tabular-nums`; `aria-live="polite"`, diumumkan hanya saat angka berubah karena polling; R0 W2) |
| Tombol hari ini | Hari ini |
| Panah | `aria-label`: "Hari sebelumnya" · "Hari berikutnya" (Week: "Pekan sebelumnya" · "Pekan berikutnya") |
| Pemilih tanggal | Label "Tanggal" (mengikuti §2b) |
| Segmen tampilan | Hari · Minggu (`aria-label` grup "Tampilan kalender"; `ToggleGroup type="single"` Radix berperan **`radiogroup`** dengan item `radio`, bukan `group`; diterima orchestrator 1 Des 2026, K#8) |
| Filter dokter | "Dokter: Semua" · pilihan "Semua dokter". **Di Week pilihan itu tetap muncul** (komponen bersama dipakai apa adanya) tetapi memilihnya kembali ke dokter pertama dan pemicu menampilkan nama dokter terpilih (`04` §14.2; keputusan orchestrator 1 Des 2026, dicatat sebagai bagian D-311). **v2 ponsel (<768px, D-319 (7), D-324):** pemilih dokter **tanpa** pilihan "Semua dokter" (`ui/select` kit) |
| Header kolom dokter | "Pasien hari ini: {n}" (Week: "{n} pasien") |
| Blok sesi (`aria-label`) | "Sesi {jam}–{jam} {singkatan zona cabang}, {doctor_name}, {cabang}, terisi {n} dari {m}" — **`{doctor_name}` dipakai apa adanya dari server** (`display_name`; data demo sudah berawalan "drg.", mis. "Sesi 09.00–12.00 WIB, drg. Rina, Cabang Utama, terisi 3 dari 5"); frontend **tidak** menambah "drg." karena akan menjadi "drg. drg." (`calendar-text.ts:59-67`; keputusan orchestrator 1 Des 2026, dicatat sebagai bagian D-311; K#6) — singkatan zona dari `zoneAbbreviation(branch_timezone)` (`lib/format-date.ts:238`; WIB/WITA/WIT), **bukan** "WIB" tetap [R0 S7] |
| Isi blok (gulir) | `aria-label` "Pasien sesi {jam}–{jam}" |
| Kartu pasien (`aria-label`) | "No. {n}, {nama pasien}, {status_label}" — contoh "No. 3, Budi Santoso, Terdaftar" (+ ", {sumber}" bila ruang; sumber tetap terlihat sebagai chip) |
| Chip sumber (kartu) | `source_short_label` dari server: "Online" · "Langsung" (label lengkap "Langsung (petugas)" hanya di panel detail, `source_label`; D-312 U3 (4)) |
| Ruang kosong yang bisa diklik | "Daftarkan pasien (sisa {n})" (`aria-label`: "Daftarkan pasien walk-in di sesi {jam}–{jam}, sisa kuota {n}") |
| Ruang kosong tidak bisa (alasan, 12px) | "Kuota penuh." · "Sesi sudah ditutup." · "Sesi sudah selesai." · "Anda tidak punya izin mendaftarkan pasien langsung." (dari `walk_in.reason` server; tanpa "dibatalkan": sesi `cancelled` tidak dikirim) |
| Blok tidak tersedia | "Tidak tersedia" · tanpa sesi seharian "Tidak ada sesi" · cuti "Cuti · {cabang}" + alasan (`aria-label` "Cuti {cabang}: {alasan}") |
| Garis waktu sekarang | Tanpa teks bacaan (dekoratif); bubble = jam "14.32" |
| Kosong | "Belum ada dokter yang Anda tangani." · "Tidak ada sesi pada tanggal ini." |
| Galat memuat | "Gagal memuat kalender. Periksa koneksi internet." + "Muat ulang" (indikator kesegaran, `04` §6) |
| Panel detail: judul/tombol | Judul "Detail Pendaftaran" · tutup "Tutup" · "Isi catatan pemeriksaan" (sudah ada isi: **"Edit catatan pemeriksaan"** + centang, tombol hijau) · "Buka halaman kunjungan" · **"Selesai"** (tombol besar terpisah; keterangan di bawahnya = `actions.complete_reason` server) · rel ikon "Riwayat kunjungan", "Lampiran", "Profil pasien" |
| Panel detail: bantuan | "Catatan pemeriksaan bisa diisi setelah pasien dipanggil." |
| Panel detail: galat | "Gagal memuat detail pendaftaran." + "Coba lagi"; toast 404 "Pendaftaran tidak ditemukan." |
| Dropdown status | "Check-in" · "Panggil" · "Tandai Tidak Hadir" · "Pulihkan ke antrean" · "Batalkan pendaftaran" (kata sama dengan antrean, `04` §7.3); "Selesai" **tidak** di dropdown (tombol terpisah, D-312 U3 (3)) |
| Dialog batal (ditulis khusus di `panels/status-confirm-dialog.tsx`, P#5) | Judul "Batalkan pendaftaran {nama}?" · kalimat "Kuota sesi akan dibuka untuk pasien lain." · field "Alasan pembatalan" (wajib) · "Kembali" · "Batalkan pendaftaran" (`04` §8.1) |
| Wizard: judul | Catatan Pemeriksaan |
| Stepper | Label **"LANGKAH {n}"** (sumber teks "Langkah {n}" ditampilkan kapital lewat `uppercase`; pengecualian label kapital khusus stepper, D-312 U1, `02` §6.2) · judul "Keluhan & Pemeriksaan" · "Diagnosis & Tindakan" · "Obat & Lampiran" · "Ringkasan & Visibilitas" · `aria-label` daftar "Langkah catatan pemeriksaan" · teks tersembunyi lingkaran selesai "selesai" |
| Kotak info | `direct` (tanpa `request_fields`): "Isian diambil dari catatan yang sudah tersimpan. Perubahan Anda langsung disimpan sesuai delegasi dokter." · `direct` (dengan `request_fields`): "Isian diambil dari catatan yang sudah tersimpan. Perubahan pada bagian yang didelegasikan langsung disimpan; bagian lain dikirim ke dokter sebagai permintaan." · `request_change`: "Isian diambil dari catatan yang sudah tersimpan. Perubahan Anda dikirim ke dokter sebagai permintaan dan menunggu persetujuan." |
| Alert `unavailable` | Judul "Catatan belum bisa disimpan" · "Catatan pemeriksaan belum dibuat dokter. Minta dokter mengisinya atau memberi delegasi." + tautan "Buka halaman kunjungan" |
| Field | Keluhan · Hasil pemeriksaan · Diagnosis · Tindakan · Obat/resep · Ringkasan pemeriksaan · Rekomendasi perawatan (label dari server, `MedicalRecordField::label`) · bagian `request_fields` yang berubah: bantuan "Dikirim ke dokter sebagai permintaan." + badge "Menunggu dokter" · di luar `direct_fields` dan `request_fields`: "Hanya-baca." |
| Langkah 2 | Tombol "Lihat riwayat kunjungan" |
| Langkah 3 | "Lampiran" · "Tampil ke pasien" / "Tidak tampil ke pasien" · "Pilih berkas" (bantuan memakai konstanta `UPLOAD_HELP` yang sama dengan halaman kunjungan, "… Maksimal 10 MB per file …", `medical-files/medical-file.ts`, karena batas `clinic.medical_file_max_kilobytes` tidak dikirim ke panel; bentuk kalimat sedikit beda dari "JPG, JPEG, PNG, atau PDF, maksimal {n} MB"; diterima orchestrator 1 Des 2026, P#7) · tanpa izin: "Anda tidak punya izin mengelola lampiran." |
| Langkah 4 | "Visibilitas" · sakelar "Tampilkan ke pasien" · tanpa izin: "Anda tidak punya izin mengatur visibilitas." · "Alasan perubahan" (wajib; **hanya bila ada bagian `request_fields` yang berubah**, di mode `direct` maupun `request_change`) |
| Footer | Batal · Sebelumnya · Lanjut · Simpan (kata baku §2: "Kembali" hanya untuk menutup dialog; di footer wizard "Batal" berarti menutup wizard) |
| Dialog buang isian | Judul "Buang isian yang belum disimpan?" · "Perubahan pada catatan pemeriksaan {nama} tidak akan disimpan." · "Kembali" · "Buang" |
| Toast sukses (flash server, §4) | `PATCH`: "Catatan pemeriksaan {nama} disimpan." (`medical-records.saved`) · permintaan: permintaan perubahan terkirim (`medical-records.change_request_submitted`); simpan campuran memunculkan keduanya |
| Ringkasan simpan (`Alert` info di panel detail) | "Tersimpan: {bagian}. Menunggu persetujuan dokter: {bagian}." (bagian kosong dihilangkan; label bagian dari `wizard.fields[].label`) |
| Gagal sebagian (`Alert` danger di wizard) | "Perubahan langsung sudah tersimpan, tetapi permintaan perubahan belum terkirim. {galat}" |
| Akses hilang (toast `error`) | 404 "Anda tidak lagi punya akses ke pendaftaran ini." · 403 saat **simpan catatan** "Anda tidak punya izin menyimpan catatan ini." · 403 pada **aksi status** (check-in, panggil, batal, dan lainnya) memakai teks 404 "Anda tidak lagi punya akses ke pendaftaran ini." (`panels/panel-visit.ts:11-19`; keputusan orchestrator 1 Des 2026, P#6) |
| Panel riwayat | Judul "Riwayat Kunjungan" · bagian kosong tidak tampil · "Catatan kunjungan ini belum diisi." · "Belum ada kunjungan sebelumnya." · "Gagal memuat riwayat kunjungan." + "Coba lagi" · tautan "Buka kunjungan" |
| Panel walk-in | Judul "Daftarkan pasien" · tombol "Daftarkan pasien" · sukses "Pasien terdaftar" + "Daftarkan pasien lain" · "Selesai" (teks lain mengikuti `05`) |
| Tombol tutup panel | "Tutup" (panel pertama) · "Tutup panel" (panel bertumpuk, ikon `>`) |

- Tanpa "BREAK TIME"/"Payment"/"Send Reminder" (D-310). Tidak ada istilah Inggris di UI.
- Teks mode wizard dan flag aksi berasal dari server (`03` §2.2); frontend tidak menurunkan aturan sendiri.

**Teks v2 kalender asisten [D-313..D-321, 1 Des 2026]** — tambahan dan pengganti baris tabel di atas; teks K di `calendar-text.ts`, teks P (dialog Pindahkan, panel daftar sesi, kaki pending) di `panels/panel-text.ts`. Baris di atas yang **diganti**: "Blok sesi (`aria-label`)" (kini pita), "Isi blok (gulir)" (dihapus, tanpa gulir, D-313), "Kartu pasien" (kini kotak), "Chip sumber (kartu)" (tidak tampil di kotak, D-318), "Ruang kosong yang bisa diklik" (teks tampak "Daftarkan"), "Ruang kosong tidak bisa" (teks alasan server tampak **saat hover pita atau fokus di dalam pita**, di tempat yang sama dengan "Daftarkan", dan selalu ada di `title`/`aria-label` pita; sama dengan `04` §14.4; keputusan user 1 Des 2026, D-318 mengganti sebagian D-309), "Galat memuat" (sebaris, D-319).

| Elemen | Teks |
|---|---|
| `h1` | "Dashboard" (`sr-only`, D-319) |
| Tombol menunggu (toolbar) | "{n} menunggu" · `aria-label` "{n} pendaftaran menunggu persetujuan, buka Persetujuan" (D-315) |
| Tanggal sebagai judul | "Selasa, 1 Desember 2026" (Week: "30 Nov – 6 Des 2026") · `aria-label` "Tanggal: {tanggal lengkap}, ubah tanggal" |
| Kesegaran sebaris (varian `inline`) | Segar "Diperbarui {HH.MM.SS}" · basi "Belum diperbarui sejak {HH.MM}" · basi tanpa data "Data belum dapat dimuat" · tautan "Muat ulang" (D-319) |
| Label pita | "{jam}–{jam} · {terisi}/{kapasitas}" (mis. "09.30–10.00 · 5/5") |
| Label kiri sesi [D-372] | "{jam mulai} · {terisi}/{kapasitas}" (mis. "16.00 · 5/5"; + singkatan zona bila zona cabang beda dari sumbu), bila kepala di atas tidak muat |
| Pita (`aria-label`, juga `title`) | "Sesi {jam}–{jam} {singkatan zona}, {doctor_name}, {cabang}, {state_label}, terisi {n} dari {m}" + ", sedang berjalan" / ", penuh" / ", berlanjut dari hari sebelumnya" / ", berlanjut ke hari berikutnya" bila berlaku + ", {walk_in.reason}" bila tidak bisa daftar |
| Tombol teks kelebihan [diganti D-366; dulu chip "+{n} pasien"] | "+{n} lainnya" (kolom sempit Week/lajur beririsan dan ponsel: "+{n}", D-373) · tunggal "{n} pasien" (sesi berisi pending di kolom sempit: "Belum disetujui", D-372; `aria-label` tunggal + ", terisi {f} dari {k}" + ", {p} belum disetujui") · "Daftarkan" (bila tidak ada pasien tersembunyi tetapi slot "Daftarkan" tidak muat, `04` §14.4) · nama aksesibel tidak berubah · `aria-label` "Lihat {n} pasien lain di sesi {jam}–{jam}" / "Lihat {n} pasien di sesi {jam}–{jam}" / "Buka daftar pasien sesi {jam}–{jam} untuk mendaftarkan pasien" |
| Ruang kosong (tampak saat hover/fokus) | "Daftarkan" · `aria-label` tetap "Daftarkan pasien walk-in di sesi {jam}–{jam}, sisa kuota {n}" |
| Kotak (`aria-label`) | "No. {n}, {nama pasien}, {status_label}, {source_label}" |
| Kotak menunggu | Badge "Belum disetujui" · `aria-label` "{nama}, menunggu persetujuan, sesi {jam}–{jam}" · tombol "Setujui {nama}" / "Tolak {nama}" (ikon, `aria-label`) |
| Dialog tolak | **Dipakai ulang apa adanya:** `components/appointments/reject-dialog.tsx` (`RejectDialog`, D-122 butir 9): judul "Tolak pendaftaran {nama}?" · "Pasien akan menerima notifikasi beserta alasannya." · field "Alasan penolakan" (wajib) · "Kembali" (fokus awal) · "Tolak" |
| Panel detail pending | "Setujui" · "Tolak" · No. antrean "—" |
| Permintaan pindah jadwal [D-323] | Label kotak "Pindah jadwal" · `aria-label` kotak + ", permintaan pindah jadwal" · panel detail: judul kotak info "Jadwal lama" · baris "{jam}–{jam} {zona} · {tanggal pendek}", "{doctor_name} · {branch_name}", "{reference_number} · {status_label}" · catatan = `reschedule_from.note` server apa adanya: kunci baru (B2) `calendar.reschedule_from.replaced` "Jadwal lama dibatalkan bila permintaan ini disetujui."; kunci yang sudah ada `approval_origin_cancelled` "Pendaftaran asal sudah Dibatalkan.", `approval_origin_no_show` "Pasien tidak hadir di pendaftaran asal.", `reschedule_original_in_progress` "Pendaftaran tidak dapat disetujui karena jadwal lama {ref} sudah berjalan." |
| Tombol pindah | "Pindahkan…" (panel detail) · `aria-label` "Pindahkan {nama}" (baris panel daftar sesi) |
| Drag: instruksi (`screenReaderInstructions`, `aria-describedby` kotak) | "Tekan Spasi untuk mengambil. Panah atas dan bawah mengubah urutan, panah kiri dan kanan memilih sesi lain. Tekan Enter untuk melepas atau Esc untuk membatalkan." |
| Drag: pengumuman (`aria-live`) | Ambil "Diambil. {nama}, sesi {jam}–{jam}, urutan ke-{p}." · gerak urutan "Urutan ke-{p} di sesi {jam}–{jam}." · gerak ke sesi lain "Sesi {jam}–{jam}, {doctor_name}, sisa {n}." · tujuan terlarang "Tidak bisa dipindah ke sesi {jam}–{jam}: {move_target.reason}" · lepas "Dilepas. Konfirmasi di dialog." · batal "Batal. {nama} kembali ke sesi {jam}–{jam}." |
| Drag: teks di hantu | "Urutan ke-{p}" · "Pindah ke {jam}–{jam} (sisa {n})" · terlarang = `move_target.reason` |
| Dialog Pindahkan: judul | "Ubah urutan {nama}?" · "Pindahkan {nama} ke sesi {jam}–{jam}?" (+ ", {tanggal pendek}" bila beda hari) · dari tombol "Pindahkan {nama}" |
| Dialog Pindahkan: pilihan | Grup "Tujuan" · "Tetap di sesi ini, ubah urutan" · "Posisi di antrean": "Paling depan" / "Setelah nomor {n} · {nama}" · baris sesi "{jam}–{jam} · {doctor_name} · {cabang} · sisa {n}" · tautan "Pilih tanggal lain" |
| Dialog Pindahkan: akibat | Urut ulang "Urutan antrean sesi ini berubah. Nomor antrean tidak berubah." · pindah "Nomor antrean akan berubah: pasien masuk akhir antrean sesi tujuan dengan nomor baru, jadwal lama dibatalkan, dan pasien diberi tahu lewat notifikasi." |
| Dialog Pindahkan: alasan dan tombol | "Alasan perubahan urutan" / "Alasan pindah jadwal" (wajib) · "Kembali" · "Simpan urutan" / "Pindahkan" · sesi alternatif DL-42 judul "Sesi lain yang masih ada kuota" |
| Panel daftar pasien sesi | Judul "Pasien sesi {jam}–{jam}" · daftar `aria-label` "Pasien sesi {jam}–{jam}" · "Daftarkan pasien" · "Atur urutan" · "Tidak bisa dipindah" · "Naikkan {nama}" / "Turunkan {nama}" · "Alasan perubahan urutan" · "Kembali" · "Simpan urutan" · pengumuman urutan sama §7.3 antrean |
| Panel daftar pasien sesi: kepala (P2, D-324) | Badge status sesi = `state_label` server · badge klien "Sedang berjalan" · "Penuh" (semua tone `neutral`) · meta "{doctor_name} · {cabang} · {tanggal}" · "Terisi {n}/{m}" |
| Panel daftar pasien sesi: urut ulang dengan pegangan (P2, D-324) | Pegangan `aria-label` "Seret {nama}" · instruksi "Tekan Spasi untuk mengambil. Panah atas dan bawah mengubah urutan. Tekan Spasi atau Enter untuk melepas, atau Esc untuk membatalkan." · pengumuman `@dnd-kit/sortable`: ambil "Diambil. {nama}, urutan ke-{p}." · gerak "Urutan ke-{p}." · batal "Batal. {nama} kembali ke urutan semula." · hasil urut ulang (tombol naik/turun) memakai teks antrean §7.3 "{nama} dipindah ke posisi {p} dari {n}." · "Pindahkan {nama}" per baris |
| Toast sukses pindah sesi (dibuat klien, `msg_654afe766f3e`, D-324) | "{nama} dipindah ke sesi {jam}–{jam} {zona}, nomor antrean {n}." (`{zona}` = singkatan zona cabang tujuan: WIB/WITA/WIT, `formatSessionTime`; R2-REVIEW R8) (jalur JSON reschedule tidak mengirim flash; urut ulang tetap toast flash server `queue.reordered`) |
| Toast pindah sesi saat galat klien setelah 201 (`move.movedReload`, P2 putaran perbaikan R6, D-325) | "{nama} sudah dipindah. Kalender dimuat ulang." |
| Kotak hasil tersembunyi di "+N" (OQ-73, `msg_ab62182788b8`, D-326) | Tombol teks "+{n} lainnya · Baru" (D-366); `aria-label` chip yang disorot = `aria-label` chip biasa + ", Baru" (R2c S2 (a), D-327) · `aria-live` (`calendar-hidden-result-live`): "{nama} ada di daftar +{n} sesi {jam}–{jam}" (`hiddenResultText`, `calendar-text.ts`) |
| Tanggal judul ponsel (< 768px, N3, D-326) | Pendek "Sel, 1 Des 2026" (Minggu: rentang). **`aria-label` [K2 putaran perbaikan 3, R2c S2 (b), D-327]:** bila teks tampak lebih pendek dari tanggal lengkap = "Tanggal: {pendek} ({lengkap}), ubah tanggal" (mis. "Tanggal: Sel, 1 Des 2026 (Selasa, 1 Desember 2026), ubah tanggal"), agar teks tampak termasuk nama aksesibel (WCAG 2.5.3); desktop tetap "Tanggal: {tanggal lengkap}, ubah tanggal" (`dateTriggerLabel`) |
| Galat urut ulang (data berubah) | Pesan server + "Muat ulang" |
| Alasan tujuan terlarang (server, `move_target.reason`) | Kunci `lang/id/appointments.php` `calendar.move.*` (B2): "Anda tidak punya izin memindah jadwal." · "Sesi sudah ditutup." · "Sesi sudah selesai." · "Kuota penuh." |

## 3. Tanggal, jam, angka [PRD §11.5, 03-system-design §2.2 `ClinicClock`]

| Data | Format | Contoh |
|---|---|---|
| Tanggal lengkap | `EEEE, d MMMM yyyy` (locale `id`) | Selasa, 10 November 2026 |
| Tanggal ringkas (tabel, strip) | `d MMM yyyy` / `EEE d` | 10 Nov 2026 / Sel 10 |
| Jam | 24 jam, pemisah titik | 08.00 |
| Rentang sesi | `HH.mm–HH.mm` + singkatan zona | 08.00–12.00 WIB |
| Waktu relatif (notifikasi, terakhir diperbarui) | Hari ini/Kemarin + jam; "Diperbarui 14.32.05" | Hari ini, 14.32 |
| Bilangan | Pemisah ribuan titik | 1.250 |
| Nomor antrean | Angka tanpa nol di depan | 7 |
| Nomor HP tampil | Dikelompokkan, mulai `0`, lewat `formatPhone` (`lib/format-phone.ts`) **di semua layar** [D-282]: tabel dan kartu pasien, tabel pengguna, sheet "Ganti nomor HP" (`user-phone-sheet.tsx`), pemilih akun dan pasien di walk-in [D-278 butir 1, D-280 butir 2], isian hanya-baca "Nomor HP" di `settings/profile`, nilai awal isian `settings/phone`, dan nomor pengirim WhatsApp di `admin/whatsapp` (`null` tetap "tidak diketahui"). Yang tersimpan dan dikirim server selalu `62…` (`11-glossary.md` §8); isian yang diketik pengguna boleh berbentuk yang dikenali penormal (glosarium §8) dan dinormalkan server oleh `PhoneNumber::normalize` | 0812 3456 7890 |
| Nomor HP tersamar (OTP) | 4 digit awal + 4 akhir | 0812••••7890 |

- Semua tanggal/jam dikonversi ke **zona cabang** (`branch_timezone` dari Resource [06-code-style B9]).
- Saat ubah jadwal dan cutoff, selalu tampilkan **tanggal lengkap + jam + zona** [PRD §11.5].
- Fungsi format dikumpulkan di `resources/js/lib/format-date.ts` (sudah direncanakan di `03-system-design.md` §2.3). Tidak ada format tanggal manual di komponen.

## 4. Pola pesan

**TEKS BARU — keadaan kosong Ringkasan pasien [D-342]:** kartu "Pendaftaran mendatang" menampilkan "Belum ada pendaftaran mendatang." Kartu "Kunjungan terakhir" menampilkan "Belum ada kunjungan untuk {nama pasien}." Titik penutup tidak digandakan bila nama sudah berakhir titik [D-392 (S3), §2a].

| Jenis | Pola | Contoh |
|---|---|---|
| Validasi field | Apa yang salah + bentuk yang benar | "Nomor HP tidak valid. Contoh: 0812 3456 7890." |
| Aturan bisnis (422) | Fakta + jalan keluar | "Siti Aminah sudah terdaftar di sesi ini. Pilih sesi lain." |
| Sukses (toast) | Objek + hasil, sebut nama pasien | "Pendaftaran Siti Aminah disetujui. Nomor antrean 7." |
| Gagal teknis | Apa yang gagal + langkah | "Gagal menyimpan. Periksa koneksi lalu coba lagi." |
| Kosong | Apa yang belum ada + (opsional) aksi | "Belum ada anggota keluarga." |
| Konfirmasi | Judul pertanyaan bernama objek + satu kalimat akibat | "Tolak pendaftaran Siti Aminah?" / "Pasien akan menerima notifikasi beserta alasannya." |
| Tidak berizin (403) | Netral, tanpa detail | "Anda tidak memiliki akses ke halaman ini." (diterapkan MT-T11.5-01 [OQ-35, D-245]: halaman `errors/show`, tabel di bawah) |

**Teks halaman galat [OQ-35, D-239, D-245, MT-T11.5-01]** (`lang/id/errors.php`; satu tombol utama "Kembali ke Beranda"; netral, tanpa detail teknis; kalimat 404 sama untuk rute tak ada dan lingkup/IDOR):

| Status | Judul (h1, juga `<title>`) | Kalimat |
|---|---|---|
| 403 | Akses ditolak | Anda tidak memiliki akses ke halaman ini. |
| 404 | Halaman tidak ditemukan | Halaman yang Anda cari tidak ada atau sudah dipindahkan. |
| 419 | Halaman kedaluwarsa | Halaman ini sudah terlalu lama dibuka. Muat ulang halaman, lalu coba lagi. |
| 500 | Terjadi kesalahan | Terjadi kesalahan pada server kami. Coba lagi beberapa saat lagi. |
| 503 | Layanan sedang tidak tersedia | Layanan sedang dalam pemeliharaan. Coba lagi beberapa saat lagi. |

Teks 404/500/503 ditetapkan D-245 (usulan worker, disetujui orchestrator atas penyerahan user); teks 403 dari tabel pola di atas. **Teks 419 ditetapkan D-251 butir 2** (keputusan user, MT-T11.10-02): satu tombol utama "Kembali ke Beranda" sama dengan status lain; respons JSON 419 tidak berubah.

**Teks halaman keterangan `dashboard` [OQ-28, D-241 butir 1, MT-T10.6-01, D-247]** (`lang/id/dashboard.php`; aksi: tautan outline "Pengaturan akun"):

| Kasus | Judul (h2) | Kalimat |
|---|---|---|
| Admin tanpa cabang (`no_branch`) | Belum ada cabang | Akun Anda belum ditetapkan ke cabang. Hubungi Superadmin. |
| Akun tanpa role (`no_role`) | Belum ada peran | Akun Anda belum memiliki peran. Hubungi Superadmin. |
| Berperan tetapi tanpa izin halaman (`no_access`) | Belum ada akses | Akun Anda belum memiliki akses ke halaman ini. Hubungi Superadmin. |

Kalimat `no_branch` dan `no_role` dari spesifikasi; judul semua kasus dan kalimat `no_access` = usulan disetujui orchestrator.

**Teks catatan pendaftaran asal selesai di daftar persetujuan [OQ-38, D-246 butir 1, MT-T11.4-02]:** baris tabel (teks warning kecil + ikon `aria-hidden`, di bawah No. RM): "Pendaftaran asal sudah Dibatalkan." / "Pasien tidak hadir di pendaftaran asal."; sheet detail (alert warning, tanpa `role=alert`): judul = kalimat yang sama, keterangan "Permintaan ubah jadwal ini tetap menunggu keputusan Anda. Kuota sesi ini masih terpakai sampai Anda menyetujui atau menolaknya." Status berupa teks, bukan warna saja; kontras ≥ 4,5:1 diuji.

**Teks Admin per cabang [D-242, D-244 butir 1–5, P2/P5, MT-T10.2-02..MT-T10.4-04; jalur M10]** (teks baru, dilaporkan ke user; sumber persis: `lang/id/*.php` dan komponen; kalimat dialog sudah diverifikasi sesuai perilaku nyata):
- **Sheet akses `admin/users` (Superadmin):** "Admin hanya mengelola cabang yang dipilih. Pilih minimal satu cabang."; "Cabang nonaktif tetap terkait dan tidak dapat diubah dari sini."; "{nama} (nonaktif)"; "Belum ada cabang aktif. Tambah cabang dulu."; "Pilih minimal satu cabang untuk Admin."; "Cabang hanya berlaku untuk role Admin."; "Admin tidak menerima izin tambahan. Izin Admin mengikuti paket role dan cabangnya." (juga 422 server: "Admin tidak menerima izin tambahan; izin Admin mengikuti paket role dan cabangnya."); "Admin tidak dapat digabung dengan Superadmin."; "Belum ada cabang" (chip Admin tanpa cabang).
- **`admin/users` untuk Admin cabang:** "Menampilkan akun dokter dan asisten di cabang Anda." dan (daftar kosong tanpa filter) "Belum ada dokter atau asisten di cabang Anda.".
- **`admin/branches` untuk Admin cabang:** "Zona waktu dan status cabang hanya dapat diubah Superadmin." (sheet terbatas); 422 server "Zona waktu cabang hanya dapat diubah Superadmin." dan "Status cabang hanya dapat diubah Superadmin.".
- **`admin/doctors` untuk Admin cabang:** menu "Nonaktifkan di {cabang}" / "Aktifkan kembali di {cabang}"; chip "{cabang} (nonaktif)"; dialog "Nonaktifkan praktik {dokter} di {cabang}?" — "Dokter ini tidak lagi tampil di jadwal pasien cabang ini dan tidak dibuatkan sesi baru di sana. Anda tidak dapat mengoperasikan praktik ini sampai diaktifkan lagi." (tombol "Kembali", "Nonaktifkan praktik"); "Aktifkan kembali praktik {dokter} di {cabang}?" — "Dokter ini tampil lagi di jadwal pasien cabang ini dan sesi baru diterbitkan sesuai jadwalnya." (tombol "Kembali", "Aktifkan kembali"); toast "Praktik {nama} di {cabang} dinonaktifkan." / "Praktik {nama} di {cabang} diaktifkan kembali."; galat penolakan: "Cabang {cabang} masih memiliki jadwal rutin aktif untuk dokter ini. Nonaktifkan jadwalnya lebih dulu." dan "Cabang {cabang} masih memiliki pendaftaran pada sesi yang belum selesai. Batalkan atau pindahkan pendaftarannya lebih dulu.".
- **`admin/audit-log` untuk Admin cabang:** "Menampilkan catatan yang berkaitan dengan cabang Anda."; label menu tetap "Audit log".
- **`admin/audit-log` untuk dokter, asisten, dan akun ganda [D-250 butir 3, MT-T11.8-02; jalur M10]** (teks baru, dilaporkan ke user; sumber persis: `components/admin/audit-log-scope-note.tsx`): `branches`: "Menampilkan catatan yang berkaitan dengan cabang Anda." (tidak berubah (MT-T10.4-04)); `practice [doctor]`: "Menampilkan riwayat perubahan praktik Anda, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis." (tanpa bagian ", termasuk akses rekam medis …" bila `can_view_medical_logs` false (dokter tanpa profil): "Menampilkan riwayat perubahan praktik Anda."); `practice [assistant]`: "Menampilkan riwayat perubahan praktik dokter yang Anda bantu."; `practice [doctor, assistant]`: "Menampilkan riwayat perubahan praktik Anda dan praktik dokter yang Anda bantu, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis." (bagian medis hanya bila `can_view_medical_logs`); `branches_practice [doctor]`: "Menampilkan catatan yang berkaitan dengan cabang Anda dan riwayat perubahan praktik Anda, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis." (bagian medis hanya bila `can_view_medical_logs`); `branches_practice [assistant]`: "Menampilkan catatan yang berkaitan dengan cabang Anda dan riwayat perubahan praktik dokter yang Anda bantu."; `branches_practice [doctor, assistant]`: "Menampilkan catatan yang berkaitan dengan cabang Anda, riwayat perubahan praktik Anda, dan praktik dokter yang Anda bantu, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis." (bagian medis hanya bila `can_view_medical_logs`); `all`: tanpa kalimat. Label menu tetap "Audit log".
- **Toleransi keterlambatan (P5):** "Toleransi keterlambatan berlaku di semua cabang tempat dokter ini praktik." (teks bantu muted, `aria-describedby`).

**Teks sheet "Ganti nomor HP" di `admin/users` [D-237 butir 2, D-220 butir 3, D-248, MT-T10.7-02]:** judul "Ganti nomor HP {nama}"; keterangan "Nomor HP sekarang {nomor terformat}. Nomor lama akan bebas dipakai mendaftar."; label "Nomor HP baru" (contoh "Contoh: 0812 3456 7890") dan "Alasan"; petunjuk di bawah Alasan "Jangan menulis NIK, alamat, atau data medis." (terhubung `aria-describedby`; teks alasan tampil di audit log); tombol "Simpan" + "Kembali"; toast "Nomor HP {nama} berhasil diganti."; galat 422 `phone`/`reason` di bawah field (pesan server, mis. "Nomor HP tidak valid. Contoh: 0812 3456 7890.", "Nomor baru sama dengan nomor sekarang."), `account_status` = alert danger di dalam sheet ("Nomor HP hanya dapat diganti untuk akun yang nonaktif."). Keterangan nomor sekarang = usulan disetujui orchestrator.

**Teks ringkasan status WhatsApp [D-241 butir 2–3, D-246 butir 2, MT-T11.2-02/03]** (`lang/id/whatsapp.php` + komponen kartu): status besar "Sehat" / "Bermasalah"; alasan "Alasan: Terputus", "Alasan: Perlu pairing", "Alasan: Layanan tidak dapat dihubungi"; baris "Nomor pengirim" dan "Nama akun" ("tidak diketahui" bila kosong); keterangan "Tidak ada pengiriman OTP gagal dalam 24 jam terakhir." atau "{n} pengiriman OTP gagal dalam 24 jam terakhir · terakhir {d MMM yyyy, HH.mm}" (tanpa pluralisasi).

- Pesan validasi Laravel memakai `lang/id/validation.php` (tiket T0.3).
- Nama atribut field ditulis dalam bahasa Indonesia ("nomor HP", bukan "phone").

**Teks undangan asisten [D-249, MT-T10.5-02]:** tombol "Batalkan" (aria-label "Batalkan undangan {cabang}"); dialog "Batalkan undangan?" / "Undangan untuk {cabang} (berlaku sampai {tanggal jam zona}) tidak dapat dipakai lagi. Kode yang sudah Anda berikan menjadi tidak berlaku." / "Kembali" + "Batalkan undangan"; toast "Undangan asisten berhasil dicabut."; galat "Undangan ini tidak dapat dicabut."; sheet "Undangan asisten {nama tampil}" / "Undangan yang masih menunggu diterima." / "Tidak ada undangan tertunda." / "Gagal memuat undangan." + "Coba lagi" / "Tutup"; "Memuat undangan" (sr-only); batas percobaan kode "Terlalu banyak percobaan. Coba lagi dalam :seconds detik.".

## 5. Aksesibilitas — WCAG 2.1 AA (wajib)

| Kriteria | Aturan di aplikasi | Cara cek |
|---|---|---|
| Kontras teks 1.4.3 | ≥ 4.5:1 — semua pasangan di `02-design-tokens.md` sudah dihitung (tema D-252, T12.8a); pasangan di bawah batas ditandai ✘ dan `[TERBUKA]` di sana: teks `--primary` di atas `--background` (3.67), `--primary-soft` (4.35), `--secondary` (4.36); putih di atas titik teratas gradien tombol utama (3.95; tengah 4.84) | Token saja; dilarang hex mentah |
| Kontras non-teks 1.4.11 | Border kontrol, cincin fokus, ikon bermakna ≥ 3:1 (`--input` 3.44 di putih, `--ring` 4.84 di putih; `--input` di atas `--background` 2.60 ✘ `[TERBUKA]`) | Token |
| Warna bukan satu-satunya penanda 1.4.1 | Status = teks + warna (kalender: D-378 (b), §5a); odontogram = legenda teks; error = ikon + teks | Review |
| Fokus terlihat 2.4.7 | Cincin `--ring` 2px di semua elemen interaktif; tidak ada `outline: none` tanpa pengganti | Pest Browser (tab melalui alur booking) |
| Urutan fokus 2.4.3 | Mengikuti urutan visual; dialog/sheet mengurung fokus dan mengembalikannya | Browser test |
| Select dengan nilai panjang 1.4.10 (reflow) / 4.1.2 [D-334] | Nilai di trigger dipotong "…" dan tidak membuat sheet/dialog bergulir ke samping; **teks lengkap tersedia** di daftar pilihan (item membungkus, tidak dipotong) **dan di nama aksesibel trigger** (teks tetap ada di DOM, dipotong hanya secara visual) | Pest Browser `FormSheetLongSelectTest` (wadah gulir sheet `scrollWidth <= clientWidth`); Vitest `ui/select.test.tsx` |
| Keyboard 2.1.1 | Semua aksi bisa tanpa mouse, termasuk strip tanggal, kartu sesi, reorder antrean, odontogram (panah antargigi, Enter membuka layar detail, Esc kembali dan fokus kembali ke gigi asal, panah pada pil/pengalih radio), kolom cari (Enter mengirim) | Browser test |
| Menu bersarang 4.1.2 / 2.1.1 [D-262] | Induk memiliki dua kontrol: tautan ke halamannya dan tombol chevron (`<button>`, `aria-expanded` `true`/`false`, `aria-label` "Buka submenu {induk}" atau "Tutup submenu {induk}", dibuka dan ditutup dengan Enter atau Spasi). Induk tanpa izin halaman berupa satu `<button>` ber-`aria-expanded` (chevron keluar dari urutan Tab, `tabIndex=-1`). Anak tidak ada di DOM saat induk tertutup, jadi tidak ikut urutan Tab. Cincin fokus D-114 pada chevron. Area sentuh chevron 32px + 8px di setiap sisi di <768px (48px). Grup yang judulnya disembunyikan (satu item tingkat atas) tetap berlabel: daftar `aria-label` = nama grup. Rail diciutkan: tooltip dan `aria-label` nama item; anak dan badge tersembunyi. **Penanda item aktif** hanya `data-active` (visual: pil `--card`, label 600); atribut `aria-current` belum dipasang di item sidebar `[TERBUKA]` (bottom nav pasien sudah memakai `aria-current="page"`) | Vitest `app-sidebar-nested.test.tsx`; Pest Browser `NestedMenuTest` (Enter membuka/menutup, `aria-expanded`, cincin fokus 2px) |
| Label 1.3.1 / 3.3.2 | Setiap input punya `<label>`; tombol ikon punya `aria-label` | Review + test |
| Pesan error 3.3.1 / 3.3.3 | Di bawah field, terhubung `aria-describedby`; fokus ke error pertama | Browser test |
| Perubahan dinamis 4.1.3 | Angka ter-poll memakai `aria-live="polite"` hanya pada nilai terpilih/penting; error memakai `role="alert"`; **polling tidak memindah fokus/scroll** [PRD §11.5] | Browser test |
| Reflow 1.4.10 | Tidak ada scroll horizontal halaman di lebar 320–390px | Browser test 390px |
| Ukuran teks 1.4.4 | Satuan `rem`; halaman tetap bisa dipakai pada zoom 200% | Manual (UAT) |
| Target sentuh (2.5.5 AAA, diadopsi sebagai aturan) | ≥ 44×44px di ponsel | Token tinggi kontrol |
| Data Table: urut kolom 1.3.1 / 4.1.2 / 2.4.7 [D-265] | `aria-sort` (`ascending`/`descending`/`none`) ada pada `<th>` kolom yang dapat diurutkan dan mengikuti URL setelah tiap klik; tombol judul kolom ber-`aria-label` "Urutkan {judul}". Di ponsel (<768px) `<thead>` `sr-only`, sehingga tombol judul disembunyikan (tombol tak terlihat yang dapat difokus melanggar 2.4.7) dan diganti `Select` "Urutkan menurut" | Vitest `data-table*`, `AuditLogDataTableFlowTest`, Browser halaman |
| Data Table: pilih baris 2.5.5 / 4.1.2 [D-265] | Hanya Persetujuan dan Antrean memiliki kotak pilih (aksi massal; halaman lain tanpa kotak pilih [D-271 (4)]). Kotak pilih punya nama ("Pilih semua baris di halaman ini", "Pilih {nama}"); area sentuh 44×44px di ponsel dan 40×40px mulai md (kotak visual tetap kecil, tidak menutupi tombol aksi baris); klik di area itu tidak membuka baris; ringkasan "{n} dari {m} baris dipilih" bukan live region (tidak mengganggu polling [D-158]). Perhentian Tab sebelum tautan nama baris bertambah: tombol "Urutkan {judul}" (dan, di Persetujuan dan Antrean, kotak "Pilih semua…" dan "Pilih {nama}") | Browser test halaman (cincin fokus `DESIGN_FOCUS_RING`) |
| Tabel berbingkai 1.4.11 / 2.4.7 [D-273] | Bingkai dan garis antar baris memakai `--table-border` (`#CFCFCD`, 1.56:1 di putih): **di bawah 3:1 dan dilaporkan apa adanya** sebagai garis dekoratif (bukan kontrol; struktur tetap disampaikan judul kolom, sel, dan teks). Cincin fokus elemen di dalam tabel tidak terpotong tepi bingkai: jarak ≥ 4px dari tepi dalam bingkai ke elemen (`04` §7.1) | Browser `TableFrameEmptyStateTest` (Tab + ukur jarak cincin di 390/768/1440) |
| Tautan nama baris tabel 2.5.5 / 2.5.8 [D-271 (5)] | Tautan atau tombol nama baris (nama pasien di Pasien; `RowOpenButton` di Persetujuan, Permintaan perubahan, dan permintaan delegasi): di ponsel (<768px) area klik ≥ 44px tingginya (`min-h-11`; teks nama 16px semibold, `text-base font-semibold`); mulai 768px tingginya ≥ 24px (`md:min-h-6`, WCAG 2.2 AA 2.5.8; teks 14px medium, `md:text-sm md:font-medium`) dan **dikecualikan** dari harapan 40px di `ControlSizeCleanupTest` (satu konstanta `ROW_NAME_LINK_SELECTOR`, hanya untuk awalan `patient-name-link-` dan `view-approval-`; test itu hanya menguji halaman Pasien dan Persetujuan untuk tautan nama baris). Tombol aksi baris ukuran `sm` (`h-8`, 32px) dan tombol urut judul kolom tetap dikecualikan oleh aturan lama (`04` §1) | Browser `ControlSizeCleanupTest` (dengan baris data), Vitest `patient-table` |
| Bar atas: cari dan filter berlabel 1.3.1 / 3.3.2 / 4.1.2 [D-287, D-291] | Kolom cari: `<form role="search">` dengan `<label>` **`sr-only`** (nama terbaca pembaca layar walau tampilan hanya ikon dan placeholder); indikator memuat berupa spinner ber-`aria-label` "Memuat hasil". Filter pilihan: tanpa label terlihat di atas pemicu; **nama aksesibel = `aria-label` pemicu = label** ("Dokter"), nilai ("Semua") dibacakan dari isi pemicu (peran combobox tidak mengambil nama dari isi); galat server di bawah pemicu dengan `aria-invalid` dan `aria-describedby`. "Reset" memindah fokus ke kolom cari setelah selesai; cari otomatis memakai `replace` sehingga tombol Kembali tidak melewati tiap pencarian. **[D-331] Bar dua baris, urutan DOM = urutan tampilan:** ≥768px Tab = filter → Reset → "Baris per halaman" (label `<label for>` terhubung) → Cari → tabel → paginasi; ponsel = filter → Reset → Cari → "Urutkan menurut" → "Baris per halaman" → tabel → paginasi; cincin fokus 2px `--ring` tampil di tiap perhentian; target sentuh 44px di ponsel; tidak ada kontrol yang disembunyikan | Vitest `data-table-toolbar.test.tsx`, `data-table-per-page.test.tsx`, `search-field.test.tsx`; Browser `DataTableTopBarTest` (urutan Tab, 44px, letak) |
| Baris bawah paginasi 1.3.1 / 2.4.7 / 4.1.2 [D-290, D-304; ~~paginasi bernomor dan bar info D-294~~ diganti] | `<nav aria-label="Halaman daftar {objek}">` berisi teks "Halaman x dari y" dan empat tombol ikon (`aria-hidden` pada ikon) ber-`aria-label` "Ke halaman pertama/sebelumnya/berikutnya/terakhir"; tanpa nomor halaman dan elipsis; tombol yang tidak berlaku `disabled`. Rentang "1–10 dari N" di luar nav, di kiri baris bawah. Ponsel: dua baris (tidak bergulir ke samping, 1.4.10); « dan » mulai 768px. Paginasi tampil selalu, termasuk satu halaman dan nol baris. Tombol 44px di ponsel dan 32px mulai 768px (sama dengan tombol aksi baris, D-297; target ≥24px, WCAG 2.2 AA 2.5.8); [D-331: "Baris per halaman" pindah ke baris atas tabel; urutan Tab di bawah] urutan Tab di baris bawah: « ‹ › » (tombol nonaktif dilewati) | Vitest `data-table-pagination.test.tsx` (bentuk, nama tombol, nonaktif, ukuran, tanpa nomor), `data-table.test.tsx`, `ui/pagination.test.tsx` (token dan fokus primitif); Pest Browser `DataTableBottomBarTest` (letak kiri/kanan di bawah bingkai 1440px, dua baris 390px tanpa scroll, 44/32px), `ControlSizeCleanupTest`; `[VERIFIKASI]` kontras teks rentang dan halaman = `--muted-foreground`/`--foreground` di atas latar putih/`--background` (token `design/02` §4: 7.41 dan 5.61, ≥4.5) |
| Segmen daftar 1.3.1 / 2.1.1 / 2.4.7 / 2.5.5 / 4.1.2 [D-330] | `ToggleGroup` tunggal: root `role="radiogroup"` bernama "Tampilkan daftar", item `role="radio"` dengan `aria-checked` (item aktif terbaca pembaca layar; visual `--tab-active` + huruf tebal, bukan hanya warna). **Satu perhentian Tab** (item aktif); panah kiri/kanan memindah fokus, **Enter atau Spasi memilih** (perilaku Radix); menekan item aktif tidak mengosongkan pilihan. Item 44px di ponsel; cincin fokus `--ring` 2px. Daftar yang tidak dipilih `display:none` (tidak terbaca dan tidak ikut urutan Tab); segmen `md:hidden` (mulai 768px kedua daftar tampil). Pilihan di URL (`?tab=undangan`) | Vitest `pages/staff/assistants/index.test.tsx`; Pest Browser `StaffAssistantsLayoutTest` (Tab + cincin fokus, panah + Enter, 44px, keterlihatan) |
| Tab bergaris `staff/delegations` 1.3.1 / 2.1.1 / 2.4.3 / 2.4.7 / 4.1.2 [D-333] | `ui/tabs` (Radix): `tablist` bernama "Daftar delegasi", tab `role="tab"` dengan `aria-selected`, panel `role="tabpanel"` bernama tabnya; roving focus dengan panah; cincin fokus `outline-ring` 2px offset 2px; pil merah `aria-hidden` di dalam pemicu dan angkanya di `aria-label` tab; panel `tabIndex=-1`; target 44px di ponsel / 40px ≥768px; teks `text-base`. Pengganti baris "Dialog detail delegasi" D-332 (dialog dihapus) | Vitest `ui/tabs.test.tsx`, `pages/staff/delegations/index.test.tsx`; Pest Browser `StaffDelegationsLayoutTest`, `DataTableTopBarTest` |
| Pemilih tanggal 2.1.1 / 2.4.3 / 2.5.8 / 4.1.3 [D-292, D-299] | Tombol pemicu dapat dioperasikan keyboard; popover Radix: **Esc menutup dan fokus kembali ke tombol**; "Pilihan cepat" = `role="group"` bernama dengan tombol `aria-pressed`; kalender react-day-picker dapat dinavigasi dengan panah, Enter memilih; tombol "Kustom" memindah fokus ke kalender; kalimat bantuan rentang `aria-live="polite"`. Sel kalender 44px di ponsel dan 36px mulai 768px (≥24px, WCAG 2.2 AA 2.5.8; di bawah tinggi kontrol 40px `[TERBUKA]` tidak diputuskan lebih jauh, D-299 i3); penanda hari ini `--brand-pink-soft` bertuliskan teks gelap, bukan hanya warna (hari ini juga dibacakan sebagai tanggal) | Vitest `date-range-filter.test.tsx` (33 test), `date-picker-filter.test.tsx` (14), `ui/calendar.test.tsx` (4), `ui/popover.test.tsx` (2: Esc menutup dan fokus kembali); `[VERIFIKASI]` ketiadaan test pemilih tanggal terjawab 30 Nov 2026 (test ditambah T2b) |
| Tombol aksi di baris tabel 2.5.5 / 2.5.8 [D-297] | `h-11 md:h-8`: 44px di bawah 768px dan 32px mulai 768px (≥24px AA 2.5.8); baris tabel (`tr`) setinggi minimal 64px di ponsel dan 48px mulai 768px, diukur pada baris [D-298] | Browser `StaffVisitFilesTest`, `StaffPatientShowTest` (D-297), `PatientVisitsTest` (D-298) |
| Ukuran target (2.5.8 AA, WCAG 2.2) | **Tombol gigi di grafik odontogram [D-263]:** ponsel (390px) lebar dan tinggi ≥ 44px; tablet/desktop tinggi ≥ 40px dan lebar mengikuti gigi dengan minimum 24px (terukur 29–38px). Pil tampilan/lapisan odontogram 32px di ≥1024px (≥24px) `[TERBUKA]` (`04` §12.1) | Pest Browser `StaffVisitOdontogramTest` (ODONTO-08/NFR-01) |
| Gerak 2.3.3 | **Odontogram** mengikuti `prefers-reduced-motion` (animasi dimatikan bila pengguna meminta kurangi gerak) [D-261 butir 1]. **Panel bertumpuk kalender asisten juga mengikuti `prefers-reduced-motion`** [D-310 butir 9]. Bagian lain aplikasi: dukungan tidak diterapkan; animasi bawaan komponen tetap [D-240 butir 1] | Keputusan D-240, D-261; `odontogram.css` dan `odontogram-transition.ts` |
| Animasi dekoratif 1.1.1 | Animasi Lottie di tabel kosong [D-305] `aria-hidden`, tanpa teks pengganti (kalimat kosong di bawahnya sudah menyampaikan keadaan); berulang terus; gerak berkurang (`prefers-reduced-motion`) tidak diterapkan, mengikuti D-240 butir 1 | Keputusan D-305; `data-table-empty-animation.tsx`; `tests/Browser/DataTableEmptyAnimationTest.php`; Vitest `data-table.test.tsx` (describe "animasi tabel kosong") |
| Kalender sesi asisten: keyboard 2.1.1 / 2.4.3 [D-306, D-310] | **Roving tabindex:** satu kartu pasien dalam seluruh kalender ada di urutan Tab (kartu terakhir fokus, atau kartu pertama); **panah atas/bawah** pindah antar kartu dalam satu kolom (menurut urutan visual: blok sesi demi blok, nomor antrean menaik), **panah kiri/kanan** pindah ke kolom (dokter/hari) berikutnya pada kartu terdekat; **Home/End** ke kartu pertama/terakhir kolom; **Enter atau Spasi** membuka panel detail; **Esc** menutup **hanya panel teratas** dan fokus kembali ke pemicunya (kartu/ruang kosong/tombol). Ruang kosong yang bisa diklik adalah `button` biasa dalam urutan Tab setelah kartu blok itu. Toolbar mengikuti urutan Tab normal sebelum kalender | Browser test |
| Panel bertumpuk 2.4.3 / 4.1.2 [D-310] | Tiap panel `role="dialog"` dengan `aria-labelledby`; fokus awal di judul panel, terkurung di panel teratas, panel di bawahnya `inert`/`aria-hidden`; kembali ke pemicu saat ditutup; tombol tutup bernama ("Tutup"/"Tutup panel"); reduced motion mematikan geser (`04` §16.2) | Browser test |
| Stepper wizard 1.3.1 / 4.1.2 [D-308] | Daftar langkah `ol` ber-`aria-label` "Langkah catatan pemeriksaan"; langkah aktif **`aria-current="step"`**; langkah selesai memuat teks tersembunyi "selesai"; pergantian langkah memindahkan fokus ke judul langkah; kotak info `role="status"` (bukan live region polling) | Vitest + Browser |
| Kartu pasien 1.3.1 / 4.1.2 [D-310] | `aria-label` "No. {n}, {nama pasien}, {status_label}" (mis. "No. 3, Budi Santoso, Terdaftar"); status = teks + warna (badge); ikon status `aria-hidden`; kartu aktif diberi `aria-expanded` bila panel detail terbuka (`aria-haspopup="dialog"`) | Vitest |
| Blok Tidak tersedia / Cuti 1.4.1 / 1.1.1 [D-310] | Pola garis dekoratif (`aria-hidden`); arti ada pada label teks kecil "Tidak tersedia"/"Cuti · {cabang}" (tanpa chip berlatar sejak D-370) dan `aria-label` blok; bukan kontrol, tidak difokus | Vitest |
| Panel: fokus cadangan 2.4.3 [D-310] | Radix Dialog tanpa `Dialog.Trigger` tidak mengembalikan fokus sendiri; panel mencatat elemen yang fokus saat dipasang dan mengembalikannya saat ditutup. Di Safari klik tombol tidak memberi fokus, sehingga fokus jatuh ke judul panel di bawahnya (cadangan, diterima 1 Des 2026, P#2). Selama animasi keluar (±300ms) Esc dan klik di lapisan itu diabaikan sesaat (P#3). Keduanya **dicek di Browser test F2**, bukan di Vitest (jsdom tidak mereproduksi) | Browser test |
| Kalender: pengumuman 4.1.3 [D-310] | `aria-live="polite"` **hanya** untuk angka penting: "{n} janji temu" saat berubah karena polling dan kuota sesi yang panelnya terbuka ("Sisa kuota sekarang {n}" — **DITUNDA, belum dibuat** [keputusan orchestrator 1 Des 2026, dicatat sebagai bagian D-311; R1#8]: panel walk-in hanya menampilkan "Sisa kuota {n}" statis dari sesi entri saat dibuka, tanpa `aria-live`; bila kuota penuh sebelum kirim, server menolak 422 dan panel menampilkan sesi alternatif, `04` §19); kartu, garis waktu, dan jam tidak diumumkan; polling tidak memindah fokus atau scroll | Browser test |
| Target sentuh kalender 2.5.5 [D-310 butir 8] | Kartu pasien, ruang kosong, tombol toolbar, dan tombol panel ≥44×44px di ponsel; bingkai kalender menggulir mendatar di dalam bingkainya, halaman tidak (1.4.10) | Browser test 390/768/1440px |
| Bahasa halaman 3.1.1 | `<html lang="id">` | Review |
| Judul halaman 2.4.2 | `<title>` = "{h1} · {nama klinik}" (komponen `Head` Inertia); nama klinik = shared prop `name` (= `APP_NAME`, bawaan "Klinik Gigi Dr. Edrizal"), dibaca `resources/js/app.tsx` lewat argumen kedua callback `title` Inertia; satu sumber, tanpa `VITE_APP_NAME` [D-278 butir 3, mengganti nama di DL-57 b2]; tanpa judul h1 = nama klinik saja | Review; `tests/Browser/PageTitleTest.php` |


### 5a. Kalender asisten v2: drag, pengumuman, dan target sentuh [D-313..D-319]

Sub-bagian baru (tidak mengubah baris tabel §5 di atas; bila bertentangan, sub-bagian ini yang berlaku untuk kalender asisten). Komponen: `04` §14.4–§14.13.

- **Keyboard drag 2.1.1 / 2.1.2 (`@dnd-kit` `KeyboardSensor`) [D-316 (f)]:** `keyboardCodes` **eksplisit** `{start: ['Space'], end: ['Space', 'Enter'], cancel: ['Escape', 'Tab']}` (bawaan `@dnd-kit` juga memulai dengan Enter, jadi tidak dipakai) dan `coordinateGetter` kustom (atas/bawah = urutan, kiri/kanan = sesi). Pada kotak `can_drag` yang terfokus: **Spasi = ambil**, **panah atas/bawah** = ubah posisi di sesi, **panah kiri/kanan** = pindah ke pita sesi tujuan sebelumnya/berikutnya (kolom sama dulu, lalu kolom sebelah), **Enter = lepas** (membuka dialog konfirmasi), **Esc atau Tab = batal** (kotak kembali, fokus tetap di kotak untuk Esc; Tab membatalkan lalu fokus berpindah normal). Spasi dan Enter saat mengambil sama-sama melepas. Tidak ada perangkap fokus: Esc selalu keluar dari mode ambil. **Menggantikan untuk kalender v2** kalimat baris "Kalender sesi asisten: keyboard" di atas bahwa **Spasi** membuka panel: kini **Enter** membuka panel (saat tidak sedang mengambil) dan Spasi mengambil; kotak tanpa `can_drag` tetap membuka panel dengan Enter atau Spasi. Roving tabindex kartu/kotak tetap. **Wajib test** (Vitest K2 + Browser BR2): Spasi pada kotak tidak membuka panel; Enter pada kotak yang tidak sedang di-drag membuka panel dan **tidak** memulai drag; Tab saat mengambil membatalkan.
- **Pengumuman 4.1.3:** setiap fase drag diumumkan lewat `announcements` `@dnd-kit` (wilayah `aria-live="polite"` miliknya; teks §2d "Drag: pengumuman"), termasuk alasan tujuan terlarang. Instruksi lewat `screenReaderInstructions` + `aria-describedby` kotak. Pengumuman tidak dipicu polling (polling dijeda selama drag). Urut ulang di panel daftar sesi memakai pengumuman yang sama dengan antrean `04` §7.3 (tombol naik/turun) dan pengumuman sortable sendiri untuk pegangan drag (§2d). **Pegangan drag panel daftar sesi memakai tombol keyboard bawaan `@dnd-kit/sortable`** (Spasi atau Enter mengambil, panah atas/bawah, Spasi/Enter melepas, Esc batal), bukan `keyboardCodes` eksplisit di atas, karena pegangan bukan kotak yang membuka panel (P2-LAPORAN §6 no. 4, D-324). Kotak kalender hanya memasang atribut `aria-describedby` dari `@dnd-kit`; `role`, `tabIndex`, dan `aria-roledescription` ("draggable", bahasa Inggris) tidak dipasang (`04` §14.11).
- **Alternatif satu titik 2.5.7 (WCAG 2.2):** setiap aksi drag punya jalur tanpa drag: tombol **"Pindahkan…"** di panel detail dan per baris panel daftar sesi membuka dialog yang sama (pilih posisi atau sesi, alasan); urut ulang di panel daftar sesi juga punya tombol **Naikkan/Turunkan**. Ini jalur utama di ponsel.
- **Target 2.5.5 / 2.5.8:** kotak, chip "+N", tombol Setujui/Tolak kotak menunggu, ruang kosong "Daftarkan", pegangan drag, dan tombol naik/turun **≥44×44px di ponsel**; di desktop kotak 32px dan tombol aksi 28px (≥24px, 2.5.8 AA). Pita 30 menit di ponsel (40px) memperluas area sentuh dengan pseudo-elemen (`04` §14.9). **Chip "+N" ponsel selebar ≥ 44px lewat `min-w-11` [D-390]** (dulu ±23px; tinggi 44px dari kotak sebaris atau pseudo-elemen).
- **`opacity` untuk elemen yang muncul saat hover/fokus [putaran 2, R2a T11]:** `opacity-0`→`opacity-100` untuk "Daftarkan", teks alasan walk-in, dan aksi cepat kotak menunggu **diperbolehkan**: saat tampak teksnya penuh (kontras 1.4.3 terpenuhi). Larangan `opacity` hanya untuk teks atau kotak berteks yang **tampak redup**.
- **Konten saat hover/fokus 1.4.13:** "Daftarkan" dan tombol Setujui/Tolak yang muncul saat hover juga muncul saat fokus keyboard, tetap tampak selama pointer/fokus di kotak/pita, dan tidak menutupi isi lain; isinya tidak hilang dari pembaca layar (selalu di DOM).
- **Kontras 1.4.3 / 1.4.11:** tanpa `opacity` pada teks atau kotak berteks (A1 #29); kotak menunggu dibedakan border putus-putus `--input` (3.44:1) dan badge teks; status kotak = teks + titik (bukan warna saja). **Pengecualian DESIGN aturan emas 5 khusus kalender [D-378 (b)]:** teks status kotak seragam per sesi dan boleh tidak tampak (hanya ikon berbeda bentuk + titik) bila satu kotak sesi tidak muat; status tetap berteks di `title`, `aria-label`, sr-only, dan panel (`04` §14.5).
- **Gerak 2.3.3:** stepper (D-320), hantu drag, dan kembalinya kotak mengikuti `prefers-reduced-motion` (durasi 0), seperti panel bertumpuk.
- **Fokus 2.4.3:** sesudah dialog Pindahkan sukses fokus ke kotak hasil (pengganti pada pindah sesi); batal/Esc kembali ke pemicu (kotak atau tombol "Pindahkan…").

## 6. Privasi di layar (turunan PRD §11.5, 07-security)

- Portal pasien: antrean hanya menampilkan **nomor dan status agregat**, tidak pernah nama pasien lain.
- Akun keluarga: setiap kartu, baris, notifikasi, dan toast menyebut **nama pasien** yang bersangkutan.
- Password tidak pernah ditampilkan kembali; tidak ada fitur "lihat password tersimpan".
- Kode undangan asisten ditampilkan **sekali**.
- OTP tidak pernah tampil di layar admin/log.
- Field `internal_note` tidak pernah dirender di halaman pasien; label "Catatan internal" hanya di layar petugas.
