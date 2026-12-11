import { cleanup, render, screen, within } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { PatientSummary } from '@/components/patients/patient-summary';
import type {
    PatientSummaryData,
    UpcomingAppointment,
} from '@/components/patients/patient-summary';

vi.mock('@inertiajs/react', () => ({
    Link: ({
        href,
        children,
        preserveScroll: _preserveScroll,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        preserveScroll?: boolean;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

afterEach(cleanup);

/** Elemen dengan `data-test` (konvensi proyek; bukan `data-testid`). */
function byTest(id: string): HTMLElement {
    const element = document.querySelector<HTMLElement>(`[data-test="${id}"]`);

    if (element === null) {
        throw new Error(`data-test="${id}" tidak ditemukan`);
    }

    return element;
}

function appointment(
    overrides: Partial<UpcomingAppointment> = {},
): UpcomingAppointment {
    return {
        id: 41,
        starts_at: '2036-03-20T01:00:00Z',
        ends_at: '2036-03-20T05:00:00Z',
        branch_timezone: 'Asia/Jakarta',
        doctor_name: 'drg. Ani Wijaya',
        branch_name: 'Cabang Utara',
        status: 'registered',
        status_label: 'Terdaftar',
        can_view: true,
        ...overrides,
    };
}

function visit(id: number, startedAt: string) {
    return {
        id,
        started_at: startedAt,
        doctor_name: `drg. Dokter ${id}`,
        branch_name: `Cabang ${id}`,
        branch_timezone: 'Asia/Jakarta',
    };
}

const FULL: PatientSummaryData = {
    upcoming_appointments: [appointment()],
    recent_visits: [
        visit(3, '2036-02-10T03:00:00Z'),
        visit(2, '2036-01-10T03:00:00Z'),
        visit(1, '2035-12-10T03:00:00Z'),
    ],
};

// D-341, D-342 (domains/01-auth-account/ui.md §3): kolom kanan Ringkasan = kartu "Pendaftaran mendatang" lalu kartu "Kunjungan terakhir"
// (3 terbaru, garis kiri berwarna, "Lihat semua kunjungan" → `?tab=visits`). Tanpa hak klinis kartu kunjungan tidak
// dirender (`recent_visits` null). Status = teks + warna (design/04-components/02-cards-alerts-badges.md §8.1).
describe('PatientSummary (D-341, D-342)', () => {
    it('dua kartu berurutan, masing-masing berjudul h2: "Pendaftaran mendatang" lalu "Kunjungan terakhir"', () => {
        render(
            <PatientSummary
                patientId={7}
                patientName="Siti Aminah"
                summary={FULL}
            />,
        );

        const upcoming = screen.getByRole('region', {
            name: 'Pendaftaran mendatang',
        });
        const recent = screen.getByRole('region', {
            name: 'Kunjungan terakhir',
        });

        for (const card of [upcoming, recent]) {
            expect(card.getAttribute('aria-labelledby')).toBe(
                within(card).getByRole('heading', { level: 2 }).id,
            );
        }

        expect(upcoming.getAttribute('data-slot')).toBe('card');
        expect(recent.getAttribute('data-slot')).toBe('card');
        expect(
            within(upcoming).getByRole('heading', { level: 2 }).textContent,
        ).toBe('Pendaftaran mendatang');
        expect(
            within(recent).getByRole('heading', { level: 2 }).textContent,
        ).toBe('Kunjungan terakhir');
        expect(
            upcoming.compareDocumentPosition(recent) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('baris pendaftaran: tanggal + jam di zona cabang, dokter, cabang, dan badge status_label bertone dari status', () => {
        render(
            <PatientSummary
                patientId={7}
                patientName="Siti Aminah"
                summary={FULL}
            />,
        );

        const row = byTest('patient-upcoming-41');

        expect(row.textContent).toContain('20 Maret 2036');
        expect(row.textContent).toContain('08.00');
        expect(row.textContent).toContain('WIB');
        expect(row.textContent).toContain('drg. Ani Wijaya');
        expect(row.textContent).toContain('Cabang Utara');
        expect(
            within(row).getByText('Terdaftar').getAttribute('data-tone'),
        ).toBe('info');
    });

    it.each([
        ['pending_approval', 'Menunggu Persetujuan', 'border-l-warning-solid'],
        ['registered', 'Terdaftar', 'border-l-info-solid'],
        ['waiting', 'Menunggu', 'border-l-primary'],
        ['in_service', 'Sedang Diperiksa', 'border-l-primary'],
        ['unrecognized', 'Status lain', 'border-l-input'],
    ])(
        'garis pendaftaran %s sesuai tone dan disertai badge berteks',
        (status, label, border) => {
            render(
                <PatientSummary
                    patientId={7}
                    patientName="Siti Aminah"
                    summary={{
                        ...FULL,
                        upcoming_appointments: [
                            appointment({
                                status,
                                status_label: label,
                                can_view: false,
                            }),
                        ],
                    }}
                />,
            );

            const row = byTest('patient-upcoming-41');

            expect([...row.classList]).toEqual(
                expect.arrayContaining(['border-l-4', border, 'bg-muted']),
            );
            expect(within(row).getByText(label).getAttribute('data-slot')).toBe(
                'badge',
            );
        },
    );

    it('pendaftaran can_view true = satu tautan ke staff/appointments/{id}; false = teks tanpa tautan', () => {
        render(
            <PatientSummary
                patientId={7}
                patientName="Siti Aminah"
                summary={{
                    ...FULL,
                    upcoming_appointments: [
                        appointment({ id: 41 }),
                        appointment({ id: 42, can_view: false }),
                    ],
                }}
            />,
        );

        expect(
            within(byTest('patient-upcoming-41'))
                .getByRole('link')
                .getAttribute('href'),
        ).toBe('/staff/appointments/41');
        expect(
            within(byTest('patient-upcoming-42')).queryByRole('link'),
        ).toBeNull();
        expect(byTest('patient-upcoming-42').textContent).toContain(
            'drg. Ani Wijaya',
        );
    });

    it('pendaftaran mendatang kosong: kalimat kosong di dalam kartu, tanpa tombol', () => {
        render(
            <PatientSummary
                patientId={7}
                patientName="Siti Aminah"
                summary={{ ...FULL, upcoming_appointments: [] }}
            />,
        );

        expect(byTest('patient-upcoming').textContent).toContain(
            'Belum ada pendaftaran mendatang.',
        );
        expect(
            within(byTest('patient-upcoming')).queryByRole('button'),
        ).toBeNull();
    });

    it('kunjungan terakhir: 3 baris sesuai urutan server, tanggal ringkas zona cabang, dokter, cabang, tautan ke staff/visits/{id}', () => {
        render(
            <PatientSummary
                patientId={7}
                patientName="Siti Aminah"
                summary={FULL}
            />,
        );

        const rows = [3, 2, 1].map((id) =>
            byTest(`patient-recent-visit-${id}`),
        );

        expect(rows[0].textContent).toContain('10 Feb 2036');
        expect(rows[0].textContent).toContain('drg. Dokter 3');
        expect(rows[0].textContent).toContain('Cabang 3');
        expect(rows[1].textContent).toContain('10 Jan 2036');
        expect(rows[2].textContent).toContain('10 Des 2035');
        expect(within(rows[0]).getByRole('link').getAttribute('href')).toBe(
            '/staff/visits/3',
        );
        expect(
            rows[0].compareDocumentPosition(rows[2]) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('garis kiri kunjungan memakai token border-l-input (kontras ≥3:1 di --muted) dan tanpa nilai warna sendiri', () => {
        render(
            <PatientSummary
                patientId={7}
                patientName="Siti Aminah"
                summary={FULL}
            />,
        );

        const row = byTest('patient-recent-visit-3');

        expect(row.className).toContain('border-l-4');
        expect(row.className).toContain('border-l-input');
        expect(row.className).not.toMatch(/#|\[/);
    });

    it('"Lihat semua kunjungan" → ?tab=visits pasien ini (tautan, bukan tombol utama)', () => {
        render(
            <PatientSummary
                patientId={7}
                patientName="Siti Aminah"
                summary={FULL}
            />,
        );

        const link = screen.getByRole('link', {
            name: 'Lihat semua kunjungan',
        });

        expect([...link.classList]).toEqual(
            expect.arrayContaining(['min-h-11', 'lg:min-h-10']),
        );
        expect(link.getAttribute('href')).toBe('/staff/patients/7?tab=visits');
        expect(byTest('patient-recent-visits').contains(link)).toBe(true);
    });

    it('kunjungan kosong: kalimat kosong dan tanpa "Lihat semua kunjungan"', () => {
        render(
            <PatientSummary
                patientId={7}
                patientName="Siti Aminah"
                summary={{ ...FULL, recent_visits: [] }}
            />,
        );

        expect(byTest('patient-recent-visits').textContent).toContain(
            'Belum ada kunjungan untuk Siti Aminah.',
        );
        expect(
            screen.queryByRole('link', { name: 'Lihat semua kunjungan' }),
        ).toBeNull();
    });

    it('D-392 (S3): nama berakhir titik (gelar) tidak menggandakan titik penutup kalimat kosong; nama tanpa titik tetap diberi satu titik', () => {
        const { rerender } = render(
            <PatientSummary
                patientId={7}
                patientName="Budi Santoso, S.E."
                summary={{ ...FULL, recent_visits: [] }}
            />,
        );

        expect(
            byTest('patient-recent-visits').querySelector('p')?.textContent,
        ).toBe('Belum ada kunjungan untuk Budi Santoso, S.E.');

        rerender(
            <PatientSummary
                patientId={7}
                patientName="drg. Siti Aminah"
                summary={{ ...FULL, recent_visits: [] }}
            />,
        );

        expect(
            byTest('patient-recent-visits').querySelector('p')?.textContent,
        ).toBe('Belum ada kunjungan untuk drg. Siti Aminah.');
    });

    it('tanpa hak klinis (recent_visits null): kartu kunjungan tidak dirender, pendaftaran mendatang tetap', () => {
        render(
            <PatientSummary
                patientId={7}
                patientName="Siti Aminah"
                summary={{ ...FULL, recent_visits: null }}
            />,
        );

        expect(
            document.querySelector('[data-test="patient-recent-visits"]'),
        ).toBeNull();
        expect(byTest('patient-upcoming')).not.toBeNull();
    });
});
