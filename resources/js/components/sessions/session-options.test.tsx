import { describe, expect, it } from 'vite-plus/test';

import {
    APPOINTMENT_STATUS_TONE,
    appointmentStatusTone,
    branchOptions,
    isAffected,
    filledText,
    formatSessionDate,
    formatSessionTime,
    isCompleteDate,
    SESSION_STATE_TONE,
    sessionLocalDate,
    sessionLocalTime,
    sessionsCountText,
} from '@/components/sessions/session-options';
import type { SessionDoctor } from '@/components/sessions/session-options';

// 03-system-design §2.2 (D-100): waktu sesi ISO-8601 UTC; UI memformat di `branch_timezone` (design/07 §3, D-102).
describe('sessionLocalDate / sessionLocalTime (D-102: nilai awal sheet Ubah dalam zona cabang)', () => {
    it('mengubah UTC ke tanggal Y-m-d dan jam HH:mm lokal cabang WIB', () => {
        expect(
            sessionLocalDate('2036-11-10T01:00:00.000000Z', 'Asia/Jakarta'),
        ).toBe('2036-11-10');
        expect(
            sessionLocalTime('2036-11-10T01:00:00.000000Z', 'Asia/Jakarta'),
        ).toBe('08:00');
    });

    it('tanggal lokal bergeser ke hari berikutnya bila jam UTC sudah lewat tengah malam lokal (WIT)', () => {
        expect(
            sessionLocalDate('2036-11-09T16:30:00.000000Z', 'Asia/Jayapura'),
        ).toBe('2036-11-10');
        expect(
            sessionLocalTime('2036-11-09T16:30:00.000000Z', 'Asia/Jayapura'),
        ).toBe('01:30');
    });

    it('jam tengah malam ditulis 00, bukan 24', () => {
        expect(
            sessionLocalTime('2036-11-09T17:00:00.000000Z', 'Asia/Jakarta'),
        ).toBe('00:00');
    });
});

// design/07 §3: tanggal ringkas tabel `d MMM yyyy`; rentang sesi `HH.mm–HH.mm` + singkatan zona (D-102 butir 5).
describe('formatSessionDate / formatSessionTime (D-102 butir 5)', () => {
    it('tanggal ringkas di zona cabang', () => {
        expect(
            formatSessionDate('2036-11-09T17:30:00.000000Z', 'Asia/Jakarta'),
        ).toBe('10 Nov 2036');
    });

    it('rentang jam lokal cabang dengan singkatan zona', () => {
        expect(
            formatSessionTime({
                starts_at: '2036-11-10T00:00:00.000000Z',
                ends_at: '2036-11-10T00:30:00.000000Z',
                branch_timezone: 'Asia/Makassar',
            }),
        ).toBe('08.00–08.30 WITA');
    });
});

// design/04 §5.2: SessionState open → success, closed → neutral, cancelled → danger.
describe('SESSION_STATE_TONE (design/04 §5.2)', () => {
    it('memetakan tiga state ke tone badge', () => {
        expect(SESSION_STATE_TONE).toEqual({
            open: 'success',
            closed: 'neutral',
            cancelled: 'danger',
        });
    });
});

describe('filledText / sessionsCountText (D-102 butir 4–5)', () => {
    it('terisi/kapasitas, nol ditulis 0 (design/04 §10)', () => {
        expect(filledText({ filled_capacity: 2, capacity: 5 })).toBe('2/5');
        expect(filledText({ filled_capacity: 0, capacity: 12 })).toBe('0/12');
    });

    it('total di atas tabel', () => {
        expect(sessionsCountText(3)).toBe('3 sesi');
        expect(sessionsCountText(0)).toBe('0 sesi');
    });
});

const DOCTORS: SessionDoctor[] = [
    {
        id: 1,
        display_name: 'drg. Satu',
        branches: [
            { id: 2, name: 'Cabang B', timezone: 'Asia/Jakarta' },
            { id: 3, name: 'Cabang C', timezone: 'Asia/Makassar' },
        ],
    },
    {
        id: 4,
        display_name: 'drg. Dua',
        branches: [
            { id: 1, name: 'Cabang A', timezone: 'Asia/Jakarta' },
            { id: 2, name: 'Cabang B', timezone: 'Asia/Jakarta' },
        ],
    },
];

// D-102 butir 3: opsi Cabang = cabang dokter terpilih, atau gabungan semua dokter tanpa duplikat.
describe('branchOptions (D-102 butir 3)', () => {
    it('tanpa dokter terpilih: gabungan cabang semua dokter tanpa duplikat, urut ID', () => {
        expect(branchOptions(DOCTORS, null).map((branch) => branch.id)).toEqual(
            [1, 2, 3],
        );
    });

    it('dengan dokter terpilih: hanya cabang dokter itu', () => {
        expect(branchOptions(DOCTORS, 1).map((branch) => branch.id)).toEqual([
            2, 3,
        ]);
    });

    it('dokter tidak dikenal: tanpa opsi', () => {
        expect(branchOptions(DOCTORS, 99)).toEqual([]);
    });
});

// D-102 butir 3: filter tanggal langsung diterapkan; saat tahun diketik digit demi digit, browser memberi nilai
// sementara (mis. 0203-11-10) yang tidak boleh memicu kunjungan.
describe('isCompleteDate (D-102 butir 3)', () => {
    it('menerima tanggal Y-m-d lengkap', () => {
        expect(isCompleteDate('2036-11-10')).toBe(true);
    });

    it('menolak nilai kosong, tahun berawalan nol, dan format lain', () => {
        for (const value of ['', '0203-11-10', '0002-11-10', '10/11/2036']) {
            expect(isCompleteDate(value)).toBe(false);
        }
    });
});

// design/04 §5.1 (AppointmentStatus → tone), dipakai daftar terdampak sheet Ubah sesi (D-104).
describe('APPOINTMENT_STATUS_TONE / appointmentStatusTone (design/04 §5.1, D-104)', () => {
    it('memetakan setiap AppointmentStatus ke tone design/04 §5.1', () => {
        expect(APPOINTMENT_STATUS_TONE).toEqual({
            pending_approval: 'warning',
            rejected: 'danger',
            registered: 'info',
            waiting: 'brand',
            in_service: 'brand-solid',
            completed: 'success',
            late: 'warning',
            no_show: 'danger',
            cancelled: 'neutral',
        });
    });

    it('status tak dikenal memakai tone neutral', () => {
        expect(appointmentStatusTone('registered')).toBe('info');
        expect(appointmentStatusTone('unknown')).toBe('neutral');
    });
});

// 03-system-design §2.2 (D-103): badge warning diturunkan dari `affected_appointments.length > 0`.
describe('isAffected (D-103, D-104)', () => {
    const affected = {
        id: 1,
        reference_number: 'BK-20361110-0001',
        patient_id: 3,
        patient_name: 'Siti Aminah',
        status: 'registered',
        status_label: 'Terdaftar',
    };

    it('true hanya bila daftar terdampak tidak kosong', () => {
        expect(isAffected({ affected_appointments: [affected] })).toBe(true);
        expect(isAffected({ affected_appointments: [] })).toBe(false);
    });
});
