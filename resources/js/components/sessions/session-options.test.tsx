import { describe, expect, it } from 'vite-plus/test';

import {
    APPOINTMENT_STATUS_TONE,
    appointmentStatusTone,
    branchOptions,
    isAffected,
    filledText,
    pastPracticeHoursText,
    formatSessionDate,
    formatSessionTime,
    SESSION_STATE_TONE,
    sessionLocalDate,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import type { SessionDoctor } from '@/components/sessions/session-options';

// domains/03-schedule-sessions/backend.md §5 (D-100): waktu sesi ISO-8601 UTC; UI memformat di `branch_timezone` (design/05-ux-writing.md §15.1, D-102).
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

// design/05-ux-writing.md §15.1: tanggal ringkas tabel `d MMM yyyy`; rentang sesi `HH.mm–HH.mm` + singkatan zona (D-102 butir 5).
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

// design/04-components/02-cards-alerts-badges.md §8.2: SessionState open → success, closed → neutral, cancelled → danger.
describe('SESSION_STATE_TONE (design/04-components/02-cards-alerts-badges.md §8.2)', () => {
    it('memetakan tiga state ke tone badge', () => {
        expect(SESSION_STATE_TONE).toEqual({
            open: 'success',
            closed: 'neutral',
            cancelled: 'danger',
        });
    });
});

describe('filledText (D-102 butir 5)', () => {
    it('terisi/kapasitas, nol ditulis 0 (design/04-components/05-overlays-feedback.md §8)', () => {
        expect(filledText({ filled_capacity: 2, capacity: 5 })).toBe('2/5');
        expect(filledText({ filled_capacity: 0, capacity: 12 })).toBe('0/12');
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

// design/04-components/02-cards-alerts-badges.md §8.1 (AppointmentStatus → tone), dipakai daftar terdampak sheet Ubah sesi (D-104).
describe('APPOINTMENT_STATUS_TONE / appointmentStatusTone (design/04-components/02-cards-alerts-badges.md §8.1, D-104)', () => {
    it('memetakan setiap AppointmentStatus ke tone design/04-components/02-cards-alerts-badges.md §8.1', () => {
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

// domains/03-schedule-sessions/backend.md §5 (D-103): badge warning diturunkan dari `affected_appointments.length > 0`.
describe('isAffected (D-103, D-104)', () => {
    const affected = {
        id: 1,
        reference_number: 'BK-20361110-0001',
        patient_id: 3,
        patient_name: 'Siti Aminah',
        contact_phone: '6281234567890',
        has_account: true,
        status: 'registered',
        status_label: 'Terdaftar',
    };

    it('true hanya bila daftar terdampak tidak kosong', () => {
        expect(isAffected({ affected_appointments: [affected] })).toBe(true);
        expect(isAffected({ affected_appointments: [] })).toBe(false);
    });
});

// domains/05-queue/ui.md §2 (kalimat tanda "Melewati jam praktik"), domains/05-queue/spec.md §Lewat jam praktik, D-523, D-781: satu kalimat, angka dari server.
describe('pastPracticeHoursText (D-523, D-781)', () => {
    it('kalimat tanda menyebut jumlah pasien yang belum dilayani', () => {
        expect(pastPracticeHoursText(3)).toBe(
            'Melewati jam praktik, 3 pasien belum dilayani',
        );
        expect(pastPracticeHoursText(12)).toBe(
            'Melewati jam praktik, 12 pasien belum dilayani',
        );
    });
});
