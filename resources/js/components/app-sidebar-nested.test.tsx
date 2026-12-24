import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AppSidebar } from '@/components/app-sidebar';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';

const mocks = vi.hoisted(() => ({
    user: null as null | { roles: string[]; permissions: string[] },
    url: '/dashboard',
    component: 'dashboard',
    pendingApprovalsCount: 0,
    pendingDelegationRequestsCount: 0,
    pendingMedicalChangeRequestsCount: 0,
}));

vi.mock('@/hooks/use-mobile', () => ({
    useIsMobile: () => false,
}));

vi.mock('@inertiajs/react', () => ({
    usePage: () => ({
        url: mocks.url,
        component: mocks.component,
        props: {
            name: 'Poli Gigi',
            sidebarOpen: true,
            clinicTimezone: 'Asia/Jakarta',
            pendingApprovalsCount: mocks.pendingApprovalsCount,
            pendingDelegationRequestsCount:
                mocks.pendingDelegationRequestsCount,
            pendingMedicalChangeRequestsCount:
                mocks.pendingMedicalChangeRequestsCount,
            auth: {
                user: mocks.user && { id: 1, name: 'Siti', ...mocks.user },
            },
        },
    }),
    router: { flushAll: vi.fn() },
    Link: ({
        href,
        children,
        prefetch,
        as: _as,
        ...props
    }: {
        href: string | { url: string };
        children: ReactNode;
        prefetch?: boolean;
        as?: string;
    }) => (
        <a
            href={typeof href === 'string' ? href : href.url}
            data-prefetch={
                prefetch === undefined ? undefined : String(prefetch)
            }
            {...props}
        >
            {children}
        </a>
    ),
}));

afterEach(() => {
    cleanup();
    mocks.url = '/dashboard';
    mocks.component = 'dashboard';
    mocks.pendingApprovalsCount = 0;
    mocks.pendingDelegationRequestsCount = 0;
    mocks.pendingMedicalChangeRequestsCount = 0;
});

type Account = {
    roles: string[];
    permissions: string[];
    can_walk_in?: boolean;
};

function renderSidebar(user: Account) {
    mocks.user = user;

    return render(
        <TooltipProvider>
            <SidebarProvider>
                <AppSidebar />
            </SidebarProvider>
        </TooltipProvider>,
    );
}

const ADMIN_PACKAGE = [
    'appointments.manage',
    'patients.manage',
    'patients.move-account',
    'schedules.manage',
    'queue.manage',
    'reports.view',
    'reports.export',
];
const ASSISTANT: Account = {
    roles: ['assistant'],
    can_walk_in: true,
    permissions: [
        ...ADMIN_PACKAGE,
        'medical-records.view',
        'medical-records.request-change',
        'medical-files.manage',
        'audit-log.view',
    ],
};
const DOCTOR: Account = {
    roles: ['doctor'],
    can_walk_in: false,
    permissions: [
        ...ADMIN_PACKAGE,
        'medical-records.view',
        'medical-records.edit',
        'medical-files.manage',
        'assistants.manage',
        'audit-log.view',
    ],
};
const BRANCH_ADMIN: Account = {
    roles: ['admin'],
    can_walk_in: true,
    permissions: [
        ...ADMIN_PACKAGE,
        'users.manage',
        'branches.manage',
        'audit-log.view',
    ],
};
const SUPERADMIN: Account = {
    roles: ['superadmin'],
    can_walk_in: true,
    permissions: [
        ...ADMIN_PACKAGE,
        'users.manage',
        'branches.manage',
        'settings.manage',
        'consent-texts.manage',
        'audit-log.view',
        'whatsapp.manage',
        'medical-records.view',
    ],
};
const PATIENT: Account = {
    roles: ['patient'],
    permissions: ['appointments.book-own'],
};

const NOT_AN_ITEM = /-(toggle|badge)$/;

/** Item menu (tautan atau tombol pembuka induk) urut tampilan; toggle dan badge bukan item. */
function menuIds(): string[] {
    return [
        ...document.querySelectorAll(
            '[data-sidebar="content"] [data-test^="nav-"]',
        ),
    ]
        .map((element) => element.getAttribute('data-test') ?? '')
        .filter((id) => !NOT_AN_ITEM.test(id));
}

function openAllParents() {
    for (const toggle of document.querySelectorAll(
        '[data-sidebar="content"] [data-test$="-toggle"]',
    )) {
        fireEvent.click(toggle);
    }
}

function groupTitles(): string[] {
    return [...document.querySelectorAll('[data-sidebar="group-label"]')].map(
        (element) => element.textContent ?? '',
    );
}

function navTest(id: string): HTMLElement | null {
    return document.querySelector(`[data-test="${id}"]`);
}

// D-262: pohon menu bersarang final. [D-266: menu Dokter tanpa "Daftar walk-in"; Asisten/Admin cabang tetap; `can_walk_in` dari server.] Tertutup = hanya item tingkat atas; terbuka = anak persis di bawah induknya.
describe('AppSidebar pohon menu bersarang per peran (D-262)', () => {
    const cases: [string, Account, string[], string[]][] = [
        [
            'Pasien',
            PATIENT,
            [
                'nav-patient-home',
                'nav-booking',
                'nav-family-members',
                'nav-patient-visits',
            ],
            [
                'nav-patient-home',
                'nav-booking',
                'nav-family-members',
                'nav-patient-visits',
                'nav-patient-follow-ups',
            ],
        ],
        [
            'Asisten',
            ASSISTANT,
            [
                'nav-dashboard',
                'nav-approvals',
                'nav-queue',
                'nav-walk-in',
                'nav-patients',
                'nav-practice-schedules',
                'nav-practice-reports',
                'nav-doctor-delegations',
                'nav-admin-audit-log',
            ],
            [
                'nav-dashboard',
                'nav-approvals',
                'nav-queue',
                'nav-walk-in',
                'nav-patients',
                'nav-change-requests',
                'nav-practice-schedules',
                'nav-practice-sessions',
                'nav-practice-reports',
                'nav-doctor-delegations',
                'nav-admin-audit-log',
            ],
        ],
        [
            'Dokter',
            DOCTOR,
            [
                'nav-dashboard',
                'nav-approvals',
                'nav-queue',
                'nav-patients',
                'nav-practice-schedules',
                'nav-practice-reports',
                'nav-doctor-assistants',
                'nav-admin-audit-log',
            ],
            [
                'nav-dashboard',
                'nav-approvals',
                'nav-queue',
                'nav-patients',
                'nav-change-requests',
                'nav-practice-schedules',
                'nav-practice-sessions',
                'nav-practice-reports',
                'nav-doctor-assistants',
                'nav-doctor-delegations',
                'nav-admin-audit-log',
            ],
        ],
        [
            'Admin cabang',
            BRANCH_ADMIN,
            [
                'nav-dashboard',
                'nav-approvals',
                'nav-queue',
                'nav-walk-in',
                'nav-patients',
                'nav-practice-schedules',
                'nav-practice-reports',
                'nav-admin-users',
                'nav-admin-branches',
                'nav-admin-settings',
                'nav-admin-audit-log',
            ],
            [
                'nav-dashboard',
                'nav-approvals',
                'nav-queue',
                'nav-walk-in',
                'nav-patients',
                'nav-practice-schedules',
                'nav-practice-sessions',
                'nav-practice-reports',
                'nav-admin-users',
                'nav-admin-branches',
                'nav-admin-doctors',
                'nav-admin-settings',
                'nav-admin-treatments',
                'nav-admin-whatsapp',
                'nav-admin-audit-log',
            ],
        ],
        [
            'Admin tanpa cabang',
            { roles: ['admin'], permissions: [] },
            ['nav-dashboard'],
            ['nav-dashboard'],
        ],
        [
            'Superadmin',
            SUPERADMIN,
            [
                'nav-dashboard',
                'nav-patients',
                'nav-practice-reports',
                'nav-admin-users',
                'nav-admin-branches',
                'nav-admin-settings',
                'nav-admin-audit-log',
            ],
            [
                'nav-dashboard',
                'nav-patients',
                'nav-change-requests',
                'nav-practice-reports',
                'nav-admin-users',
                'nav-admin-branches',
                'nav-admin-doctors',
                'nav-admin-settings',
                'nav-admin-tooth-conditions',
                'nav-admin-treatments',
                'nav-admin-consent-texts',
                'nav-admin-whatsapp',
                'nav-admin-audit-log',
            ],
        ],
    ];

    it.each(cases)(
        '%s: tertutup hanya item tingkat atas',
        (_label, account, closed) => {
            renderSidebar(account);

            expect(menuIds()).toEqual(closed);
        },
    );

    it.each(cases)(
        '%s: setelah semua induk dibuka, anak persis di bawah induknya',
        (_label, account, _closed, opened) => {
            renderSidebar(account);
            openAllParents();

            expect(menuIds()).toEqual(opened);
        },
    );
});

// Pasien di desktop (pindahan dari `PatientSidebarTest` Browser, D-402): menu aktif mengikuti halaman. DL-57 (a), D-137, D-262.
describe('AppSidebar item aktif menu Pasien (DL-57 a, D-137, D-262)', () => {
    it('DL-49, D-47, D-137: /dashboard → Beranda (menuju /dashboard) satu-satunya item aktif; item Dashboard tidak ada', () => {
        mocks.url = '/dashboard';
        renderSidebar(PATIENT);

        expect(navTest('nav-patient-home')?.getAttribute('href')).toBe(
            '/dashboard',
        );
        expect(
            [
                ...document.querySelectorAll(
                    '[data-sidebar="menu-button"][data-active="true"]',
                ),
            ].map((element) => element.getAttribute('data-test')),
        ).toEqual(['nav-patient-home']);
        expect(navTest('nav-dashboard')).toBeNull();
    });

    it('DL-57 (a): /family-members → Keluarga (satu kali, menuju /family-members) satu-satunya item aktif', () => {
        mocks.url = '/family-members';
        renderSidebar(PATIENT);

        expect(
            document.querySelectorAll('[data-test="nav-family-members"]'),
        ).toHaveLength(1);
        expect(navTest('nav-family-members')?.getAttribute('href')).toBe(
            '/family-members',
        );
        expect(
            [
                ...document.querySelectorAll(
                    '[data-sidebar="menu-button"][data-active="true"]',
                ),
            ].map((element) => element.getAttribute('data-test')),
        ).toEqual(['nav-family-members']);
    });
});

describe('AppSidebar judul grup (D-262: grup berisi satu item tingkat atas tanpa judul)', () => {
    it.each([
        ['Pasien', PATIENT, ['Pasien']],
        ['Asisten', ASSISTANT, ['Hari ini', 'Praktik']],
        ['Dokter', DOCTOR, ['Hari ini', 'Praktik']],
        ['Admin cabang', BRANCH_ADMIN, ['Hari ini', 'Praktik', 'Administrasi']],
        ['Superadmin', SUPERADMIN, ['Administrasi']],
        ['Admin tanpa cabang', { roles: ['admin'], permissions: [] }, []],
    ] as [string, Account, string[]][])(
        '%s: judul yang tampil',
        (_label, account, titles) => {
            renderSidebar(account);

            expect(groupTitles()).toEqual(titles);
        },
    );

    it('grup tanpa judul tetap punya daftar berlabel nama grupnya (aksesibilitas)', () => {
        renderSidebar(DOCTOR);

        for (const name of ['Pasien', 'Dokter', 'Administrasi']) {
            expect(screen.getByRole('list', { name }), name).not.toBeNull();
        }
    });
});

// Pengganti Browser AppShellTest "D-262: menu hanya berisi item yang halamannya ada ..." dan NestedMenuTest "D-262: grup berisi satu item
// tanpa judul ..." (design/03-layout-navigation-sidebar.md §2.1): teks sidebar, bukan hanya daftar judul grup.
describe('AppSidebar teks sidebar (D-262, design/03-layout-navigation-sidebar.md §2.1)', () => {
    it('akun tanpa peran: hanya Dashboard; tanpa judul "Hari ini", Pengaturan akun, Keluar, atau sisa kit (Repository, Documentation, Platform)', () => {
        renderSidebar({ roles: [], permissions: [] });

        const sidebar = document.querySelector('[data-sidebar="sidebar"]');

        expect(menuIds()).toEqual(['nav-dashboard']);
        expect(groupTitles()).toEqual([]);
        expect(sidebar?.textContent).toContain('Dashboard');

        for (const text of [
            'Hari ini',
            'Pengaturan akun',
            'Keluar',
            'Repository',
            'Documentation',
            'Platform',
        ]) {
            expect(sidebar?.textContent, text).not.toContain(text);
        }
    });

    it('Dokter: judul grup "Hari ini" dan "Praktik" tampil; tanpa "Administrasi", "Dokter", Pengaturan akun, Keluar, dan footer', () => {
        renderSidebar(DOCTOR);

        const sidebar = document.querySelector('[data-sidebar="sidebar"]');

        expect(sidebar?.textContent).toContain('Hari ini');
        expect(sidebar?.textContent).toContain('Praktik');

        for (const text of [
            'Administrasi',
            'Dokter',
            'Pengaturan akun',
            'Keluar',
        ]) {
            expect(sidebar?.textContent, text).not.toContain(text);
        }
        expect(document.querySelector('[data-sidebar="footer"]')).toBeNull();
    });
});

describe('AppSidebar tanpa tombol di bawah sidebar (D-262)', () => {
    it.each([
        ['Dokter', DOCTOR],
        ['Pasien', PATIENT],
        ['Superadmin', SUPERADMIN],
    ] as [string, Account][])(
        '%s: tidak ada Pengaturan akun dan Keluar di sidebar',
        (_label, account) => {
            renderSidebar(account);

            expect(
                document.querySelector('[data-sidebar="footer"]'),
            ).toBeNull();
            expect(navTest('nav-account-settings')).toBeNull();
            expect(navTest('nav-logout')).toBeNull();
            expect(screen.queryByText('Pengaturan akun')).toBeNull();
            expect(screen.queryByText('Keluar')).toBeNull();
        },
    );

    it('kerangka onboarding: hanya Onboarding, tanpa Keluar di sidebar', () => {
        mocks.component = 'staff/onboarding/show';
        renderSidebar(ASSISTANT);

        expect(menuIds()).toEqual(['nav-onboarding']);
        expect(screen.queryByText('Keluar')).toBeNull();
    });
});

describe('AppSidebar buka dan tutup induk (D-262, design/06-accessibility.md §Fokus keyboard)', () => {
    it('induk adalah tautan ke halamannya + tombol chevron ber-aria-expanded; anak belum dirender', () => {
        renderSidebar(DOCTOR);

        const parent = navTest('nav-practice-schedules');
        const toggle = navTest('nav-practice-schedules-toggle');

        expect(parent?.tagName).toBe('A');
        expect(parent?.getAttribute('href')).toBe('/staff/schedules');
        expect(toggle?.tagName).toBe('BUTTON');
        expect(toggle?.getAttribute('aria-expanded')).toBe('false');
        expect(toggle?.getAttribute('aria-label')).toBe('Buka submenu Jadwal');
        expect(navTest('nav-practice-sessions')).toBeNull();
    });

    it('tombol chevron membuka lalu menutup anak tanpa pindah halaman', () => {
        renderSidebar(DOCTOR);
        const toggle = navTest('nav-practice-schedules-toggle') as HTMLElement;

        fireEvent.click(toggle);

        expect(toggle.getAttribute('aria-expanded')).toBe('true');
        expect(toggle.getAttribute('aria-label')).toBe('Tutup submenu Jadwal');
        expect(navTest('nav-practice-sessions')?.getAttribute('href')).toBe(
            '/staff/sessions',
        );

        fireEvent.click(toggle);

        expect(toggle.getAttribute('aria-expanded')).toBe('false');
        expect(navTest('nav-practice-sessions')).toBeNull();
    });

    it('mengklik tautan induk juga membuka anaknya', () => {
        renderSidebar(DOCTOR);

        fireEvent.click(navTest('nav-practice-schedules') as HTMLElement);

        expect(navTest('nav-practice-sessions')).not.toBeNull();
    });

    it('induk lain tetap tertutup saat satu induk dibuka', () => {
        renderSidebar(DOCTOR);

        fireEvent.click(navTest('nav-patients-toggle') as HTMLElement);

        expect(navTest('nav-change-requests')).not.toBeNull();
        expect(navTest('nav-practice-sessions')).toBeNull();
        expect(navTest('nav-doctor-delegations')).toBeNull();
    });
});

describe('AppSidebar item aktif dan induk terbuka (D-262)', () => {
    it('/staff/sessions: Jadwal terbuka tetapi tidak aktif, hanya Sesi aktif', () => {
        mocks.url = '/staff/sessions';
        renderSidebar(DOCTOR);

        expect(
            navTest('nav-practice-schedules-toggle')?.getAttribute(
                'aria-expanded',
            ),
        ).toBe('true');
        expect(
            navTest('nav-practice-schedules')?.getAttribute('data-active'),
        ).toBe('false');
        expect(
            navTest('nav-practice-sessions')?.getAttribute('data-active'),
        ).toBe('true');
        expect(
            document.querySelectorAll(
                '[data-active="true"][data-test^="nav-"]',
            ),
        ).toHaveLength(1);
    });

    // D-402 (dulu Browser `StaffChangeRequestsIndexTest` MED-04): menu aktif di halamannya; hitungan 2 ada di item anak.
    it('/staff/change-requests: Permintaan perubahan aktif, Pasien terbuka (bukan aktif), badge 2 pindah ke item anak', () => {
        mocks.url = '/staff/change-requests';
        mocks.pendingMedicalChangeRequestsCount = 2;
        renderSidebar(DOCTOR);

        expect(
            navTest('nav-change-requests')?.getAttribute('data-active'),
        ).toBe('true');
        expect(navTest('nav-change-requests')?.getAttribute('aria-label')).toBe(
            'Permintaan perubahan, 2 menunggu',
        );
        expect(navTest('nav-change-requests-badge')?.textContent).toBe('2');
        expect(
            navTest('nav-patients-toggle')?.getAttribute('aria-expanded'),
        ).toBe('true');
        expect(navTest('nav-patients')?.getAttribute('data-active')).toBe(
            'false',
        );
        expect(navTest('nav-patients-badge')).toBeNull();
        expect(
            [
                ...document.querySelectorAll(
                    '[data-active="true"][data-test^="nav-"]',
                ),
            ].map((item) => item.getAttribute('data-test')),
        ).toEqual(['nav-change-requests']);
    });

    it('/staff/schedules: Jadwal aktif dan terbuka', () => {
        mocks.url = '/staff/schedules';
        renderSidebar(DOCTOR);

        expect(
            navTest('nav-practice-schedules')?.getAttribute('data-active'),
        ).toBe('true');
        expect(navTest('nav-practice-sessions')).not.toBeNull();
    });

    it('/follow-ups: Riwayat terbuka (bukan aktif), Kontrol aktif', () => {
        mocks.url = '/follow-ups';
        renderSidebar(PATIENT);

        expect(navTest('nav-patient-visits')?.getAttribute('data-active')).toBe(
            'false',
        );
        expect(
            navTest('nav-patient-follow-ups')?.getAttribute('data-active'),
        ).toBe('true');
    });

    it('/visits/12: Riwayat aktif lewat awalan alamat dan terbuka', () => {
        mocks.url = '/visits/12';
        renderSidebar(PATIENT);

        expect(navTest('nav-patient-visits')?.getAttribute('data-active')).toBe(
            'true',
        );
        expect(navTest('nav-patient-follow-ups')).not.toBeNull();
    });

    it('/admin/whatsapp: Pengaturan sistem terbuka, WhatsApp aktif', () => {
        mocks.url = '/admin/whatsapp';
        renderSidebar(SUPERADMIN);

        expect(navTest('nav-admin-whatsapp')?.getAttribute('data-active')).toBe(
            'true',
        );
        expect(navTest('nav-admin-settings')?.getAttribute('data-active')).toBe(
            'false',
        );
    });

    it.each([
        ['Superadmin', '/admin/whatsapp/branches/3/qr', SUPERADMIN],
        ['Superadmin', '/admin/whatsapp/main/qr', SUPERADMIN],
        ['Admin cabang', '/admin/whatsapp/branches/3/qr', BRANCH_ADMIN],
    ] as [string, string, Account][])(
        '%s di %s: WhatsApp aktif, Pengaturan sistem terbuka tetapi tidak aktif',
        (_role, url, account) => {
            mocks.url = url;
            renderSidebar(account);

            expect(
                navTest('nav-admin-whatsapp')?.getAttribute('data-active'),
            ).toBe('true');
            expect(
                navTest('nav-admin-settings-toggle')?.getAttribute(
                    'aria-expanded',
                ),
            ).toBe('true');
            expect(
                navTest('nav-admin-settings')?.getAttribute('data-active'),
            ).toBe('false');
        },
    );

    it('induk yang terbuka karena anaknya aktif bisa ditutup manual', () => {
        mocks.url = '/staff/sessions';
        renderSidebar(DOCTOR);
        const toggle = navTest('nav-practice-schedules-toggle') as HTMLElement;

        fireEvent.click(toggle);

        expect(toggle.getAttribute('aria-expanded')).toBe('false');
        expect(navTest('nav-practice-sessions')).toBeNull();
    });
});

// design/03-layout-navigation-sidebar.md §2.1, D-262, D-262 "item aktif": di tiap halaman Administrasi tepat satu item aktif = item halaman itu
// (harapan yang dulu dicek di Browser per halaman: nav-admin-* data-active).
describe('AppSidebar item aktif di halaman Administrasi (design/03-layout-navigation-sidebar.md §2.1, D-262)', () => {
    it.each([
        ['/admin/users', 'nav-admin-users'],
        ['/admin/branches', 'nav-admin-branches'],
        ['/admin/doctors', 'nav-admin-doctors'],
        ['/admin/settings', 'nav-admin-settings'],
        ['/admin/tooth-conditions', 'nav-admin-tooth-conditions'],
        ['/admin/treatments', 'nav-admin-treatments'],
        ['/admin/consent-texts', 'nav-admin-consent-texts'],
        ['/admin/consent-texts/7', 'nav-admin-consent-texts'],
        ['/admin/whatsapp', 'nav-admin-whatsapp'],
        ['/admin/audit-log', 'nav-admin-audit-log'],
    ])('%s: hanya %s yang aktif', (url, activeId) => {
        mocks.url = url;
        renderSidebar(SUPERADMIN);

        const active = [
            ...document.querySelectorAll(
                '[data-active="true"][data-test^="nav-"]',
            ),
        ].map((element) => element.getAttribute('data-test'));

        expect(active).toEqual([activeId]);
    });
});

describe('AppSidebar badge gabungan induk (D-262)', () => {
    it('tertutup: induk memuat jumlah badge anaknya dan aria-label "N menunggu"; anak tidak dirender', () => {
        mocks.pendingMedicalChangeRequestsCount = 3;
        mocks.pendingDelegationRequestsCount = 2;
        renderSidebar(DOCTOR);

        expect(navTest('nav-patients-badge')?.textContent).toBe('3');
        expect(navTest('nav-patients')?.getAttribute('aria-label')).toBe(
            'Pasien, 3 menunggu',
        );
        expect(navTest('nav-doctor-assistants-badge')?.textContent).toBe('2');
        expect(
            navTest('nav-doctor-assistants')?.getAttribute('aria-label'),
        ).toBe('Asisten, 2 menunggu');
        expect(navTest('nav-change-requests-badge')).toBeNull();
        expect(navTest('nav-doctor-delegations-badge')).toBeNull();
    });

    it('terbuka: badge pindah ke item anak dan induk tidak berbadge', () => {
        mocks.pendingMedicalChangeRequestsCount = 3;
        mocks.pendingDelegationRequestsCount = 2;
        renderSidebar(DOCTOR);
        openAllParents();

        expect(navTest('nav-change-requests-badge')?.textContent).toBe('3');
        expect(navTest('nav-change-requests')?.getAttribute('aria-label')).toBe(
            'Permintaan perubahan, 3 menunggu',
        );
        expect(navTest('nav-doctor-delegations-badge')?.textContent).toBe('2');
        expect(navTest('nav-patients-badge')).toBeNull();
        expect(navTest('nav-patients')?.getAttribute('aria-label')).toBe(
            'Pasien',
        );
        expect(navTest('nav-doctor-assistants-badge')).toBeNull();
    });

    it('hitungan 0: tanpa badge di mana pun', () => {
        renderSidebar(DOCTOR);

        expect(navTest('nav-patients-badge')).toBeNull();
        expect(navTest('nav-doctor-assistants-badge')).toBeNull();
    });

    it('asisten: Pasien tanpa badge walau hitungan > 0 (badge hanya jalur dokter, D-174, D-177)', () => {
        mocks.pendingMedicalChangeRequestsCount = 3;
        mocks.pendingDelegationRequestsCount = 2;
        renderSidebar(ASSISTANT);

        expect(navTest('nav-patients-badge')).toBeNull();
        expect(navTest('nav-doctor-delegations-badge')).toBeNull();
    });

    it('Persetujuan tingkat atas tetap memegang badge-nya sendiri', () => {
        mocks.pendingApprovalsCount = 4;
        renderSidebar(DOCTOR);

        expect(navTest('nav-approvals-badge')?.textContent).toBe('4');
    });
});

describe('AppSidebar izin induk dan anak dievaluasi sendiri (D-262)', () => {
    it('induk tanpa izin halamannya tetapi ada anak yang boleh: tombol pembuka saja, tanpa tautan', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['whatsapp.manage'],
        });

        const parent = navTest('nav-admin-settings');

        expect(parent?.tagName).toBe('BUTTON');
        expect(parent?.getAttribute('href')).toBeNull();
        expect(parent?.getAttribute('aria-expanded')).toBe('false');
        expect(navTest('nav-admin-whatsapp')).toBeNull();

        fireEvent.click(parent as HTMLElement);

        expect(navTest('nav-admin-whatsapp')).not.toBeNull();
        expect(navTest('nav-admin-tooth-conditions')).toBeNull();
        expect(navTest('nav-admin-consent-texts')).toBeNull();
    });

    it.each([
        ['Admin tanpa cabang', { roles: ['admin'], permissions: [] }],
        ['Dokter', DOCTOR],
        ['Asisten', ASSISTANT],
        ['Pasien', PATIENT],
    ] as [string, Account][])(
        'D-1004: %s tidak melihat Bank tindakan',
        (_label, account) => {
            renderSidebar(account);
            openAllParents();

            expect(navTest('nav-admin-treatments')).toBeNull();
        },
    );

    it('Permintaan perubahan tanpa patients.manage: Pasien menjadi tombol pembuka', () => {
        renderSidebar({
            roles: ['doctor'],
            permissions: DOCTOR.permissions.filter(
                (permission) => permission !== 'patients.manage',
            ),
        });

        expect(navTest('nav-patients')?.tagName).toBe('BUTTON');

        fireEvent.click(navTest('nav-patients') as HTMLElement);

        expect(navTest('nav-change-requests')).not.toBeNull();
    });

    it('induk tanpa anak sama sekali tampil sebagai item biasa (Pasien untuk Admin cabang)', () => {
        renderSidebar(BRANCH_ADMIN);

        expect(navTest('nav-patients')?.tagName).toBe('A');
        expect(navTest('nav-patients-toggle')).toBeNull();
    });

    it('D-891, D-1004: Pengaturan sistem Admin cabang memiliki anak Bank tindakan dan WhatsApp', () => {
        renderSidebar(BRANCH_ADMIN);
        expect(navTest('nav-admin-settings')?.tagName).toBe('A');
        expect(navTest('nav-admin-settings')?.getAttribute('href')).toBe(
            '/admin/settings',
        );
        expect(navTest('nav-admin-whatsapp')).toBeNull();
        fireEvent.click(
            screen.getByRole('button', {
                name: 'Buka submenu Pengaturan sistem',
            }),
        );
        expect(navTest('nav-admin-whatsapp')?.getAttribute('href')).toBe(
            '/admin/whatsapp',
        );
        expect(navTest('nav-admin-treatments')?.getAttribute('href')).toBe(
            '/admin/treatments',
        );
        expect(navTest('nav-admin-tooth-conditions')).toBeNull();
        expect(navTest('nav-admin-consent-texts')).toBeNull();
        expect(menuIds()).toHaveLength(13);
    });

    it('D-891: admin tanpa branches.manage maupun whatsapp.manage tidak melihat WhatsApp', () => {
        renderSidebar({ roles: ['admin'], permissions: [] });
        openAllParents();
        expect(navTest('nav-admin-whatsapp')).toBeNull();
    });

    it('asisten tanpa menu Asisten melihat Delegasi sebagai item tingkat atas', () => {
        renderSidebar(ASSISTANT);

        expect(navTest('nav-doctor-assistants')).toBeNull();
        expect(navTest('nav-doctor-delegations')?.getAttribute('href')).toBe(
            '/staff/delegations',
        );
        expect(navTest('nav-doctor-delegations-toggle')).toBeNull();
    });
});
