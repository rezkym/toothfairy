import { describe, expect, it } from 'vite-plus/test';

import {
    draftsFrom,
    isOnboardingPage,
    rowError,
    rowFieldErrors,
    schedulePayload,
} from '@/components/onboarding/onboarding-options';
import type { PracticeSchedule } from '@/components/schedules/schedule-options';

const existing: PracticeSchedule = {
    id: 5,
    doctor_id: 2,
    branch_id: 3,
    day_of_week: 2,
    start_time: '08:00',
    end_time: '12:00',
    session_duration_minutes: 30,
    default_capacity: 6,
    is_active: false,
};

const other: PracticeSchedule = {
    ...existing,
    id: 9,
    day_of_week: 4,
    start_time: '13:00',
    end_time: '15:00',
};

const fresh = {
    day_of_week: 1,
    start_time: '09:00',
    end_time: '11:00',
    session_duration_minutes: 20,
    default_capacity: 9,
};

// design/03-layout-navigation.md §8, D-94 A1: kerangka onboarding dikenali dari nama komponen halaman Inertia.
describe('isOnboardingPage (D-94 A1)', () => {
    it('benar hanya untuk staff/onboarding/show', () => {
        expect(isOnboardingPage('staff/onboarding/show')).toBe(true);
        expect(isOnboardingPage('staff/schedules/index')).toBe(false);
        expect(isOnboardingPage(undefined)).toBe(false);
    });
});

// D-94 B: daftar lokal dibuat dari props; kunci baris `{id}` untuk jadwal tersimpan.
describe('draftsFrom (D-94 B)', () => {
    it('menyalin jadwal props dengan kunci berdasarkan id tanpa field dokter/cabang', () => {
        expect(draftsFrom([existing])).toEqual([
            {
                key: '5',
                id: 5,
                day_of_week: 2,
                start_time: '08:00',
                end_time: '12:00',
                session_duration_minutes: 30,
                default_capacity: 6,
                is_active: false,
            },
        ]);
    });
});

// domains/02-access-organization/backend.md §5 (D-92) + D-94 B: hanya baris baru (tanpa id) dan baris yang diubah (dengan id) dikirim.
describe('schedulePayload (D-92, D-94 B)', () => {
    it('tanpa perubahan tidak mengirim baris apa pun', () => {
        expect(schedulePayload([existing], draftsFrom([existing]))).toEqual({
            rows: [],
            keys: [],
        });
    });

    it('baris diubah dikirim lengkap dengan id, baris tetap tidak dikirim', () => {
        const drafts = draftsFrom([existing, other]).map((draft) =>
            draft.id === 5
                ? { ...draft, default_capacity: 8, is_active: true }
                : draft,
        );

        expect(schedulePayload([existing, other], drafts)).toEqual({
            rows: [
                {
                    id: 5,
                    day_of_week: 2,
                    start_time: '08:00',
                    end_time: '12:00',
                    session_duration_minutes: 30,
                    default_capacity: 8,
                    is_active: true,
                },
            ],
            keys: ['5'],
        });
    });

    it('baris baru dikirim tanpa id dan tanpa is_active (bawaan server aktif)', () => {
        const drafts = [...draftsFrom([existing]), { key: 'new-0', ...fresh }];

        expect(schedulePayload([existing], drafts)).toEqual({
            rows: [fresh],
            keys: ['new-0'],
        });
    });
});

// D-94 B: galat `practice_schedules.{i}.*` dipetakan ke baris lewat urutan payload.
describe('rowError & rowFieldErrors (D-94 B)', () => {
    const errors = {
        'practice_schedules.1.end_time': 'Jam selesai harus setelah jam mulai.',
        'practice_schedules.1.day_of_week': 'Hari wajib diisi.',
        'practice_schedules.0.default_capacity': 'Kuota salah.',
        practice_schedules: 'Tambahkan jadwal.',
    };
    const keys = ['5', 'new-0'];

    it('rowError memberi pesan field pertama (urut tampilan sheet) untuk baris sesuai kuncinya', () => {
        expect(rowError(errors, keys, 'new-0')).toBe('Hari wajib diisi.');
        expect(rowError(errors, keys, '5')).toBe('Kuota salah.');
        expect(rowError(errors, keys, '9')).toBeUndefined();
    });

    it('rowFieldErrors memetakan kunci bertingkat ke nama field sheet', () => {
        expect(rowFieldErrors(errors, keys, 'new-0')).toEqual({
            end_time: 'Jam selesai harus setelah jam mulai.',
            day_of_week: 'Hari wajib diisi.',
        });
        expect(rowFieldErrors(errors, keys, '9')).toEqual({});
    });
});
