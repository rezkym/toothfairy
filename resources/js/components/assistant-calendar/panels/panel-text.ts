/**
 * Teks panel bertumpuk kalender asisten (domains/08-assistant-calendar/ui.md §4 baris "Panel detail" sampai "Tombol tutup panel"; R0 S1).
 * Teks server (`status_label`, `source_label`, `actions.complete_reason`, label bagian catatan) tidak ditulis ulang di
 * sini. Teks kalender (toolbar, kartu, blok) ada di `calendar-text.ts` milik worker kalender.
 */
export const PANEL_TEXT = {
    close: 'Tutup',
    closePanel: 'Tutup panel',
    retry: 'Coba lagi',
    back: 'Kembali',
    detail: {
        title: 'Detail Pendaftaran',
        referenceLabel: 'No. Referensi',
        patientNameLabel: 'Nama pasien',
        loading: 'Memuat detail pendaftaran',
        loadFailed: 'Gagal memuat detail pendaftaran.',
        notFound: 'Pendaftaran tidak ditemukan.',
        sessionLabel: 'Sesi',
        // D-717: jadwal mundur aktif sesi pendaftaran ini.
        sessionDelay: (minutes: number) =>
            `Jadwal mundur sekitar ${minutes} menit`,
        queueLabel: 'No. antrean',
        doctorBranchLabel: 'Dokter & cabang',
        generalInfo: 'Informasi umum',
        fullName: 'Nama lengkap',
        medicalRecordNumber: 'No. RM',
        branch: 'Cabang',
        doctor: 'Dokter',
        source: 'Sumber',
        status: 'Status',
        fillExam: 'Isi catatan pemeriksaan',
        editExam: 'Edit catatan pemeriksaan',
        openVisit: 'Buka halaman kunjungan',
        complete: 'Selesai',
        railHistory: 'Riwayat kunjungan',
        railFiles: 'Lampiran',
        railProfile: 'Profil pasien',
        statusMenu: (statusLabel: string) => `Status: ${statusLabel}`,
        // v2 (domains/08-assistant-calendar/ui.md §4, D-315, D-316, D-323).
        approve: 'Setujui',
        reject: 'Tolak',
        move: 'Pindahkan…',
        rescheduleRequest: 'Pindah jadwal',
        rescheduleFromTitle: 'Jadwal lama',
    },
    statusActions: {
        check_in: 'Check-in',
        call: 'Panggil',
        mark_no_show: 'Tandai Tidak Hadir',
        restore: 'Pulihkan ke antrean',
        cancel: 'Batalkan pendaftaran',
    },
    cancelDialog: {
        title: (name: string) => `Batalkan pendaftaran ${name}?`,
        description: 'Kuota sesi akan dibuka untuk pasien lain.',
        reasonLabel: 'Alasan pembatalan',
        confirm: 'Batalkan pendaftaran',
    },
    noShowDialog: {
        title: (name: string) => `Tandai ${name} tidak hadir?`,
        description:
            'Tempat pasien di kuota sesi langsung dibuka kembali. Pasien bisa dipulihkan ke antrean nanti.',
        // D-699: bagi pasien tersisa setelah sesi lewat kalimat kedua = `no_show_notice` dari server (satu sumber), kalimat pertama tetap.
        descriptionWithNotice: (notice: string) =>
            `Tempat pasien di kuota sesi langsung dibuka kembali. ${notice}`,
        confirm: 'Tandai Tidak Hadir',
    },
    // D-640: isi dialog = pesan server apa adanya (queue.restore_session_full), jadi tanpa `description`.
    restoreFullDialog: {
        title: () => 'Sesi sudah penuh',
        confirm: 'Tetap pulihkan',
    },
    discardDialog: {
        title: 'Buang isian yang belum disimpan?',
        description: (name: string) =>
            `Perubahan pada catatan pemeriksaan ${name} tidak akan disimpan.`,
        confirm: 'Buang',
    },
    wizard: {
        title: 'Catatan Pemeriksaan',
        stepperLabel: 'Langkah catatan pemeriksaan',
        stepLabel: (step: number) => `Langkah ${step}`,
        stepDone: 'selesai',
        stepContentLabel: (step: number) => `Isi langkah ${step}`,
        infoDirect:
            'Isian diambil dari catatan yang sudah tersimpan. Perubahan Anda langsung disimpan sesuai delegasi dokter.',
        infoDirectWithRequest:
            'Isian diambil dari catatan yang sudah tersimpan. Perubahan pada bagian yang didelegasikan langsung disimpan; bagian lain dikirim ke dokter sebagai permintaan.',
        infoRequestChange:
            'Isian diambil dari catatan yang sudah tersimpan. Perubahan Anda dikirim ke dokter sebagai permintaan dan menunggu persetujuan.',
        unavailableTitle: 'Catatan belum bisa disimpan',
        unavailableBody:
            'Catatan pemeriksaan belum dibuat dokter. Minta dokter mengisinya atau memberi delegasi.',
        requestHelp: 'Dikirim ke dokter sebagai permintaan.',
        requestBadge: 'Menunggu dokter',
        readOnlyHelp: 'Hanya-baca.',
        viewHistory: 'Lihat riwayat kunjungan',
        files: 'Lampiran',
        fileVisible: 'Tampil ke pasien',
        fileHidden: 'Tidak tampil ke pasien',
        pickFiles: 'Pilih berkas',
        noFilePermission: 'Anda tidak punya izin mengelola lampiran.',
        visibility: 'Visibilitas',
        showToPatient: 'Tampilkan ke pasien',
        noVisibilityPermission: 'Anda tidak punya izin mengatur visibilitas.',
        reason: 'Alasan perubahan',
        reasonRequired: 'Alasan wajib diisi.',
        cancel: 'Batal',
        previous: 'Sebelumnya',
        next: 'Lanjut',
        save: 'Simpan',
        partialFailure: (error: string) =>
            `Perubahan langsung sudah tersimpan, tetapi permintaan perubahan belum terkirim. ${error}`,
        saveFailed: 'Gagal menyimpan. Periksa koneksi lalu coba lagi.',
        accessLost404: 'Anda tidak lagi punya akses ke pendaftaran ini.',
        accessLost403: 'Anda tidak punya izin menyimpan catatan ini.',
    },
    saveSummary: (saved: string[], pending: string[]) =>
        [
            saved.length > 0 ? `Tersimpan: ${saved.join(', ')}.` : null,
            pending.length > 0
                ? `Menunggu persetujuan dokter: ${pending.join(', ')}.`
                : null,
        ]
            .filter((part) => part !== null)
            .join(' '),
    /** Label bagian catatan di panel riwayat (JSON riwayat tanpa label; sama `MedicalRecordField::label`, domains/08-assistant-calendar/ui.md §4). */
    recordFields: {
        complaint: 'Keluhan',
        findings: 'Hasil pemeriksaan',
        diagnosis: 'Diagnosis',
        treatment: 'Tindakan',
        medication: 'Obat/resep',
        summary: 'Ringkasan pemeriksaan',
        recommendation: 'Rekomendasi perawatan',
    },
    history: {
        title: 'Riwayat Kunjungan',
        loading: 'Memuat riwayat kunjungan',
        emptyRecord: 'Catatan kunjungan ini belum diisi.',
        empty: 'Belum ada kunjungan sebelumnya.',
        loadFailed: 'Gagal memuat riwayat kunjungan.',
        openVisit: 'Buka kunjungan',
        count: (shown: number, total: number) => `${shown} dari ${total}`,
    },
    /** Dialog Pindahkan (domains/08-assistant-calendar/ui.md §4 "Dialog Pindahkan", D-316; toast sukses: jawaban orchestrator Q1 P2). */
    move: {
        titleButton: (name: string) => `Pindahkan ${name}`,
        titleReorder: (name: string) => `Ubah urutan ${name}?`,
        titleReschedule: (name: string, session: string) =>
            `Pindahkan ${name} ke sesi ${session}?`,
        destination: 'Tujuan',
        stayInSession: 'Tetap di sesi ini, ubah urutan',
        position: 'Posisi di antrean',
        positionFirst: 'Paling depan',
        positionAfter: (queueNumber: number, name: string) =>
            `Setelah nomor ${queueNumber} · ${name}`,
        sessionRow: (
            time: string,
            doctor: string,
            branch: string,
            remaining: number,
        ) => `${time} · ${doctor} · ${branch} · sisa ${remaining}`,
        otherDate: 'Pilih tanggal lain',
        effectReorder:
            'Urutan antrean sesi ini berubah. Nomor antrean tidak berubah.',
        effectReschedule:
            'Nomor antrean akan berubah: pasien masuk akhir antrean sesi tujuan dengan nomor baru, jadwal lama dibatalkan, dan pasien diberi tahu lewat notifikasi.',
        reasonReorder: 'Alasan perubahan urutan',
        reasonReschedule: 'Alasan pindah jadwal',
        submitReorder: 'Simpan urutan',
        submitReschedule: 'Pindahkan',
        alternatives: 'Sesi lain yang masih ada kuota',
        reload: 'Muat ulang',
        accessLost: 'Anda tidak lagi punya akses ke pendaftaran ini.',
        failed: 'Gagal menyimpan. Periksa koneksi lalu coba lagi.',
        // Putaran perbaikan R6 (teks baru, belum di domains/08-assistant-calendar/ui.md §4): 201 diterima tetapi respons tidak terbaca di klien.
        movedReload: (name: string) =>
            `${name} sudah dipindah. Kalender dimuat ulang.`,
        moved: (name: string, session: string, queueNumber: number) =>
            `${name} dipindah ke sesi ${session}, nomor antrean ${queueNumber}.`,
    },
    /** Panel "Perlu ditangani" (domains/08-assistant-calendar/ui-panels.md, PK-26, D-529); isi baris di `components/dashboard/needs-attention-text.ts`. */
    needsAttention: {
        title: 'Perlu ditangani',
    },
    /** Panel daftar pasien sesi (domains/08-assistant-calendar/ui.md §4 "Panel daftar sesi", D-313, D-317 (iv)). */
    sessionList: {
        title: (time: string) => `Pasien sesi ${time}`,
        meta: (doctor: string, branch: string, date: string) =>
            `${doctor} · ${branch} · ${date}`,
        running: 'Sedang berjalan',
        full: 'Penuh',
        filled: (filled: number, capacity: number) =>
            `Terisi ${filled}/${capacity}`,
        register: 'Daftarkan pasien',
        reorder: 'Atur urutan',
        fixed: 'Tidak bisa dipindah',
        moveUp: (name: string) => `Naikkan ${name}`,
        moveDown: (name: string) => `Turunkan ${name}`,
        reason: 'Alasan perubahan urutan',
        save: 'Simpan urutan',
        reload: 'Muat ulang',
        moveRow: (name: string) => `Pindahkan ${name}`,
        notApproved: 'Belum disetujui',
        approve: (name: string) => `Setujui ${name}`,
        reject: (name: string) => `Tolak ${name}`,
        pendingLabel: (name: string, time: string, isReschedule: boolean) =>
            `${name}, menunggu persetujuan, sesi ${time}${isReschedule ? ', permintaan pindah jadwal' : ''}`,
        // Pengumuman urutan sama antrean, domains/05-queue/ui.md §3 (`queue-reorder-panel.tsx`).
        moved: (name: string, position: number, count: number) =>
            `${name} dipindah ke posisi ${position} dari ${count}.`,
        // Teks baru P2 (belum di domains/08-assistant-calendar/ui.md §4; dicatat di laporan): pegangan drag dan pengumuman @dnd-kit/sortable.
        dragHandle: (name: string) => `Seret ${name}`,
        dragInstructions:
            'Tekan Spasi untuk mengambil. Panah atas dan bawah mengubah urutan. Tekan Spasi atau Enter untuk melepas, atau Esc untuk membatalkan.',
        dragStart: (name: string, position: number) =>
            `Diambil. ${name}, urutan ke-${position}.`,
        dragOver: (position: number) => `Urutan ke-${position}.`,
        dragCancel: (name: string) =>
            `Batal. ${name} kembali ke urutan semula.`,
    },
    walkIn: {
        title: 'Daftarkan pasien',
        submit: 'Daftarkan pasien',
        doctor: 'Dokter',
        branch: 'Cabang',
        session: 'Sesi',
        date: 'Tanggal',
        quota: 'Kuota',
        remaining: (count: number) => `Sisa kuota ${count}`,
        success: 'Pasien terdaftar',
        queueNumber: (count: number) => `Nomor antrean ${count}`,
        registerAnother: 'Daftarkan pasien lain',
        done: 'Selesai',
        alternatives: 'Sesi lain yang masih tersedia',
        remainingShort: (count: number) => `${count} sisa`,
        noAlternatives:
            'Belum ada sesi lain dengan kuota untuk dokter ini. Coba pilih dokter atau tanggal lain.',
        submitFailed:
            'Gagal mengirim pendaftaran. Periksa koneksi lalu coba lagi.',
        pickPatient: 'Pilih pasien dulu',
        completeNewPatient: 'Lengkapi data pasien baru dulu',
        checkIdentity: 'Centang "Identitas pasien sudah dicek" dulu',
    },
} as const;
