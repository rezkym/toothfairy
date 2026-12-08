# Laporan a-status-terbuka (penulis 08-roadmap-status dan 09-open-items)

Worker: penulis dokumen (Sonnet 5.5). Workspace: `a-status-terbuka`, branch `rezkym/a-status-terbuka` dari `docs/project-doc-update` (`eed5048`). Hanya tiga berkas di `project_doc_update/` yang ditulis; kode dan `project_doc/` tidak diubah.

## 1. Bukti baca

| Bahan | Satu fakta yang dibaca |
|---|---|
| `AGENTS.md`, `SOUL.md`, `CLAUDE.md`, `DESIGN.md` (workspace) | Commit hanya atas nama user tanpa trailer AI (D-22); tidak menjalankan test penuh (D-401). |
| `kontrak-struktur.md` | Berkas >50 KB dipecah dengan pola D-490; OQ terbuka dan usulan DL dikumpulkan di 09. |
| `rencana-disetujui.md`, `catatan-09-open-items.md` | Nomor OQ berikutnya OQ-162; nomor OQ-112 sampai OQ-161 diberikan A. |
| `b/hal-terbuka-b.md`, inbox A (`inbox-*.txt`, enam berkas) | Teks OQ-112 sampai OQ-161 dan anchor yang dirujuk berkas B/C. |
| Register keputusan D-413 sampai D-537 (HANDOFF-ORCHESTRATOR-DOCS §3) | D-510 mencatat risiko sesi database sebagai OQ-111 "ukur dulu". |
| Kesepakatan RBAC §e, antrean publik §e dan §c, WhatsApp §d dan §f, keterlambatan §d dan §f, label-log §c dan §f | Kesepakatan WhatsApp §d memuat urutan 14 pekerjaan kode; §f memuat hal teknis yang masih terbuka. |
| `a-dokumen/k-status-terbuka.md` | Identik dengan brief §K. |
| Peta migrasi p01 sampai p11 (baris tujuan 09 dan 08) | 140 baris bertujuan 09 dan 36 baris bertujuan 08. |
| `project_doc/10-decision-log.md` §2 dan §4 | DL-01 sampai DL-59 semuanya Disetujui; OQ lama tercatat sampai OQ-110. |
| `project_doc/09-implementation-plan.md` M9 sampai M13 | M9 hanya tahap pertama test yang selesai; M10 sampai M13 selesai. |
| Git (hanya baca) | `staging` = `52c8d6b`, `main` = `d7b85de`, tag `v0.0.1-alpha` = `cd7e2f0`; empat cabang eksperimen di depan `staging`. |

## 2. Berkas yang ditulis

### 08-roadmap-status.md
- Ukuran: sekitar 6,9 KB.
- Bagian: Status milestone, Di luar staging, Yang ditunda (anchor `#yang-ditunda` dari heading), Berikutnya, Keputusan & alasan.
- Peta: 36 baris bertujuan 08. Semua isi pokoknya dibawa kecuali yang menurut peta bukan milik 08: narasi test dan UAT per fitur (P06-184, 188, 189, 192, 207, 236, 28, 29, 30) yang dibawa hanya bagian "belum diuji di perangkat nyata" dan "uji beban belum dibuktikan" ke Yang ditunda; rincian susunan halaman, nama test, merah/hijau, dan F2 sengaja tidak dibawa karena milik berkas domain dan tests. Pemeriksaan per baris saya lakukan dengan membaca, bukan dengan skrip.
- Tautan: dicek dengan skrip (lihat §4): 0 rusak di luar pengecualian.
- D-xx: D-13, D-26, D-28, D-38, D-241, D-252, D-401, D-463, D-473, DL-01.

### 09-open-items.md
- Ukuran: sekitar 35 KB (di bawah ±50 KB; tidak dipecah).
- Bagian: Cara memakai, OQ terbuka (10 kelompok), Usulan menunggu user, Pekerjaan kode terpisah (7 kelompok), Keputusan teknis saat tiket (bukan OQ), Keputusan & alasan.
- Peta: 140 baris bertujuan 09. Pengecekan mekanis: 34 baris memuat nomor OQ yang dibawa; 104 baris tanpa nomor OQ (pekerjaan kode dan keputusan); dua baris bernomor OQ yang tidak dibawa: P06-116 (OQ-81, terjawab D-331 (11)) dan P10-DL1-337 (OQ-24, terjawab: cincin fokus warna ring penuh). Semua baris yang memuat D-400 ke atas punya padanan di 09 (diperiksa dengan skrip per nomor D). Baris tanpa nomor OQ dan tanpa D-400 ke atas tidak saya periksa dengan skrip; pembandingan baris-demi-baris untuk kelompok itu belum dilakukan.
- Tautan: 0 rusak di luar pengecualian.
- D-xx: dipakai di baris "Keputusan terkait" tiap OQ dan tiap butir pekerjaan kode, serta di "Keputusan & alasan" (lihat bagian Risiko soal alasan).

## 3. Jumlah

| Hal | Jumlah |
|---|---|
| OQ terbuka (anchor `oq-NNN`) | 90 |
| Usulan menunggu user | 0 (DL-01 sampai DL-59 semuanya Disetujui; usulan WCAG 2.2 = OQ-155) |
| Butir pekerjaan kode terpisah | 54 |
| Butir keputusan teknis saat tiket (bukan OQ) | 6 |

## 4. Pemeriksaan tautan dan anchor

Skrip Python (`chk.py`, di scratchpad) memeriksa semua tautan relatif di dua berkas ke berkas dan anchor tujuan. Hasil: 6 tautan rusak, semuanya pengecualian yang diizinkan (berkas A lain): `README.md` (2), `01-product.md` (3), `_root/AGENTS.md` (1). Tidak ada anchor rusak.

Anchor 09 dibandingkan rujukan berkas lain:

```
grep -rhoE '09-open-items\.md#oq-[0-9]+' --include='*.md' --exclude-dir=_proses . | sort -u   # 59 nomor
grep -oE '<a id="oq-[0-9]+"' 09-open-items.md                                                  # 90 anchor
```

Hasil: semua nomor yang dirujuk berkas lain ada anchor-nya, **kecuali `oq-81`**. Anchor `#oq`, `#pekerjaan-kode-terpisah`, dan `#yang-ditunda` (08) ada. OQ-157 dan OQ-158 belum dirujuk sebagai tautan oleh berkas mana pun; anchor-nya tetap dibuat.

### Tautan ke 09 yang anchor-nya sengaja tidak dibuat (permintaan A)

| Berkas:baris | Tautan | Alasan | Keputusan |
|---|---|---|---|
| `design/06-accessibility.md:86` | `09-open-items.md#oq-81` | OQ-81 sudah dijawab user ("seperti ponsel"), jadi bukan OQ terbuka | D-331 (11) |

OQ-49 tidak punya tautan `#oq-49` di berkas mana pun (diperiksa dengan grep pola `#oq-49` dan `OQ-49]`); OQ-49 dianggap terjawab oleh D-439 butir (2). Menurut A, tautan `#oq-81` dibereskan A saat integrasi; berkas `design/06-accessibility.md` tidak saya ubah.

### Pemetaan rujukan ke butir

- `#pekerjaan-kode-terpisah` (54 rujukan): butir yang cocok ada per kelompok: izin langsung dan `getAllPermissions` (Akses: D-439); menu WhatsApp Admin cabang (Akses: D-481); `inspire`, fixture, `not->toContain`, `component(…, false)`, paket tak terpakai (Desain dan engineering: D-470, D-471); seeder (D-508); grid dan ukuran arbitrer, konstanta piksel, penjaga token kalender, jeda animasi (D-423, D-425, D-426, D-454, D-457); Badge dan SidebarRail (D-422); format bulan (D-468); primitif paginasi (D-420); pesan galat jadwal, toleransi, jadwal mundur, kartu "perlu ditangani" (Jadwal, sesi, dan pendaftaran); tes Spasi (D-487); notifikasi dan pemberitahuan jadwal mundur (WhatsApp dan notifikasi); laporan dan audit jadwal mundur (D-526, D-527). Pencocokan ini dari ingatan bahan dan nama topik, bukan pembandingan tiap baris rujukan satu per satu.
- `#yang-ditunda`: butir yang cocok = seluruh tabel "Yang ditunda" di 08 (uji beban, uji keamanan, UAT, README dan manual, uji perangkat nyata, rombak odontogram, cadangan, fitur starter kit, usulan UX, bukti merah lama).

## 5. Pertanyaan ke A dan jawabannya

Satu pertanyaan (`msg_61b24a17fbca`), lima hal; jawaban A (`msg_7adac8a4d3a7`):
1. OQ-81: tidak dibuat; tautan di design/06-accessibility.md:86 dibereskan A.
2. OQ-111: tetap terbuka (D-510).
3. OQ-49: tidak dimasukkan (D-439 butir 2).
4. Hal tanpa nomor OQ: bagian baru "Keputusan teknis saat tiket (bukan OQ)" untuk hal teknis WhatsApp (termasuk tanda [VERIFIKASI]) dan D-462; D-454 tahap 2 tetap di pekerjaan kode.
5. OQ yang tumpang tindih tetap berdiri sendiri dengan tautan "lihat juga" dua arah.

## 6. Di luar cakupan (tidak saya kerjakan, perlu keputusan A)

- Pemilik OQ yang saya tetapkan sendiri menurut domain terdekat karena bahan tidak menyebut berkas pemilik: OQ-15, 45, 46, 66, 67, 68, 69, 70, 90, 91, 113 sampai 117, 120, 123, 125, 127 sampai 132, 141, 143, 145, 148, 150 sampai 153, 156 sampai 158. Mohon ditinjau.
- Isi OQ-157 dan OQ-158 hanya judul (sumber: design/06-accessibility.md:86, catatan-09 baris 113); tidak ada rincian di bahan.
- Teks OQ lama (OQ-05 sampai OQ-91, OQ-110) saya ringkas dari peta dan decision log; opsi dan rekomendasi hanya ditulis bila bahan menyebutnya, jadi sebagian OQ tanpa opsi.
- Pada baris "Keputusan terkait" memakai D-xx di dalam bagian OQ dan pekerjaan kode (mengikuti K.3); aturan umum "D-xx hanya di Keputusan & alasan" tidak berlaku penuh di sana. Mohon A memutuskan bila perlu dipindah.
- Daftar "Keputusan & alasan" di 09 tidak memuat semua D-xx yang dirujuk; baris terakhirnya menunjuk berkas pemilik domain untuk alasan sisanya. Tidak ada alasan yang saya karang untuk D-xx yang alasannya tidak tertulis di bahan.
- Tabel posisi cabang di 08 hanya memuat hash yang saya periksa di git (`52c8d6b`, `d7b85de`, `cd7e2f0`, `41f600b`); hash `bbb394a`, `1dc6ec5`, `a94d892` dari catatan lama tidak dicantumkan.
- Tidak mengubah `design/06-accessibility.md`, berkas lain milik B/C, atau decision log.

## 7. Risiko

- Rujukan lintas berkas ke OQ (59 nomor) dicek terhadap anchor, tetapi tidak dicek apakah kalimat di berkas pemilik sesuai isi OQ di sini.
- Duplikasi OQ lama dan baru (OQ-40/126/142/147, OQ-41/144, OQ-43/149, OQ-47) dipertahankan sesuai A; berpotensi membingungkan pembaca.
- Beberapa isi OQ ditulis singkat dari judul saja; bila A punya teks lengkap, perlu ditambahkan.
- Tidak ada test yang dijalankan (D-401).

## 8. Commit

Satu commit atas nama user (Rezky Maulana) tanpa trailer `Co-Authored-By` dan tanpa penyebutan AI (D-22). Hash dan `git show --stat` dicatat di pesan `worker_done`.
