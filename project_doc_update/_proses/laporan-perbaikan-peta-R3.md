# Laporan perbaikan peta migrasi R3

## Bukti baca

| Bahan | Fakta yang dipakai |
|---|---|
| `AGENTS.md` | Worker penulis mengubah berkas di worktree Orca. Commit memakai identitas user (D-22). |
| `SOUL.md` | A1 meminta pernyataan teknis bersumber dan status yang belum diputuskan ditandai terbuka. |
| `CLAUDE.md` | Isinya satu rujukan `@AGENTS.md`. |
| `project_doc/README.md` | `[DL-xx]` memerlukan pemeriksaan status dan `[TERBUKA OQ-xx]` belum boleh diisi dengan tebakan. |
| `project_doc/09-implementation-plan.md` §0 dan `06-code-style.md` §F4 | Penutupan tiket memerlukan verifikasi. Format pesan commit memakai tipe, modul, dan kalimat perintah bahasa Indonesia. Spec perbaikan menetapkan pemeriksaan dokumen untuk pekerjaan ini. |
| `DESIGN.md` dan `project_doc/design/README.md` | Nilai visual berasal dari token. Indeks desain lama masih menjabarkan urutan prioritas yang diganti D-474. |
| `project_doc/10-decision-log.md` baris 11, 389–390 | D-333 mengganti D-332 butir 1–5 dan 10. D-378 mengganti D-375 dan D-377 butir 3. OQ-51/68/69 masih terbuka dengan batas keputusan susulan D-485 untuk izin edit. |
| `project_doc/11-glossary.md` | Nilai `cancelled` ada pada dua enum. Nama entri indeks menyebut enum pemiliknya. |
| `kontrak-struktur.md` | §2 butir 3 melebur glosarium dan membuat indeks README dengan satu tautan per definisi. §4 meminta usulan ke A bila tujuan melampaui sekitar 50 KB. |
| `rencana-disetujui.md` | Fase 1 menguji kelengkapan peta sebelum ringkasan dan daftar tidak-disalin diperlihatkan ke user. |
| `spec-peta-umum.md` | §5 mengharuskan aturan aktif di dalam blok riwayat dipecah dan dibawa. |
| `spec-umum.md` perbaikan | §3 memakai jawaban user untuk menyelesaikan Ragu dan mengizinkan hanya perubahan peta dan laporan kerja. |
| `laporan-R3.md` | Ada 17 temuan, 42 Ragu p08, 43 Ragu p09, dan 19 satuan TIDAK-DISALIN. |
| `HANDOFF-ORCHESTRATOR-DOCS.md` §3 | D-467 mempertahankan WCAG 2.1 AA dan mengarahkan empat kriteria 2.2 ke daftar usulan. |
| `hasil-bagian-7-12.md` dan lembar `JAWABAN-TEMUAN.md` | 12.18 menetapkan sheet konfirmasi dari bawah hanya di bawah 768 px dan menu profil 1280 px. Daftar satuan di lembar 12.19 dan 12.20 mencakup penanda menu aktif dan usulan urut ulang posisi sama. |
| `kesepakatan-rbac.md` | Hak berasal dari role dan lingkupnya. Izin langsung per akun dibersihkan dan ketentuan WhatsApp diperbarui kemudian melalui D-481. |
| `kesepakatan-label-log.md` | Masa simpan jejak hak ubah rekam medis dikunci selamanya, termasuk pemindahan kelompok catatan lama. |
| `kesepakatan-antrean-publik.md` | Ringkasan publik dijadikan hanya membaca dan penandaan Terlambat berjalan lewat scheduler. |
| `kesepakatan-whatsapp.md` | §a.3 dan §e mencatat perubahan cakupan OTP ke pemberitahuan, nomor per cabang, dan antrean serta basis data service sendiri. |
| `hasil-bagian-4-6.md` | 4.2 memastikan Spasi membuka panel kotak yang tidak memiliki `can_drag`. 5.4 mengoreksi bentuk `{connection, account}` dan jumlah rute pada basis kode. |
| Peta p08 | P08-design1-033 mengandung dua generasi skala kalender di sumber. Peta mengarahkan penulis ke skala 80 px. |
| Peta p09 | P09-079 semula melewatkan aturan ukuran dan sifat noninteraktif stepper. |
| Putusan struktur A `msg_bbe694f10590` dan `msg_133fee7aa278` | Profil petugas dimiliki 01, syarat menyetujui sesi dimiliki 04, nilai dan label enum di spec domain, serta `09-open-items.md` memakai §OQ. |

## Hasil per temuan

| Temuan | Tindakan dan satuan peta | Status |
|---|---|---|
| T1 · pemilik profil pasien | P08-design1-069/124 dan P09-012/392–395 mengikuti putusan A. Halaman dan komposisi milik 01. Tab klinis menautkan ke 06. Definisi Daftar label–nilai milik komponen bersama bersama P09-011. | Diperbaiki |
| T2 · label enum | P09-015/016/255–264/376 menempatkan nilai dan label di spec domain dan aturan umum di panduan teks. P09-276–290 memakai spec domain masing-masing. | Diperbaiki |
| T3 · istilah desain lintas domain | P09-157–160/162–166/168–176/178–181/377–390 menetapkan satu definisi milik komponen atau navigasi. README menautkan. A mencatat perluasan kontrak §2 butir 3. | Diperbaiki |
| T4 · nama indeks kembar | P09-124/228, 131/230, 132/229, 264/273 memakai penjelas orang, role kode, atau nama enum. | Diperbaiki |
| T5 · aturan stepper masih berlaku | P09-079 menjadi PECAH. Ukuran lingkaran 32 px, ikon 16 px dan sifat noninteraktif menuju UI kalender. Penanda langkah aktif digabung dengan P09-080. | Diperbaiki |
| T6 · istilah lama kalender | P09-090/102/112/207/208/225 dan uraian terkait memakai pita sesi dan kotak janji temu. P09-205/206 tetap tercatat sebagai versi lama. | Diperbaiki |
| T7 · istilah katalog odontogram | P09-314–328 menaruh kode dan label di spec 07. Seeder dan pemakaian singkatan di UI menautkan. | Diperbaiki |
| T8 · konsistensi profil lintas peta | P08-design1-069/124 dan P09-012/094/097 menempatkan profil dan teks keadaan kosong di 01. | Diperbaiki |
| T9 · nomor pengamatan PNG | P08-design1-009 memakai alasan pengamatan referensi. P08-design1-004/010/063 dan P09-028 mengarahkan penulisan pola tanpa nomor elemen. | Diperbaiki |
| T10 · geometri kalender versi lama | P08-design1-033/041 mencatat 80 px sesuai D-473 (12.17), dengan bukti `resources/css/app.css:249`. Penelusuran keputusan ada di D-473 jika temuan C ditautkan saat penulisan. | Diperbaiki |
| T11 · satuan campuran | P08-design1-002 dan P09-063 menjadi PECAH dengan bagian yang dibuang disebutkan. | Diperbaiki |
| T12 · tujuan hal terbuka | P08/p09 memakai `09-open-items.md` §OQ. Kolom alasan mencatat nomor untuk OQ yang sudah ada dan menyerahkan nomor baru ke A. | Diperbaiki |
| T13 · rentang bagian UI | Rentang yang sah dipertahankan. Tujuan diperinci di satuan yang pemiliknya perlu diperbaiki, termasuk P08-design1-069 dan P09-012. | Diperbaiki |
| T14 · batas judul glosarium | P09-122/227/233/298/346/357/391 bergeser dari baris kosong ke judul. | Diperbaiki |
| T15 · ukuran UI kalender | Risiko diteruskan ke A melalui catatan di bawah. | Diperbaiki sesuai batas tugas |
| T16 · ukuran aksesibilitas | Risiko diteruskan ke A melalui catatan di bawah. | Diperbaiki sesuai batas tugas |
| T17 · ukuran tiga berkas tujuan lain | Risiko diteruskan ke A melalui catatan di bawah. | Diperbaiki sesuai batas tugas |

## Angka dan keputusan

| Peta | Satuan | TANPA-TEMPAT | Ragu | TIDAK-DISALIN | Baris dengan keputusan user | Di antaranya berubah Status atau Tujuan |
|---|---:|---:|---:|---:|---:|---:|
| p08 | 143 → 143 | 0 → 0 | 42 → 0 | 9 → 9 | 58 | 25 |
| p09 | 397 → 397 | 0 → 0 | 43 → 0 | 10 → 9 | 102 | 33 |

- p08 memakai D-423, D-424, D-425, D-426, D-430, D-431, D-434, D-435, D-436, D-437, D-438, D-439, D-444, D-449, D-450, D-451, D-452, D-453, D-454, D-457, D-458, D-459, D-460, D-461, D-462, D-464, D-465, D-466, D-467, D-468, D-473, D-474, D-475, D-476, D-477, D-478, D-479, D-480, D-481, D-482, D-485, D-486, D-488.
- p09 memakai D-420, D-421, D-422, D-423, D-425, D-426, D-429, D-431, D-433, D-434, D-436, D-437, D-438, D-439, D-444, D-445, D-448, D-449, D-451, D-453, D-454, D-455, D-456, D-457, D-458, D-459, D-461, D-462, D-466, D-467, D-468, D-473, D-474, D-475, D-477, D-480, D-481, D-482, D-483, D-485, D-487, D-488.
- Kolom perubahan Status atau Tujuan dihitung pada baris yang memiliki catatan `diubah user:` dan dibandingkan dengan isi Git sebelum perubahan. Putusan struktur A juga diterapkan, termasuk P09-217 dari 03 ke 04 dengan tautan dari 03.
- Cakupan p08 tetap 64/64 judul sumber. Cakupan p09 tetap 102/102 judul sumber dan 248/248 baris istilah. Setiap baris sumber berisi teks masih tercakup. Tidak ada ID peta baru.

Perintah penghitungan, dijalankan per berkas dengan `f` diset ke path peta p08 atau p09.

```sh
grep -cE '^\| P0[89]-' "$f"
grep -cE '^\| P0[89]-.* \| Ya:' "$f"
grep -cE '^\| P0[89]-.* \| TANPA-TEMPAT \|' "$f"
grep -cE '^\| P0[89]-.* \| TIDAK-DISALIN \|' "$f"
```

Pemeriksaan sebelum perubahan memakai perintah yang sama pada keluaran `git show HEAD:"$f"`. `grep -cE` mengeluarkan angka 0 dan status 1 bila tidak ada kecocokan.

## C7 dan hal terbuka

- P09-079 keluar dari daftar TIDAK-DISALIN. Tujuan aktifnya `domains/08-assistant-calendar/ui.md` §3. Warna dan garis versi lama tetap dikeluarkan. P09-080 membawa stepper v2 dan mengeluarkan contoh sub-langkah hipotetis.
- 18 satuan lain di daftar C7 tetap TIDAK-DISALIN. P08-design1-009 tetap termasuk daftar itu dengan alasan pengamatan mentah referensi. Aturan adopsi yang berlaku dibawa lewat P08-design1-010.
- Ragu pemetaan tersisa 0. Semua R-d memperoleh arah penulisan atau arah pencatatan hal terbuka. Ukuran, warna, semantik menu aktif, pengurutan posisi sama, pengajuan periodontal dan definisi klinis resesi masih belum diputuskan secara substantif sesuai D-473 (12.19–12.21). A memberi nomor saat menulis 09. Bentuk perbandingan riwayat odontogram menunggu rancangan yang disetujui sesuai D-445.
- Calon indeks WhatsApp untuk A saat penulisan adalah “nomor utama”, “nomor cabang”, “kontak bantuan”, dan “antrean pesan”. Tidak ada satuan peta tambahan untuk istilah ini.

## Risiko ukuran dan batas pekerjaan

- T15 · `domains/08-assistant-calendar/ui.md` sekitar 88–145 KB dari p08/p09, menurut perkiraan peninjau. A memutuskan kebutuhan pemecahan.
- T16 · `design/06-accessibility.md` sekitar 37–97 KB. T17 · `domains/04-booking/ui.md`, `design/04-components/04-data-table.md`, dan `domains/01-auth-account/ui.md` masing-masing sekitar 21–26 KB bila isi dibagi rata atau 58–66 KB bila dihitung penuh. Periksa gabungan sumber saat penulisan.
- Di luar cakupan · pembaruan berkas temuan C, pemeriksaan lintas peta di luar R3, penomoran OQ, rancangan perilaku klinis, dokumen akhir, dan pekerjaan kode/tes. Pemeriksaan R3 memakai sumber, pembacaan kode terarah, dan pemeriksaan struktur peta. Suite aplikasi tidak dijalankan sesuai spec.

## Bukti commit

Satu commit memuat dua peta dan laporan ini. Hash commit yang memuat laporan ini dapat diperoleh dengan `git log -1 --format=%H -- project_doc_update/_proses/laporan-perbaikan-peta-R3.md`. Hash aktual dan ringkasan `git show --stat` disampaikan dalam bukti penyelesaian setelah commit terbentuk. Author dan committer menggunakan identitas yang sama dengan konfigurasi Git user. Pesan commit tidak memakai trailer kontributor.
