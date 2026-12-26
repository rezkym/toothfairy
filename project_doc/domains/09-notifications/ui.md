# 09-notifications · ui

| Kunci | Isi |
|---|---|
| Tujuan | Menjawab: bagaimana lonceng dan panel notifikasi tersusun, teks apa yang tampil, dan bagaimana keadaan memuat, kosong, galat, serta ukuran di 390, 768, dan 1440 px; juga tampilan pop-up petugas yang disepakati. |
| Sumber kebenaran | `resources/js/components/notifications/notification-bell.tsx`, `resources/js/components/app-top-bar.tsx`, `resources/js/layouts/patient/patient-top-bar.tsx`, `resources/js/lib/format-date.ts`, `resources/js/hooks/use-polling.ts` |
| Diselaraskan pada | `52c8d6b` |
| Baca bersama | [spec.md](spec.md) §4.3, [backend.md](backend.md) §5, [tests.md](tests.md), [design/03-layout-navigation.md](../../design/03-layout-navigation.md) (top bar), [design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md), [design/02-design-tokens.md](../../design/02-design-tokens.md), [design/05-ux-writing.md](../../design/05-ux-writing.md) |

## 1. Halaman

Tidak ada halaman notifikasi dan tidak ada route Inertia untuk notifikasi. Notifikasi hanya tampil sebagai panel yang terbuka dari lonceng di top bar.

| Tempat | Berkas | Syarat |
|---|---|---|
| Top bar aplikasi (kerangka dengan sidebar) | `resources/js/components/app-top-bar.tsx:58-62` (`TopBarBell`) dipasang oleh `resources/js/layouts/app/app-sidebar-layout.tsx:18` | hanya bila `auth.user` |
| Top bar pasien ponsel | `resources/js/layouts/patient/patient-top-bar.tsx:57-59`, dipasang oleh `resources/js/layouts/patient/patient-mobile-layout.tsx` | hanya bila `auth.user` |

- Kebutuhan portal pasien "Notifikasi" (daftar pesan dalam aplikasi yang ditandai telah dibaca) dipenuhi oleh panel lonceng untuk semua peran, bukan halaman tersendiri.
- Lonceng tidak ada di kerangka publik dan kerangka auth (tamu tidak punya notifikasi).
- Tidak ada tombol pesan atau chat di top bar; aplikasi tidak punya fitur chat.
- Pembagian kerangka menurut lebar layar dan peran: [design/03-layout-navigation.md](../../design/03-layout-navigation.md) (top bar dan kerangka pasien ponsel).
- Pop-up petugas untuk pemberitahuan WhatsApp (§3.3) tidak punya halaman sendiri; muncul di halaman aksi milik domain lain (persetujuan, antrean, kalender, sesi).

## 2. Susunan

**Lonceng** (di top bar, sisi kanan, sebelum menu avatar):

- tombol ikon bulat bergaya kaca, 44 px di semua lebar, ikon `Bell` 20 px;
- bila ada notifikasi belum dibaca, titik kecil di sudut kanan atas (10 px menurut kode: `size-2.5`, `notification-bell.tsx:157`; warna `--danger-solid`, bercincin 2 px `--glass-border`), tanpa angka. aturan yang diputuskan menyebut 8 px (lihat [spec.md](spec.md) §7); selisihnya di [spec.md](spec.md) §8 butir 4;
- tooltip "Notifikasi".

**Panel** (terbuka langsung di bawah lonceng), dari atas ke bawah:

1. **Header:** judul "Notifikasi" (16 px, tebal 600). Bila ada belum dibaca, di sebelahnya lencana netral berisi jumlah belum dibaca, dan di kanan tombol ghost kecil "Tandai semua dibaca". Tanpa belum dibaca: hanya judul.
2. **Daftar** notifikasi terbaru (paling banyak 20, [spec.md](spec.md) §4.3), bergulir di dalam panel.
3. Tidak ada footer dan tidak ada tautan "Lihat semua".

**Baris notifikasi** (tombol ghost selebar panel, tinggi minimum 64 px, dua tingkat):

| Bagian | Isi |
|---|---|
| Titik kiri | titik `--brand-pink` 8 px bila belum dibaca (pengecualian kontras untuk titik kecil; artinya juga disampaikan lewat huruf tebal dan teks tersembunyi "Belum dibaca"); kosong bila sudah dibaca |
| Judul | nama pasien (`patient_name`), 14 px, tebal 600 bila belum dibaca dan 400 bila sudah |
| Kalimat | isi `message`, 14 px abu; tidak tampil bila `patient_name` kosong |
| Waktu | waktu relatif 12 px abu di kanan, angka tabular (§4) |

Bila `patient_name` kosong, kalimat `message` menjadi judul dan baris kedua tidak ada (notifikasi delegasi dan kode reset).

Sumber: `notification-bell.tsx:49-225,318-375`.

## 3. Komponen domain

### 3.1 `NotificationBell` (`components/notifications/notification-bell.tsx`)

Satu komponen memuat lonceng, panel, dan baris. Tipe item `NotificationItem` = enam field `NotificationResource` ([backend.md](backend.md) §5.1).

| Aspek | Perilaku | Sumber |
|---|---|---|
| Primitive panel | `Root`, `Trigger`, `Content`, `Title` dari `@radix-ui/react-dialog` dalam mode modal, tanpa Portal dan tanpa Overlay, diletakkan di pembungkus `relative` lonceng. Tidak memakai `ui/popover`, walau `resources/js/components/ui/popover.tsx` kini ada di kit (dipakai pemilih tanggal) | `notification-bell.tsx:2,137-173` |
| Jumlah belum dibaca | `usePolling` ke `polling.notifications.unread-count` tiap 10 detik; setelah tandai dibaca memakai `unread_count` dari flash respons lewat callback per-visit `onFlash`. Yang diterima paling akhir yang tampil: polling yang lebih baru dari flash menggantikan angka flash | `notification-bell.tsx:51-59,83-97,227-242` |
| Membuka panel | `router.reload({ only: ['notifications'], async: true })`; galat HTTP atau jaringan menampilkan keadaan galat di dalam panel (modal galat Inertia dicegah) | `notification-bell.tsx:63-81` |
| Klik baris belum dibaca | `POST notifications.read`; bila baris punya `url`: setelah selesai panel ditutup dan halaman `url` dibuka; bila tanpa `url`: hanya ditandai dibaca, panel tetap terbuka | `notification-bell.tsx:104-126` |
| Klik baris sudah dibaca | Bila punya `url`: langsung dibuka tanpa POST; tanpa `url`: tidak ada aksi | `notification-bell.tsx:104-111` |
| Tandai semua dibaca | `POST notifications.read-all` | `notification-bell.tsx:199-205` |
| Opsi kunjungan tandai dibaca | `only: ['notifications']`, `preserveScroll`, `preserveState`, `async`; respons redirect `back()` membawa daftar terbaru dan flash dalam satu request | `notification-bell.tsx:83-97` |
| Fokus | Saat panel terbuka fokus pindah ke judul panel (`tabIndex=-1`); Esc atau klik di luar menutup panel dan fokus kembali ke lonceng; Tab bergerak di dalam panel | `notification-bell.tsx:169-172` |
| Atribut lonceng | `aria-haspopup="dialog"`, `aria-expanded`, `aria-label` "Notifikasi" atau "Notifikasi, N belum dibaca" | `notification-bell.tsx:60-61,148`; `tests/Browser/NotificationPanelTest.php:94-121` |
| Tanpa toast | Notifikasi baru dan tandai dibaca tidak memunculkan toast | [spec.md](spec.md) §4.3 butir 5 |

Atribut `data-test`: `notification-bell`, `notification-bell-dot`, `notification-panel`, `notification-panel-title`, `notification-panel-count`, `notification-item` (dengan `data-state` `unread` atau `read`), `notification-item-title`, `notification-item-message`, `notification-item-time`, `notification-skeleton`, `notification-mark-all`, `notification-retry`.

Komponen kit yang dipakai: `Button` (ghost), `Badge` (tone netral), `Skeleton`, `Tooltip` (`resources/js/components/ui/`). Aturan umum komponen: [design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md).

### 3.2 Waktu relatif

`formatRelativeDateTime(iso, timeZone)` (`resources/js/lib/format-date.ts:152-169`), zona dari shared prop `clinicTimezone` (`config('clinic.timezone')`):

| Waktu notifikasi | Tampil |
|---|---|
| Hari yang sama di zona klinik | `Hari ini, 14.32` |
| Sehari sebelumnya | `Kemarin, 14.32` |
| Lebih lama | `9 Nov 2026, 14.32` (`formatDateTime`: tanggal, bulan singkat, tahun, jam dan menit 24 jam) |

### 3.3 Pop-up petugas pemberitahuan WhatsApp

Aturan dari [spec.md](spec.md) §4.4:

- muncul saat petugas menyimpan aksi yang memicu pesan (setujui, tolak, pindah jadwal atau ubah jam sesi, batalkan, tandai Tidak Hadir, batalkan sesi);
- bertanya apakah perubahan diberitahukan ke pasien lewat WhatsApp;
- pilihan bawaan "Kirim"; pilihan lain "Jangan kirim";
- menampilkan nama pasien dan nomor tujuan;
- bila penerima anggota keluarga ber-HP: pilihan "anggota saja" atau "anggota dan akun induk" ([01-auth-account/spec.md](../01-auth-account/spec.md) §4);
- aksi yang mengenai banyak pasien (setujui terpilih, Tandai Tidak Hadir terpilih, ubah jam sesi, batalkan sesi): pop-up muncul sekali dengan daftar nama dan nomor semua pasien terdampak, satu pilihan Kirim atau Jangan kirim, dan cara mengecualikan pasien tertentu ([spec.md](spec.md) §4.4 butir 3);
- fokus keyboard, urutan Tab, dan Esc mengikuti aturan dialog di [design/04-components/05-overlays-feedback.md](../../design/04-components/05-overlays-feedback.md).

**Komponen (D-847).** Pilihan kirim bukan pop-up kedua; ia menjadi bagian dialog konfirmasi aksi yang sudah ada, sehingga petugas tetap menekan satu tombol utama.

| Berkas | Isi |
|---|---|
| `components/whatsapp/whatsapp-send-choice.tsx` | Fieldset "Pesan WhatsApp ke pasien" (`WhatsappSendChoice`, baris 258): ToggleGroup tunggal Kirim / Jangan kirim (bawaan Kirim, nilai kosong dari Radix diabaikan), satu baris per pasien, pilihan penerima, kotak centang di mode banyak, keadaan memuat dan galat. Juga hook `useWhatsappSend` / `useAppointmentWhatsappSend` (baris 196, 219), `toWhatsappFields` (baris 147) yang menghasilkan field kontrak D-846, dan petunjuk Alasan `WhatsappReasonHint` (baris 184). |
| `components/whatsapp/whatsapp-send-dialog.tsx` | `WhatsappSendDialog` (baris 70): dialog untuk aksi yang sebelumnya tanpa dialog, yaitu Setujui satu pendaftaran (memuat pratinjau sendiri) dan ubah tanggal/jam serta batalkan sesi (pratinjau dimuat sheet sesi). Prop `change` bernilai `time` atau `cancel` (D-857). |
| `hooks/use-whatsapp-recipients.ts` | `useAppointmentWhatsappRecipients` (baris 130, `POST staff.appointments.whatsapp-recipients`) dan `useSessionWhatsappRecipients` (baris 153, `GET staff.sessions.whatsapp-recipients`, D-853); hanya meminta saat id diberikan, yaitu saat dialog terbuka atau saat sheet sesi menyimpan perubahan jam atau status Dibatalkan. |

**Isi fieldset.**

- Baris penerima memakai nomor lokal utuh `formatPhone` (keputusan user G5 §10):
  - pasien tanpa akun atau Diri sendiri: `{nama} · {nomor}`;
  - anggota ber-HP: `{nama} · {nomor} (anggota) · {nomor akun} (akun {nama akun})`;
  - anggota tanpa HP: `{nama} · {nomor akun} (akun {nama akun})`;
  - tanpa nomor: `{nama}` dengan teks bantu "Nomor HP belum ada.".
- Baris hanya menampilkan nomor yang akan menerima pesan: memilih "Anggota saja" menyembunyikan nomor akun induk (keputusan mandor paket pemberitahuan: yang terlihat sama dengan yang dikirimi).
- Anggota keluarga ber-HP (`needs_recipient_choice`) mendapat ToggleGroup "Penerima untuk {nama}": "Anggota saja" / "Anggota dan akun induk", bawaan "Anggota dan akun induk" (D-848). Disembunyikan saat "Jangan kirim".
- Mode banyak pasien: kotak centang "Kirim ke {nama}" per baris, tercentang bawaan; nonaktif untuk baris tanpa nomor dan untuk semua baris saat "Jangan kirim". Baris yang dilepas dikirim sebagai `whatsapp_excluded_ids`.
- Daftar panjang bergulir di dalam badan dialog, tanpa gulir mendatar di 390 px.
- `not_found_count` pratinjau tidak ditampilkan; daftar hanya memuat baris yang ditemukan.
- Memuat: Skeleton seukuran baris dengan teks tersembunyi "Memuat penerima WhatsApp". Galat: Alert danger "Gagal memuat penerima WhatsApp." dengan tombol "Coba lagi".
- Selama memuat atau galat, tombol utama dialog nonaktif bila Kirim terpilih; memilih "Jangan kirim" mengaktifkannya. Pilihan tidak berpindah sendiri.
- Galat server pada field `whatsapp_*` tampil sebagai Alert danger di dalam dialog yang tetap terbuka, bukan toast.

**Petunjuk Alasan (D-845).** Petunjuk WhatsApp tampil sebagai teks bantu di bawah kolom Alasan hanya bila Kirim terpilih dan sedikitnya satu penerima punya nomor. Petunjuk privasi lama di dialog yang sama tetap tampil. `aria-describedby` berurutan: galat, petunjuk lama, petunjuk WhatsApp (`{field}-whatsapp-hint`). Teksnya satu konstanta `WHATSAPP_REASON_HINT` (`whatsapp-send-choice.tsx:47`).

**Tempat pemasangan.**

| Aksi | Berkas | Mode |
|---|---|---|
| Tolak | `components/appointments/reject-dialog.tsx` (Persetujuan, dashboard, kalender) | satu |
| Batal oleh petugas | `components/appointments/staff-cancel-appointment-dialog.tsx`; cabang batal di `components/assistant-calendar/panels/status-confirm-dialog.tsx` | satu |
| Tandai Tidak Hadir | `components/queue/mark-no-show-dialog.tsx`; cabang Tidak Hadir di `status-confirm-dialog.tsx` | satu |
| Pindah jadwal oleh petugas | `components/booking/reschedule-confirm-dialog.tsx` (walk-in mode ubah jadwal); `components/assistant-calendar/panels/move-appointment-dialog.tsx` hanya saat pindah ke sesi lain (urut ulang di sesi yang sama tidak mengirim pesan) | satu |
| Setujui terpilih, Tidak Hadir terpilih | `components/appointments/selected-appointments-dialog.tsx` | banyak |
| Setujui satu | `WhatsappSendDialog` dari `pages/staff/approvals/index.tsx` (baris dan sheet) dan `components/assistant-calendar/panels/use-approve-appointment.tsx` (panel, kartu menunggu di kisi, dashboard asisten) | satu |
| Ubah tanggal/jam sesi, batalkan sesi | `components/sessions/session-sheet.tsx` + `WhatsappSendDialog` | banyak |
| Simpan jadwal mundur yang mengubah menit | `pages/staff/queue/show.tsx` + `components/whatsapp/session-delay-whatsapp-dialog.tsx` | jumlah saja |

**Ubah tanggal/jam sesi.** Saat Simpan ditekan dan tanggal atau jam berbeda dari nilai tersimpan, sheet meminta pratinjau `change=time` lebih dulu (tombol Simpan berputar). Pratinjau kosong: sesi disimpan langsung tanpa field `whatsapp_*` (D-856). Ada pasien atau pratinjau gagal: dialog "Beri tahu {N} pasien tentang perubahan jam sesi?" terbuka (dalam keadaan galat bila gagal) dengan Alasan (opsional) `whatsapp_reason` maksimal 255 karakter; "Simpan perubahan" mengirim form sheet bersama field pilihan. Dialog dirender di luar `<form>` sheet agar submit dialog tidak ikut mengirim form sheet.

**Batalkan sesi (D-857).** Saat Simpan ditekan pada sesi yang ada dan Status berubah dari selain Dibatalkan menjadi Dibatalkan, sheet meminta pratinjau `change=cancel` lebih dulu (tombol Simpan berputar). Pratinjau kosong (tidak ada pendaftaran yang ikut batal): sesi disimpan langsung tanpa field `whatsapp_*`. Ada pasien atau pratinjau gagal: dialog "Beri tahu {N} pasien tentang pembatalan sesi?" terbuka dengan isi yang sama seperti dialog ubah jam (satu pilihan Kirim / Jangan kirim, kotak "Kirim ke {nama}" per pasien, pilihan penerima anggota, Alasan (opsional) maksimal 255 karakter dengan petunjuk WhatsApp saat Kirim) dan tombol "Simpan perubahan". Bila jam dan Status berubah bersamaan, hanya dialog batal sesi yang muncul. Galat server di luar `whatsapp_*` (mis. pasien Sedang Diperiksa) menutup dialog dan fokus tetap di isian Status bergalat tanpa pesan apa pun.

**Kalender.** Selama dialog Setujui terbuka atau menyimpan, reload berkala dijeda lewat `onSavingChange` / `paused` yang sudah ada, sehingga dialog dan fokus tidak berubah.

**Pop-up pemberitahuan jadwal mundur.** Komponen `components/whatsapp/session-delay-whatsapp-dialog.tsx` (`SessionDelayWhatsappDialog`), dipasang di `pages/staff/queue/show.tsx`; aturan di [spec.md](spec.md) §4.11. Berbeda dari pop-up di atas, pop-up ini tidak memuat daftar pasien, pilihan penerima, atau kolom alasan: hanya jumlah N dan pilihan kirim atau tidak.

- Muncul setelah petugas menyimpan tanda jadwal mundur di halaman antrean ([05-queue/ui.md](../05-queue/ui.md) §3) dan server menyertakan flash `delayWhatsapp` (sesi asal, id riwayat, jumlah calon penerima). Server yang menentukan kapan; halaman menyalin flash itu sekali per simpanan, jadi polling dan muat ulang parsial tidak membuka atau menutupnya.
- Muncul sesudah dialog jadwal mundur menutup, dan muncul lagi tiap petugas menyimpan angka menit yang berubah.
- Susunan: judul "Kirim pemberitahuan ke N pasien yang belum dilayani?" (N dari server; satu pasien tetap "1 pasien"), satu kalimat akibat, lalu dua tombol: "Jangan kirim" (outline) dan "Kirim" (utama, satu-satunya tombol utama). Di ponsel footer bertumpuk dengan "Kirim" di atas; mulai 640 px sejajar kanan. Lebar `sm:max-w-120`.
- Fokus awal di judul (`tabIndex={-1}`), bukan di tombol, supaya Enter ganda tepat sesudah Simpan tidak mengirim pesan yang tidak bisa ditarik. Tab pertama dari judul mencapai "Jangan kirim", lalu "Kirim". Judul berfokus memakai cincin fokus token ([06-accessibility.md](../../design/06-accessibility.md) §Fokus keyboard) dan margin kanan untuk tombol ×, sehingga kotak judul beserta cincinnya tidak menumpuk tombol ×.
- Klik di luar pop-up tidak menutupnya. Esc, tombol × dan "Jangan kirim" menutup tanpa permintaan ke server; tanda jadwal mundur tetap tersimpan. Selama "Kirim" memproses, "Jangan kirim" nonaktif dan Esc serta × tidak menutup; sesudah selesai atau gagal, termasuk jaringan putus, ketiganya bekerja lagi.
- "Kirim" mengirim `POST staff.queue.delay.whatsapp` dengan `history_ids` dari flash. Memproses: tombol "Kirim" nonaktif dengan Spinner di depan label tanpa mengubah label. Berhasil: pop-up menutup dan toast datang dari flash server ([05-queue/backend.md](../05-queue/backend.md) §7).
- Galat bisnis dari server (kunci `status`, mis. tanda sudah diubah petugas lain) dan galat jaringan atau server tampil sebagai Alert danger di dalam pop-up; pop-up tetap terbuka dan "Kirim" bisa ditekan lagi (kiriman ganda ditolak server). Sesudah memproses selesai, fokus kembali ke judul (sama dengan fokus awal), tidak tertinggal di kotak dialog.
- Sesudah menutup, apa pun pilihannya, fokus ke "Ubah" ([05-queue/ui.md](../05-queue/ui.md) §3).

## 4. Teks UI khusus domain

Teks baku umum (tombol, tanggal, dan sebagainya): [design/05-ux-writing.md](../../design/05-ux-writing.md).

**Panel notifikasi (keadaan sekarang)**

| Tempat | Teks | Sumber |
|---|---|---|
| Judul panel | `Notifikasi` | `notification-bell.tsx:182` |
| Tooltip lonceng | `Notifikasi` | `notification-bell.tsx:163` |
| `aria-label` lonceng | `Notifikasi` atau `Notifikasi, N belum dibaca` | `notification-bell.tsx:60-61` |
| Tombol header | `Tandai semua dibaca` | `notification-bell.tsx:207` |
| Teks tersembunyi baris belum dibaca | `Belum dibaca` | `notification-bell.tsx:348` |
| Kosong | `Belum ada notifikasi.` | `notification-bell.tsx:298` |
| Galat | `Gagal memuat notifikasi.` dan tombol `Coba lagi` | `notification-bell.tsx:279,289` |
| Teks tersembunyi saat memuat | `Memuat notifikasi` | `notification-bell.tsx:270` |

**Kalimat isi notifikasi** (kolom `message`): 18 kelas, teks lengkap dan berkas bahasanya di [backend.md](backend.md) §6.2. Judul baris selalu nama pasien bila ada, agar anggota keluarga tidak tertukar.

**Pop-up Kirim WhatsApp di layar petugas (D-847; kata ditetapkan mandor)**

| Tempat | Teks | Sumber |
|---|---|---|
| Judul fieldset | `Pesan WhatsApp ke pasien` | `whatsapp-send-choice.tsx:51` |
| Pilihan | `Kirim` / `Jangan kirim` | `whatsapp-send-choice.tsx:52-53` |
| Label pilihan penerima | `Penerima untuk {nama}` | `whatsapp-send-choice.tsx:54` |
| Pilihan penerima | `Anggota saja` / `Anggota dan akun induk` | `whatsapp-send-choice.tsx:55-56` |
| Kotak centang mode banyak | `Kirim ke {nama}` | `whatsapp-send-choice.tsx:57` |
| Penanda peran nomor | `(anggota)`, `(akun {nama})` | `whatsapp-send-choice.tsx:58-59` |
| Baris tanpa nomor | `Nomor HP belum ada.` | `whatsapp-send-choice.tsx:61` |
| Teks tersembunyi saat memuat | `Memuat penerima WhatsApp` | `whatsapp-send-choice.tsx:62` |
| Galat pratinjau | `Gagal memuat penerima WhatsApp.` dan tombol `Coba lagi` | `whatsapp-send-choice.tsx:63-64` |
| Dialog Setujui satu | Judul `Setujui pendaftaran {nama}?`, kalimat `Pasien mendapat nomor antrean di sesi ini.`, tombol `Kembali` / `Setujui` | `whatsapp-send-dialog.tsx:52-54` |
| Dialog ubah jam sesi | Judul `Beri tahu {N} pasien tentang perubahan jam sesi?`, label `Alasan (opsional)`, tombol `Kembali` / `Simpan perubahan` | `whatsapp-send-dialog.tsx:55-60` |
| Dialog batalkan sesi (D-857) | Judul `Beri tahu {N} pasien tentang pembatalan sesi?`, label `Alasan (opsional)`, tombol `Kembali` / `Simpan perubahan` | `whatsapp-send-dialog.tsx:55-62` |

**Teks pemberitahuan WhatsApp dan petunjuk**

`:jam` adalah awal gangguan dalam format `HH.mm` dan singkatan zona, misalnya `10.02 WIB`. Gunakan zona klinik untuk nomor utama dan layanan WhatsApp. Untuk nomor cabang, gunakan zona cabang dan tampilkan nama cabang apa adanya.

| Tempat | Teks |
|---|---|
| Petunjuk di bawah kolom Alasan, hanya bila pesan WhatsApp akan dikirim (D-845; `whatsapp-send-choice.tsx:47`) | "Alasan ini ikut dikirim ke WhatsApp pasien. Jangan tulis keluhan atau hal medis." |
| Lonceng gagal kirim | "Pesan WhatsApp ke :nama gagal terkirim. Silakan hubungi pasien." |
| Gangguan nomor utama | "WhatsApp nomor utama terputus sejak :jam. Kode OTP tidak terkirim. Buka halaman WhatsApp." |
| Gangguan nomor cabang | "WhatsApp :cabang terputus sejak :jam. Pemberitahuan cabang tidak terkirim. Buka halaman WhatsApp." |
| Nomor utama pulih | "WhatsApp nomor utama tersambung kembali." |
| Nomor cabang pulih | "WhatsApp :cabang tersambung kembali." |
| Gangguan layanan | "Layanan WhatsApp tidak menjawab sejak :jam. Kode OTP dan pemberitahuan tidak terkirim." |
| Layanan pulih | "Layanan WhatsApp sudah berjalan kembali." |
| Pop-up jadwal mundur, judul (`session-delay-whatsapp-dialog.tsx:24`) | "Kirim pemberitahuan ke N pasien yang belum dilayani?" |
| Pop-up jadwal mundur, kalimat akibat (`session-delay-whatsapp-dialog.tsx:26`) | "Pasien menerima perkiraan menit mundur lewat WhatsApp, tanpa alasan." |
| Pop-up jadwal mundur, tombol (`session-delay-whatsapp-dialog.tsx:27–28`) | "Jangan kirim" dan "Kirim" |
| Pop-up jadwal mundur, galat jaringan atau server (`session-delay-whatsapp-dialog.tsx:29`) | "Gagal mengirim pemberitahuan. Periksa koneksi lalu coba lagi." |

Isi pesan WhatsApp ke pasien (pola dan contoh): [backend.md](backend.md) §7.2.

## 5. Keadaan

| Keadaan | Tampilan | Sumber |
|---|---|---|
| Memuat (panel baru dibuka) | Tiga baris skeleton setinggi baris asli (tinggi minimum 64 px) di daftar; `aria-busy` pada daftar; teks tersembunyi "Memuat notifikasi" | `notification-bell.tsx:257-273` |
| Kosong | "Belum ada notifikasi." di tengah panel | `notification-bell.tsx:295-301` |
| Galat memuat (HTTP atau jaringan) | "Gagal memuat notifikasi." (`role="alert"`) dan tombol ghost "Coba lagi" yang memuat ulang di dalam panel | `notification-bell.tsx:275-293` |
| Ada belum dibaca | Titik di lonceng, `aria-label` memuat jumlah, lencana jumlah dan tombol "Tandai semua dibaca" di header | `notification-bell.tsx:153-159,184-210` |
| Nol belum dibaca atau polling belum menjawab | `aria-label` "Notifikasi" tanpa titik; header hanya judul | `notification-bell.tsx:59-61` |
| Polling gagal atau data basi | Penanganan umum polling ada di [02-architecture.md](../../02-architecture.md) §Polling; lonceng sendiri tidak menampilkan penanda basi khusus `[VERIFIKASI]` | `use-polling.ts` |

## 6. Responsif (390 / 768 / 1440)

Ukuran dari token dan kelas skala (tanpa piksel mentah, kecuali satu nilai persen tinggi layar):

| Lebar | Posisi dan ukuran panel | Kelas |
|---|---|---|
| ≥ 768 px (768, 1440) | Lebar 380 px, tinggi maksimum 480 px (isi bergulir di dalam), rata kanan dengan lonceng, jarak 8 px di bawah lonceng, radius 16 px, bayangan `shadow-float`, latar `bg-popover` tanpa garis tepi | `md:absolute md:inset-x-auto md:top-full md:right-0 md:mt-2 md:max-h-120 md:w-95 rounded-2xl shadow-float` |
| < 768 px (390) | Selebar layar dengan margin 8 px kiri dan kanan, tepat di bawah top bar (56 px), tinggi maksimum 70% tinggi layar | `fixed inset-x-2 top-14 max-h-[70svh]` |

- Header panel: padding 16 px (20 px di ≥ 768); daftar padding 8 px; baris `px-2 py-3` (`md:px-3`), jarak titik, teks, dan waktu `gap-3`; garis bawah header `border-rule`.
- Tombol "Tandai semua dibaca" dan "Coba lagi": tinggi 44 px di ponsel dan 32 px di ≥ 768 (`h-11 md:h-8`) agar target sentuh ≥ 44 px.
- Panel tidak pernah keluar layar dan tidak ada gulir horizontal di ketiga lebar; terukur oleh `tests/Browser/NotificationPanelTest.php:193-231` ([tests.md](tests.md) §2).
- Pasien di ponsel memakai lonceng di top bar pasien; ukuran lonceng tetap 44 px.
- Cincin fokus mengikuti aturan umum ([design/06-accessibility.md](../../design/06-accessibility.md)).
