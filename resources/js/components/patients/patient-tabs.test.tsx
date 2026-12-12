import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vite-plus/test';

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

afterEach(() => {
    cleanup();
    vi.restoreAllMocks();
});

// Harapan: MT-T10.3-02, D-242 butir 2, D-244 butir 4 (domains/06-clinical-records/backend.md §4): tab Kunjungan, Lampiran, dan Kontrol hanya dirender bila
// server menandai `can_view_clinical`; keputusan memakai prop itu, bukan role di frontend; tanpa tab klinis tidak ada
// navigasi tab sama sekali (hanya Ringkasan); `?tab=` klinis tanpa hak jatuh ke Ringkasan.
describe('PatientTabs (can_view_clinical)', () => {
    it('can_view_clinical true: empat tab seperti sebelumnya (design/03-layout-navigation-tab.md §Tab ber-URL)', () => {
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

// D-340, D-343 (design/03-layout-navigation-tab.md §7a): menu bagian = daftar tegak di panel kiri ≥1280px (menggantikan tab pill; dulu 1024px); di
// <1280px tetap satu baris yang bisa digeser. Tautan, nama, dan `aria-current` tidak berubah; target sentuh ≥44px di ponsel
// (design/06-accessibility.md §Fokus keyboard).
describe('PatientTabs (menu tegak, D-340, D-343)', () => {
    it('daftar tegak mulai 1280px dan baris geser di bawahnya (tanpa urutan visual yang diacak)', () => {
        render(<PatientTabs patientId={5} active="summary" canViewClinical />);

        const nav = screen.getByRole('navigation', { name: 'Bagian pasien' });
        const list = nav.querySelector('ul');

        expect(nav.className).toContain('overflow-x-auto');
        expect(nav.className).toContain('xl:overflow-visible');
        expect([...list!.classList]).toEqual(
            expect.arrayContaining([
                'flex',
                'w-max',
                'gap-1',
                'rounded-tab-strip',
                'bg-tab-strip',
                'p-1.5',
            ]),
        );
        expect(list?.className).toContain('xl:flex-col');
        expect(list?.className).toContain('xl:w-full');
        expect(list?.className).not.toMatch(/(^|\s)((lg|xl):)?order-/);
    });

    it('tautan pil di ponsel dan menu tegak di desktop, aria-current pada bagian aktif saja', () => {
        render(<PatientTabs patientId={5} active="visits" canViewClinical />);

        for (const name of ['Ringkasan', 'Kunjungan', 'Lampiran', 'Kontrol']) {
            const link = screen.getByRole('link', { name });

            expect([...link.classList]).toEqual(
                expect.arrayContaining([
                    'rounded-full',
                    'px-4',
                    'h-11',
                    'md:h-10',
                    'xl:h-10',
                    'xl:rounded-lg',
                    'xl:px-3',
                    'xl:gap-3',
                ]),
            );
            expect(link.querySelectorAll('svg')).toHaveLength(2);
            expect(
                link
                    .querySelector('svg:last-child')
                    ?.classList.contains('xl:block'),
            ).toBe(true);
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

        expect([...active.classList]).toEqual(
            expect.arrayContaining([
                'bg-tab-active',
                'text-primary-foreground',
                'shadow-tab',
                'xl:bg-primary-soft',
                'xl:font-semibold',
                'xl:text-foreground',
                'xl:shadow-none',
            ]),
        );
        expect([...idle.classList]).toEqual(
            expect.arrayContaining([
                'text-muted-foreground',
                'hover:bg-card',
                'hover:text-foreground',
                'xl:text-foreground',
                'xl:hover:bg-accent',
            ]),
        );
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

// D-344 butir 3 (temuan W4 S-3): di <1280px (pita geser) pil `aria-current="page"` digulir ke tampilan lewat `scrollLeft`
// wadah pita (bukan `scrollIntoView`, yang bisa ikut menggulir halaman); jsdom tidak punya tata letak, jadi ukurannya
// dipalsukan: pita 300px berisi isi 600px, pil aktif mulai di 400px selebar 100px. Perilaku nyata di peramban dibuktikan
// `StaffPatientProfileLayoutTest`.
describe('PatientTabs (gulir pil aktif, D-344 butir 3)', () => {
    function fakeLayout({ overflowing }: { overflowing: boolean }) {
        vi.spyOn(Element.prototype, 'clientWidth', 'get').mockReturnValue(300);
        vi.spyOn(Element.prototype, 'scrollWidth', 'get').mockReturnValue(
            overflowing ? 600 : 300,
        );
        vi.spyOn(HTMLElement.prototype, 'offsetWidth', 'get').mockReturnValue(
            100,
        );
        vi.spyOn(HTMLElement.prototype, 'offsetLeft', 'get').mockImplementation(
            function (this: HTMLElement) {
                return this.getAttribute('aria-current') === 'page' ? 400 : 0;
            },
        );
    }

    const scrollIntoView = vi.fn();

    beforeEach(() => {
        scrollIntoView.mockClear();
        window.HTMLElement.prototype.scrollIntoView = scrollIntoView;
    });

    it('menaruh pil aktif di tengah pita dengan mengatur scrollLeft, tanpa scrollIntoView', () => {
        fakeLayout({ overflowing: true });

        render(
            <PatientTabs patientId={5} active="follow-ups" canViewClinical />,
        );

        const nav = screen.getByRole('navigation', { name: 'Bagian pasien' });

        // 400 − (300 − 100) / 2
        expect(nav.scrollLeft).toBe(300);
        expect(scrollIntoView).not.toHaveBeenCalled();
    });

    it('menggulir ulang saat bagian aktif berganti', () => {
        fakeLayout({ overflowing: true });

        const { rerender } = render(
            <PatientTabs patientId={5} active="summary" canViewClinical />,
        );
        const nav = screen.getByRole('navigation', { name: 'Bagian pasien' });

        // Efek harus jalan lagi saat `active` berubah (Inertia tidak memasang ulang komponen antar bagian).
        nav.scrollLeft = 0;
        rerender(<PatientTabs patientId={5} active="files" canViewClinical />);

        expect(nav.scrollLeft).toBe(300);
    });

    it('tidak menggulir bila isi muat di wadah (mulai 1280px menu tegak, tidak ada efek)', () => {
        fakeLayout({ overflowing: false });

        render(
            <PatientTabs patientId={5} active="follow-ups" canViewClinical />,
        );

        expect(
            screen.getByRole('navigation', { name: 'Bagian pasien' })
                .scrollLeft,
        ).toBe(0);
    });

    it('tidak pernah menggulir ke nilai negatif (pil pertama aktif)', () => {
        vi.spyOn(Element.prototype, 'clientWidth', 'get').mockReturnValue(300);
        vi.spyOn(Element.prototype, 'scrollWidth', 'get').mockReturnValue(600);
        vi.spyOn(HTMLElement.prototype, 'offsetWidth', 'get').mockReturnValue(
            100,
        );
        vi.spyOn(HTMLElement.prototype, 'offsetLeft', 'get').mockReturnValue(0);

        render(<PatientTabs patientId={5} active="summary" canViewClinical />);

        expect(
            screen.getByRole('navigation', { name: 'Bagian pasien' })
                .scrollLeft,
        ).toBe(0);
    });

    it('wadah pita adalah acuan posisi pil (relative) agar offsetLeft relatif ke pita', () => {
        render(<PatientTabs patientId={5} active="summary" canViewClinical />);

        expect(
            screen.getByRole('navigation', { name: 'Bagian pasien' }).className,
        ).toContain('relative');
    });
});
