import { describe, expect, it } from 'vite-plus/test';

import {
    approvalRangeText,
    approvalsCountText,
    approvalsUrl,
    canApprove,
    eventStatusText,
    priorityAlertText,
    sessionPracticeText,
    splitByPriority,
} from '@/components/appointments/approval-options';

// design/04 §7.1 + D-122 butir 4: total di atas tabel dan rentang paginasi di bawah.
describe('approvalsCountText / approvalRangeText (design/04 §7.1, D-122 butir 4)', () => {
    it('total "{n} pendaftaran", nol tetap ditulis 0', () => {
        expect(approvalsCountText(32)).toBe('32 pendaftaran');
        expect(approvalsCountText(0)).toBe('0 pendaftaran');
    });

    it('rentang "{from}–{to} dari {total}" dengan tanda pisah en', () => {
        expect(approvalRangeText(1, 20, 32)).toBe('1–20 dari 32');
        expect(approvalRangeText(21, 21, 21)).toBe('21–21 dari 21');
    });
});

// D-121 (query filter nullable) + D-122 butir 3: hanya filter yang terisi masuk URL.
describe('approvalsUrl (D-121, D-122 butir 3)', () => {
    it('tanpa filter = /staff/approvals tanpa query', () => {
        expect(
            approvalsUrl({ doctor_id: null, branch_id: null, date: null }),
        ).toBe('/staff/approvals');
    });

    it('memuat doctor_id, branch_id, date hanya bila terisi', () => {
        const url = approvalsUrl({
            doctor_id: 3,
            branch_id: null,
            date: '2036-11-10',
        });

        expect(url).toContain('doctor_id=3');
        expect(url).toContain('date=2036-11-10');
        expect(url).not.toContain('branch_id');
    });
});

// D-120: Setujui hanya untuk sesi Open yang belum selesai; D-122 butir 8.
describe('canApprove (D-120, D-122 butir 8)', () => {
    it('sesi open dan belum selesai boleh disetujui', () => {
        expect(canApprove({ state: 'open', is_finished: false })).toBe(true);
    });

    it('sesi closed/cancelled atau sudah selesai tidak boleh', () => {
        expect(canApprove({ state: 'closed', is_finished: false })).toBe(false);
        expect(canApprove({ state: 'cancelled', is_finished: false })).toBe(
            false,
        );
        expect(canApprove({ state: 'open', is_finished: true })).toBe(false);
    });
});

// BOOK-17, D-121: baris is_priority dikelompokkan di atas per halaman, urutan server dipertahankan.
describe('splitByPriority / priorityAlertText (BOOK-17, D-121, D-122 butir 6)', () => {
    it('memisah baris prioritas dan lainnya dengan urutan asal', () => {
        const rows = [
            { id: 1, is_priority: true },
            { id: 2, is_priority: false },
            { id: 3, is_priority: true },
        ];

        expect(splitByPriority(rows)).toEqual({
            priority: [rows[0], rows[2]],
            others: [rows[1]],
        });
    });

    it('kalimat alert menyebut jumlah baris prioritas', () => {
        expect(priorityAlertText(2)).toBe(
            '2 pendaftaran menunggu untuk sesi hari ini atau yang sedang berjalan. Setujui atau tolak sebelum sesi berakhir.',
        );
    });
});

// D-122 butir 5/7: baris 2 kolom Sesi dan riwayat status.
describe('sessionPracticeText / eventStatusText (D-122 butir 5, 7)', () => {
    it('"{dokter} · {cabang}"', () => {
        expect(
            sessionPracticeText({
                doctor_name: 'drg. Heidi',
                branch_name: 'Cabang Cempaka',
            }),
        ).toBe('drg. Heidi · Cabang Cempaka');
    });

    it('perubahan status "{dari} → {ke}", dari kosong ditulis "—"', () => {
        expect(
            eventStatusText({
                from_status_label: null,
                to_status_label: 'Menunggu Persetujuan',
            }),
        ).toBe('— → Menunggu Persetujuan');
        expect(
            eventStatusText({
                from_status_label: 'Menunggu Persetujuan',
                to_status_label: 'Terdaftar',
            }),
        ).toBe('Menunggu Persetujuan → Terdaftar');
    });

    it('event tanpa perubahan status (mis. reordered) = null', () => {
        expect(
            eventStatusText({ from_status_label: null, to_status_label: null }),
        ).toBeNull();
    });
});
