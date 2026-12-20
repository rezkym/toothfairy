import { cleanup, render, within } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';

import { AffectedAppointments } from '@/components/sessions/affected-appointments';
import type { AffectedAppointment } from '@/components/sessions/session-options';

// Harapan: domains/03-schedule-sessions/ui.md §3 (AffectedAppointments) dan §4 (Dampak sesi), spec.md §4 "Perubahan sesi dan pasien
// terdampak" (D-645, PK-28b): tiap baris menampilkan nomor HP lewat formatPhone (design/05-ux-writing.md §15.3), badge "Tanpa akun"
// bernada warning (design/04-components/02-cards-alerts-badges.md §8.2) bagi pasien tanpa akun, dan "Nomor HP belum ada." bila
// tanpa nomor; satu kalimat keterangan di atas daftar hanya bila ada baris tanpa akun. Seksi tetap baca-saja (D-104).

// D-858 (mengubah sebagian D-645): domains/03-schedule-sessions/ui.md §4 "Dampak sesi".
const NOTE =
    'Pasien tanpa akun tidak mendapat notifikasi di website. Bila pesan WhatsApp tidak dikirim, hubungi lewat nomor HP.';

function appointment(
    overrides: Partial<AffectedAppointment> = {},
): AffectedAppointment {
    return {
        id: 11,
        reference_number: 'BK-20361110-0001',
        patient_id: 1,
        patient_name: 'Siti Aminah',
        contact_phone: '6281234567890',
        has_account: true,
        status: 'cancelled',
        status_label: 'Dibatalkan',
        ...overrides,
    };
}

function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function missing(id: string): boolean {
    return document.querySelector(`[data-test="${id}"]`) === null;
}

afterEach(cleanup);

describe('AffectedAppointments — nomor HP (PK-28b, D-645)', () => {
    it('PK-28b, D-645, design/05-ux-writing.md §15.3: nomor HP tampil dalam bentuk lokal berkelompok dari format 62…', () => {
        render(<AffectedAppointments appointments={[appointment()]} />);

        const phone = byTest('affected-phone-11');

        expect(phone.textContent).toBe('0812 3456 7890');
        expect(byTest('affected-appointment-11').textContent).not.toContain(
            '6281234567890',
        );
    });

    it('PK-28b, D-645: pasien tanpa nomor menampilkan "Nomor HP belum ada." dan tidak memuat nomor', () => {
        render(
            <AffectedAppointments
                appointments={[appointment({ contact_phone: null })]}
            />,
        );

        const phone = byTest('affected-phone-11');

        expect(phone.textContent).toBe('Nomor HP belum ada.');
        expect(byTest('affected-appointment-11').textContent).not.toMatch(
            /\d{4} \d{4}/,
        );
    });

    it('PK-28b, D-645: nomor pendaftaran tetap tampil bersama nomor HP, dan nomor HP berada di elemen sendiri (tata letak tidak dipotong dijaga Browser)', () => {
        render(<AffectedAppointments appointments={[appointment()]} />);

        const row = byTest('affected-appointment-11');

        expect(row.textContent).toContain('BK-20361110-0001');
        expect(row.contains(byTest('affected-phone-11'))).toBe(true);
        expect(byTest('affected-phone-11').textContent).toMatch(/\d{4} \d{4}/);
    });
});

describe('AffectedAppointments — penanda "Tanpa akun" (PK-28b, D-645)', () => {
    it('PK-28b, D-645, design/04-components/02-cards-alerts-badges.md §8.2: pasien tanpa akun diberi badge "Tanpa akun" bernada warning di samping badge status', () => {
        render(
            <AffectedAppointments
                appointments={[appointment({ has_account: false })]}
            />,
        );

        const row = byTest('affected-appointment-11');
        const badge = byTest('affected-no-account-11');

        expect(badge.textContent).toBe('Tanpa akun');
        expect(badge.getAttribute('data-slot')).toBe('badge');
        expect(badge.getAttribute('data-tone')).toBe('warning');
        expect(
            [...row.querySelectorAll('[data-slot="badge"]')].map(
                (item) => item.textContent,
            ),
        ).toEqual(['Dibatalkan', 'Tanpa akun']);
    });

    it('PK-28b, D-645: pasien yang punya akun tidak diberi badge "Tanpa akun"', () => {
        render(<AffectedAppointments appointments={[appointment()]} />);

        expect(missing('affected-no-account-11')).toBe(true);
        expect(
            byTest('affected-appointment-11').querySelectorAll(
                '[data-slot="badge"]',
            ),
        ).toHaveLength(1);
    });

    it('D-104, design/04-components/02-cards-alerts-badges.md §8.1: badge status tetap mengikuti peta nada status pendaftaran (Dibatalkan = neutral)', () => {
        render(<AffectedAppointments appointments={[appointment()]} />);

        const badge = within(byTest('affected-appointment-11')).getByText(
            'Dibatalkan',
        );

        expect(badge.getAttribute('data-tone')).toBe('neutral');
    });
});

describe('AffectedAppointments — kalimat keterangan (PK-28b, D-645)', () => {
    it('PK-28b, D-645: sedikitnya satu baris tanpa akun memunculkan satu kalimat keterangan persis di atas daftar', () => {
        render(
            <AffectedAppointments
                appointments={[
                    appointment(),
                    appointment({
                        id: 12,
                        patient_name: 'Budi Santoso',
                        has_account: false,
                    }),
                    appointment({
                        id: 13,
                        patient_name: 'Rina Kartika',
                        has_account: false,
                        contact_phone: null,
                    }),
                ]}
            />,
        );

        const note = byTest('affected-appointments-no-account-note');
        const list = byTest('affected-appointments').querySelector('ul');

        expect(note.textContent).toBe(NOTE);
        expect(
            document.querySelectorAll(
                '[data-test="affected-appointments-no-account-note"]',
            ),
        ).toHaveLength(1);
        expect(list).not.toBeNull();
        expect(
            note.compareDocumentPosition(list as HTMLElement) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('PK-28b, D-645: kalimat keterangan tetap tampil walau semua pasien tanpa akun juga tanpa nomor (syaratnya hanya has_account === false)', () => {
        render(
            <AffectedAppointments
                appointments={[
                    appointment({ has_account: false, contact_phone: null }),
                ]}
            />,
        );

        expect(
            byTest('affected-appointments-no-account-note').textContent,
        ).toBe(NOTE);
    });

    it('PK-28b, D-645: bila semua pasien punya akun, kalimat keterangan tidak tampil', () => {
        render(
            <AffectedAppointments
                appointments={[
                    appointment(),
                    appointment({ id: 12, patient_name: 'Budi Santoso' }),
                ]}
            />,
        );

        expect(missing('affected-appointments-no-account-note')).toBe(true);
        expect(byTest('affected-appointments').textContent).not.toContain(
            'tidak mendapat notifikasi di website',
        );
    });
});

describe('AffectedAppointments — baca-saja dan tata letak (D-104)', () => {
    it('D-104, PK-28b: seksi tetap baca-saja: tanpa tombol, tautan, atau elemen yang dapat difokus walau ada baris tanpa akun dan tanpa nomor', () => {
        render(
            <AffectedAppointments
                appointments={[
                    appointment(),
                    appointment({
                        id: 12,
                        has_account: false,
                        contact_phone: null,
                    }),
                ]}
            />,
        );

        expect(
            byTest('affected-appointments').querySelectorAll(
                'a, button, input, [tabindex]',
            ),
        ).toHaveLength(0);
    });

    it('D-104, design/04-components/03-tables-lists.md §Daftar baris, design/03-layout-navigation.md §6: nama panjang dan badge tampil utuh di baris yang sama (tata letak membungkus dijaga Browser)', () => {
        render(
            <AffectedAppointments
                appointments={[
                    appointment({
                        has_account: false,
                        patient_name:
                            'Muhammad Abdurrahman Al-Fatih bin Ahmad Sulaiman Siregar',
                    }),
                ]}
            />,
        );

        const row = byTest('affected-appointment-11');
        const name = within(row).getByText(
            'Muhammad Abdurrahman Al-Fatih bin Ahmad Sulaiman Siregar',
        );

        expect(row.contains(name)).toBe(true);
        expect(
            within(byTest('affected-badges-11')).getByText('Tanpa akun'),
        ).not.toBeNull();
    });

    it('D-104: baris mempertahankan urutan masukan dan data-test per pendaftaran', () => {
        render(
            <AffectedAppointments
                appointments={[
                    appointment({ id: 21 }),
                    appointment({ id: 22, patient_name: 'Budi Santoso' }),
                ]}
            />,
        );

        expect(
            [
                ...document.querySelectorAll(
                    'li[data-test^="affected-appointment-"]',
                ),
            ].map((row) => row.getAttribute('data-test')),
        ).toEqual(['affected-appointment-21', 'affected-appointment-22']);
    });
});
