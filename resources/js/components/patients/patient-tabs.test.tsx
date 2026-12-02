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

// D-340 (design/03 §7): menu bagian = daftar tegak di panel kiri ≥1024px (menggantikan tab pill); di <1024px tetap satu
// baris yang bisa digeser. Tautan, nama, dan `aria-current` tidak berubah; target sentuh ≥44px di ponsel (design/07 §5).
describe('PatientTabs (menu tegak, D-340)', () => {
    it('daftar tegak mulai 1024px dan baris geser di bawahnya (tanpa urutan visual yang diacak)', () => {
        render(<PatientTabs patientId={5} active="summary" canViewClinical />);

        const nav = screen.getByRole('navigation', { name: 'Bagian pasien' });
        const list = nav.querySelector('ul');

        expect(nav.className).toContain('overflow-x-auto');
        expect(nav.className).toContain('lg:overflow-visible');
        expect(list?.className).toContain('lg:flex-col');
        expect(list?.className).toContain('lg:w-full');
        expect(list?.className).not.toMatch(/(^|\s)(lg:)?order-/);
    });

    it('tautan: bukan pill (tanpa rounded-full), target ≥44px di ponsel, aria-current pada bagian aktif saja', () => {
        render(<PatientTabs patientId={5} active="visits" canViewClinical />);

        for (const name of ['Ringkasan', 'Kunjungan', 'Lampiran', 'Kontrol']) {
            const link = screen.getByRole('link', { name });

            expect(link.className).not.toContain('rounded-full');
            expect(link.className).toContain('min-h-11');
            expect(link.className).toContain('lg:min-h-10');
        }

        expect(
            screen
                .getByRole('link', { name: 'Kunjungan' })
                .getAttribute('aria-current'),
        ).toBe('page');
        expect(
            screen
                .getByRole('link', { name: 'Ringkasan' })
                .getAttribute('aria-current'),
        ).toBeNull();
    });

    it('bagian aktif ditandai warna dan teks tebal dari token, tidak hanya warna latar', () => {
        render(<PatientTabs patientId={5} active="files" canViewClinical />);

        const active = screen.getByRole('link', { name: 'Lampiran' });
        const idle = screen.getByRole('link', { name: 'Kontrol' });

        expect(active.className).toContain('bg-accent');
        expect(active.className).toContain('font-semibold');
        expect(idle.className).not.toContain('font-semibold');
        expect(active.className).not.toMatch(/#|\[/);
    });

    it('href: Ringkasan tanpa query, bagian lain membawa ?tab= saja', () => {
        render(<PatientTabs patientId={5} active="summary" canViewClinical />);

        expect(
            screen
                .getByRole('link', { name: 'Ringkasan' })
                .getAttribute('href'),
        ).toBe('/staff/patients/5');
        expect(
            screen
                .getByRole('link', { name: 'Kunjungan' })
                .getAttribute('href'),
        ).toBe('/staff/patients/5?tab=visits');
        expect(
            screen.getByRole('link', { name: 'Kontrol' }).getAttribute('href'),
        ).toBe('/staff/patients/5?tab=follow-ups');
    });
});
