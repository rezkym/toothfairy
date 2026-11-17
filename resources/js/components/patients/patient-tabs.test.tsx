import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { PatientTabs, patientTab } from '@/components/patients/patient-tabs';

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

// Harapan: MT-T10.3-02, D-242 butir 2, D-244 butir 4 (03 §4 butir 4): tab Kunjungan, Lampiran, dan Kontrol hanya dirender bila
// server menandai `can_view_clinical`; keputusan memakai prop itu, bukan role di frontend; tanpa tab klinis tidak ada
// navigasi tab sama sekali (hanya Ringkasan); `?tab=` klinis tanpa hak jatuh ke Ringkasan.
describe('PatientTabs (can_view_clinical)', () => {
    it('can_view_clinical true: empat tab seperti sebelumnya (design/03 §7)', () => {
        render(<PatientTabs patientId={5} active="summary" canViewClinical />);

        for (const name of ['Ringkasan', 'Kunjungan', 'Lampiran', 'Kontrol']) {
            expect(screen.getByRole('link', { name })).not.toBeNull();
        }
        expect(
            screen.getByRole('navigation', { name: 'Bagian pasien' }),
        ).not.toBeNull();
    });

    it('can_view_clinical false: tab klinis tidak dirender dan navigasi tab tidak ada (hanya Ringkasan)', () => {
        render(
            <PatientTabs
                patientId={5}
                active="summary"
                canViewClinical={false}
            />,
        );

        for (const name of ['Kunjungan', 'Lampiran', 'Kontrol']) {
            expect(screen.queryByRole('link', { name })).toBeNull();
        }
        expect(
            screen.queryByRole('navigation', { name: 'Bagian pasien' }),
        ).toBeNull();
    });

    it('?tab= klinis tanpa hak jatuh ke Ringkasan; dengan hak tetap dihormati', () => {
        expect(patientTab('/staff/patients/5?tab=visits', false)).toBe(
            'summary',
        );
        expect(patientTab('/staff/patients/5?tab=files', false)).toBe(
            'summary',
        );
        expect(patientTab('/staff/patients/5?tab=visits', true)).toBe('visits');
        expect(patientTab('/staff/patients/5', true)).toBe('summary');
    });
});
