import { cleanup, render } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import type { OdontogramDentition } from '@/components/odontogram/dentition';
import { staffOdontogram } from '@/components/odontogram/odontogram-fixture';
import type { OdontogramDetail } from '@/components/odontogram/periodontal-data';
import {
    medicalRecordFields,
    staffMedicalRecord,
    staffVisibility,
    staffVisit,
} from '@/components/visits/staff-visit-fixture';
import StaffVisitShow from '@/pages/staff/visits/show';

const { panel, usePage } = vi.hoisted(() => ({
    panel: vi.fn(),
    usePage: vi.fn(() => ({ url: '/staff/visits/7?tab=odontogram' })),
}));

vi.mock('@inertiajs/react', () => ({
    setLayoutProps: vi.fn(),
    usePage,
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

// Harapan: design/06 §4 (tab pill ber-URL, tab strip bertema D-252 memakai token jalur A `bg-tab-strip`, `rounded-tab-strip`,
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

function renderPage() {
    return render(
        <StaffVisitShow
            visit={staffVisit()}
            medicalRecord={staffMedicalRecord()}
            fields={medicalRecordFields()}
            can={{ update_medical_record: true, request_change: false }}
            latestChangeRequest={null}
            odontogram={staffOdontogram()}
            odontogram_detail={DETAIL}
            odontogram_dentition={DENTITION}
            visibility={staffVisibility()}
            files={[]}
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
