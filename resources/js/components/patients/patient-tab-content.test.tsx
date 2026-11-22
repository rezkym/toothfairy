import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

import { staffPatientFollowUp } from '@/components/follow-ups/follow-up-fixture';
import { staffPatientMedicalFile } from '@/components/medical-files/medical-file-fixture';
import { singlePage } from '@/components/paginated';
import type { Paginated } from '@/components/paginated';
import { PatientTabContent } from '@/components/patients/patient-tab-content';
import type { StaffPatient } from '@/components/patients/patient-options';
import { staffVisitHistoryItem } from '@/components/visits-history/patient-visit-fixture';

const { get, pageProps } = vi.hoisted(() => ({
    get: vi.fn(),
    pageProps: { current: { errors: {} } as Record<string, unknown> },
}));

vi.mock('@inertiajs/react', () => ({
    router: { get },
    usePage: () => ({ props: pageProps.current }),
    Link: ({
        href,
        children,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
    }) => (
        <a href={typeof href === 'string' ? href : href.url} {...props}>
            {children}
        </a>
    ),
}));

beforeEach(() => {
    get.mockReset();
    pageProps.current = { errors: {} };
    vi.stubGlobal(
        'ResizeObserver',
        class {
            observe() {}
            unobserve() {}
            disconnect() {}
        },
    );
});

afterEach(cleanup);

// D-255, jawaban orchestrator Q4/Q5/Q6: tab Kunjungan, Kontrol, Lampiran = daftar baris (design/04 §7.2) + kolom cari `q` +
// paginasi bersama; tab aktif di URL (`?tab=`) dibawa saat mencari; kata cari memilih kalimat kosong "tidak ditemukan".
const PATIENT: StaffPatient = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2026-00012',
    phone: '6281234567890',
    account_user_id: null,
    relationship_to_account: null,
    relationship_label: null,
    account_name: null,
    account_phone: null,
    nik: null,
    birth_date: null,
    gender: null,
    gender_label: null,
    address: null,
};

function renderTab(
    overrides: Partial<Parameters<typeof PatientTabContent>[0]>,
) {
    return render(
        <PatientTabContent
            tab="visits"
            patient={PATIENT}
            q={null}
            visits={singlePage([staffVisitHistoryItem()])}
            files={null}
            followUps={null}
            canManageFiles
            timeZone="Asia/Jakarta"
            {...overrides}
        />,
    );
}

function manyPages<T>(rows: T[], total: number): Paginated<T> {
    return {
        data: rows,
        meta: { total, last_page: 2, from: 1, to: rows.length },
        links: { prev: null, next: '/staff/patients/7?tab=visits&page=2' },
    };
}

describe('PatientTabContent (D-255)', () => {
    it('tab Kunjungan: kolom cari dokter/cabang, mencari mengirim tab + q, total dari meta, paginasi', () => {
        renderTab({ visits: manyPages([staffVisitHistoryItem()], 22) });

        const field = screen.getByLabelText('Cari kunjungan');
        expect(field.getAttribute('placeholder')).toBe('Dokter atau cabang');
        expect(screen.getByText('22 kunjungan')).not.toBeNull();
        expect(
            screen.getByRole('navigation', {
                name: 'Halaman kunjungan pasien',
            }),
        ).not.toBeNull();

        fireEvent.change(field, { target: { value: 'Rina' } });
        fireEvent.submit(field.closest('form')!);

        expect(get).toHaveBeenCalledWith(
            '/staff/patients/7',
            { tab: 'visits', q: 'Rina' },
            expect.anything(),
        );
    });

    it('tab Kunjungan: kosong tanpa kata cari = "Belum ada kunjungan"; dengan kata cari = "tidak ditemukan"', () => {
        renderTab({ visits: singlePage([]) });
        expect(
            screen.getByText('Belum ada kunjungan untuk Siti Aminah.'),
        ).not.toBeNull();

        cleanup();
        renderTab({ visits: singlePage([]), q: 'Zul' });
        expect(
            screen.getByText(
                'Kunjungan tidak ditemukan. Periksa ejaan kata kunci.',
            ),
        ).not.toBeNull();
    });

    it('tab Kontrol: kolom cari nama dokter dan daftar jadwal kontrol', () => {
        renderTab({
            tab: 'follow-ups',
            visits: null,
            followUps: singlePage([staffPatientFollowUp()]),
        });

        expect(
            screen
                .getByLabelText('Cari jadwal kontrol')
                .getAttribute('placeholder'),
        ).toBe('Nama dokter');
        expect(screen.getByText('1 jadwal kontrol')).not.toBeNull();

        const field = screen.getByLabelText('Cari jadwal kontrol');
        fireEvent.change(field, { target: { value: 'Rina' } });
        fireEvent.submit(field.closest('form')!);
        expect(get).toHaveBeenCalledWith(
            '/staff/patients/7',
            { tab: 'follow-ups', q: 'Rina' },
            expect.anything(),
        );
    });

    it('tab Lampiran: kolom cari nama berkas atau dokter; tanpa hak kelola hanya alert tanpa kolom cari', () => {
        renderTab({
            tab: 'files',
            visits: null,
            files: singlePage([staffPatientMedicalFile()]),
        });

        expect(
            screen.getByLabelText('Cari lampiran').getAttribute('placeholder'),
        ).toBe('Nama berkas atau dokter');
        expect(screen.getByText('1 lampiran')).not.toBeNull();

        cleanup();
        renderTab({
            tab: 'files',
            visits: null,
            files: null,
            canManageFiles: false,
        });
        expect(screen.queryByLabelText('Cari lampiran')).toBeNull();
        expect(screen.getByRole('status')).not.toBeNull();
    });

    it('tab Ringkasan: tidak ada kolom cari daftar', () => {
        renderTab({ tab: 'summary', visits: null });

        expect(screen.queryByRole('search')).toBeNull();
    });
});
