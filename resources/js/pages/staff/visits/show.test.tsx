import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { setLayoutProps } from '@inertiajs/react';
import type { OdontogramDentition } from '@/components/odontogram/dentition';
import { staffOdontogram } from '@/test-support/odontogram/odontogram-fixture';
import type { OdontogramDetail } from '@/components/odontogram/periodontal-data';
import {
    medicalRecordFields,
    staffMedicalRecord,
    treatmentOptions,
    staffVisibility,
    staffVisit,
} from '@/test-support/visits/staff-visit-fixture';
import StaffVisitShow from '@/pages/staff/visits/show';

const { panel, usePage } = vi.hoisted(() => ({
    panel: vi.fn(),
    usePage: vi.fn(() => ({ url: '/staff/visits/7?tab=odontogram' })),
}));

vi.mock('@inertiajs/react', () => ({
    setLayoutProps: vi.fn(),
    usePage,
    router: { post: vi.fn() },
    Form: ({
        children,
        options: _options,
        ...props
    }: {
        children: (state: {
            processing: boolean;
            errors: Record<string, string>;
        }) => ReactNode;
        options?: unknown;
    }) => <form {...props}>{children({ processing: false, errors: {} })}</form>,
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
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

vi.mock('@/components/odontogram/odontogram-panel', () => ({
    OdontogramPanel: (props: Record<string, unknown>) => {
        panel(props);

        return <div data-test="odontogram-panel-stub" />;
    },
}));

// Harapan: domains/06-clinical-records/ui.md §2.1 dan design/03-layout-navigation-tab.md §7 (tab pill ber-URL, tab strip bertema D-252 memakai token jalur A `bg-tab-strip`, `rounded-tab-strip`,
// `shadow-tab`) dan kontrak props server `odontogram_detail`/`odontogram_dentition` (jalur B) diteruskan ke panel odontogram.
afterEach(() => {
    cleanup();
    panel.mockReset();
});

const DETAIL: OdontogramDetail = {
    additional_surfaces: [],
    periodontal: {
        sites: [],
        measurements: [],
        limits: {
            probing_depth_max: 12,
            probing_depth_over: 13,
            recession_min: -5,
            recession_max: 12,
        },
        can: { update: true },
    },
};

const DENTITION: OdontogramDentition = {
    preference: null,
    suggested: 'mixed',
    age_years: 8,
    can: { update: true },
};

function renderPage(
    can: { update_medical_record: boolean; request_change: boolean } = {
        update_medical_record: true,
        request_change: false,
    },
    canViewFiles = false,
) {
    return render(
        <StaffVisitShow
            visit={staffVisit()}
            medicalRecord={staffMedicalRecord()}
            treatmentOptions={treatmentOptions()}
            fields={medicalRecordFields()}
            can={can}
            latestChangeRequest={null}
            odontogram={staffOdontogram()}
            odontogram_detail={DETAIL}
            odontogram_dentition={DENTITION}
            visibility={staffVisibility()}
            files={[]}
            can_view_files={canViewFiles}
            can_manage_files={false}
            follow_ups={[]}
            can_update_follow_ups={false}
            history={[]}
        />,
    );
}

describe('halaman kunjungan staf, tab Odontogram', () => {
    it('meneruskan odontogram_detail dan odontogram_dentition ke panel odontogram', () => {
        renderPage();

        expect(panel).toHaveBeenCalledTimes(1);
        expect(panel.mock.calls[0][0]).toMatchObject({
            detail: DETAIL,
            dentition: DENTITION,
        });
    });

    it('tab strip bertema: latar `bg-tab-strip` berradius token, tab aktif berbayang `shadow-tab`', () => {
        renderPage();

        const strip = document.querySelector('[data-test="visit-tabs"]');
        const active = strip?.querySelector('[aria-current="page"]');

        expect(strip?.classList.contains('bg-tab-strip')).toBe(true);
        expect(strip?.classList.contains('rounded-tab-strip')).toBe(true);
        expect(active?.textContent).toBe('Odontogram');
        expect(active?.classList.contains('shadow-tab')).toBe(true);
    });
});

// D-402: isi halaman tab Pemeriksaan dibuktikan di sini (dulu Browser `StaffVisitShowTest` ber-ID sama); kontrak props
// `can` per peran dibuktikan Feature `MedicalRecords/StaffVisitShowTest` (MED-02, D-167, D-176).
describe('halaman kunjungan staf, tab Pemeriksaan', () => {
    function openExaminationTab() {
        usePage.mockReturnValue({ url: '/staff/visits/12' });
    }

    afterEach(() => {
        usePage.mockReset();
        usePage.mockReturnValue({ url: '/staff/visits/7?tab=odontogram' });
    });

    it('domains/06-clinical-records/ui.md §2.1, design/03-layout-navigation.md §5, design/03-layout-navigation-tab.md §7 [D-168 butir a/h; harapan tab diubah atas izin D-180 h, D-183 f, D-187 g dan D-190 f]: header objek kunjungan, breadcrumb "Beranda › Kunjungan", tab "Pemeriksaan" aktif + "Odontogram" + "Lampiran" + "Kontrol" + "Visibilitas"; harapan "tanpa Cetak PDF" dihapus atas izin D-193', () => {
        openExaminationTab();
        renderPage();

        expect(document.querySelector('title')?.textContent).toBe(
            'Kunjungan Siti Aminah',
        );
        expect(document.querySelector('h1')?.textContent).toBe('Siti Aminah');
        expect(
            document.querySelector('[data-test="visit-rm-badge"]')?.textContent,
        ).toBe('RM-2036-00001');
        expect(
            document.querySelector('[data-test="visit-meta"]')?.textContent,
        ).toBe('Senin, 10 November 2036 · drg. Rina · Cabang Utama');
        expect(setLayoutProps).toHaveBeenCalledWith({
            breadcrumbs: [
                {
                    title: 'Beranda',
                    href: expect.objectContaining({ url: '/staff/dashboard' }),
                },
                {
                    title: 'Kunjungan',
                    href: expect.objectContaining({ url: '/staff/visits/12' }),
                },
            ],
        });

        const tabs = [
            ...document.querySelectorAll('[data-test="visit-tabs"] a'),
        ];

        expect(tabs.map((tab) => tab.textContent)).toEqual([
            'Pemeriksaan',
            'Odontogram',
            'Lampiran',
            'Kontrol',
            'Visibilitas',
        ]);
        expect(
            document.querySelector(
                '[data-test="visit-tabs"] a[aria-current="page"]',
            )?.textContent,
        ).toBe('Pemeriksaan');
    });

    it('D-167, domains/06-clinical-records/ui.md §2.1 [D-168 butir c; fixture diubah atas izin D-177 → kasus a3]: asisten dalam scope pada kunjungan tanpa catatan medis melihat isi hanya-baca "—" termasuk kartu catatan internal, tanpa isian, tanpa "Simpan" dan tanpa "Ajukan perubahan"', () => {
        openExaminationTab();
        usePage.mockReturnValue({ url: '/staff/visits/12' });
        render(
            <StaffVisitShow
                visit={staffVisit()}
                medicalRecord={staffMedicalRecord({
                    complaint: null,
                    internal_note: null,
                })}
                treatmentOptions={[]}
                fields={medicalRecordFields()}
                can={{ update_medical_record: false, request_change: false }}
                latestChangeRequest={null}
                odontogram={staffOdontogram()}
                odontogram_detail={DETAIL}
                odontogram_dentition={DENTITION}
                visibility={staffVisibility()}
                files={[]}
                can_view_files={false}
                can_manage_files={false}
                follow_ups={[]}
                can_update_follow_ups={false}
                history={[]}
            />,
        );

        const text = (key: string) =>
            document.querySelector(`[data-test="medical-record-value-${key}"]`)
                ?.textContent;

        expect(text('complaint')).toBe('—');
        expect(text('findings')).toBe('—');
        expect(text('internal_note')).toBe('—');
        expect(
            document.querySelector('[data-test="medical-record-internal_note"]')
                ?.textContent,
        ).toContain('Catatan internal — tidak pernah terlihat pasien');
        expect(document.querySelector('textarea')).toBeNull();
        expect(
            document.querySelector('[data-test="save-medical-record-button"]'),
        ).toBeNull();
        expect(screen.queryByText('Ajukan perubahan')).toBeNull();
    });

    it('MED-04, D-167, domains/06-clinical-records/ui.md §2.1, D-177 a1: asisten tanpa delegasi — form terisi catatan aktif termasuk catatan internal, alert info, satu tombol utama "Ajukan perubahan", tanpa "Simpan"', () => {
        openExaminationTab();
        renderPage({ update_medical_record: false, request_change: true });

        expect(
            (document.getElementById('complaint') as HTMLTextAreaElement).value,
        ).toBe('Gigi geraham kiri nyeri');
        expect(
            (document.getElementById('internal_note') as HTMLTextAreaElement)
                .value,
        ).toBe('Catatan privat fiktif');
        expect(
            (document.getElementById('findings') as HTMLTextAreaElement).value,
        ).toBe('');

        const info = document.querySelector(
            '[data-test="request-change-info"]',
        );

        expect(info?.textContent).toContain(
            'Perubahan perlu persetujuan dokter.',
        );
        expect(info?.getAttribute('role')).toBe('status');
        expect(
            document.querySelector('[data-test="request-change-button"]')
                ?.textContent,
        ).toBe('Ajukan perubahan');
        expect(
            document.querySelector('[data-test="save-medical-record-button"]'),
        ).toBeNull();
        expect(
            document.querySelector(
                '[data-test="change-request-conflict-alert"]',
            ),
        ).toBeNull();
    });
});

describe('halaman kunjungan staf, tab Lampiran', () => {
    afterEach(() => {
        usePage.mockReset();
        usePage.mockReturnValue({ url: '/staff/visits/7?tab=odontogram' });
        vi.unstubAllGlobals();
    });

    it('D-1015: can_view_files tanpa can_manage_files diteruskan ke panel: daftar lampiran tanpa kartu unggah', () => {
        vi.stubGlobal(
            'ResizeObserver',
            class {
                observe(): void {}
                unobserve(): void {}
                disconnect(): void {}
            },
        );
        usePage.mockReturnValue({ url: '/staff/visits/12?tab=files' });
        renderPage(undefined, true);

        expect(
            screen.getByRole('heading', { name: 'Lampiran kunjungan' }),
        ).toBeTruthy();
        expect(
            screen.queryByRole('heading', { name: 'Unggah lampiran' }),
        ).toBeNull();
    });
});
