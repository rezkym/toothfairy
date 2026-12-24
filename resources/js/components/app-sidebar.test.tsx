import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vite-plus/test';

import { AppSidebar } from '@/components/app-sidebar';
import { SidebarProvider } from '@/components/ui/sidebar';
import { TooltipProvider } from '@/components/ui/tooltip';

const mocks = vi.hoisted(() => ({
    user: null as null | {
        roles: string[];
        permissions: string[];
        can_walk_in?: boolean;
    },
    component: 'dashboard',
    url: '/dashboard',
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
    mocks.component = 'dashboard';
    mocks.url = '/dashboard';
    mocks.pendingApprovalsCount = 0;
    mocks.pendingDelegationRequestsCount = 0;
    mocks.pendingMedicalChangeRequestsCount = 0;
});

// D-262 [harapan lama "semua item langsung tampil" diubah atas izin D-254 c]: anak menu hanya dirender saat induknya
// terbuka. Test di berkas ini menegaskan item anak (izin, urutan, tujuan, badge), jadi semua induk dibuka lebih dulu;
// keadaan tertutup dan perilaku buka-tutup dikunci di `app-sidebar-nested.test.tsx`.
function openAllParents() {
    for (const toggle of document.querySelectorAll('[data-test$="-toggle"]')) {
        fireEvent.click(toggle);
    }
}

// D-262 [harapan lama "judul grup selalu tampil" diubah atas izin D-254 c]: grup berisi satu item tingkat atas tanpa
// judul, tetapi daftarnya tetap bernama grup; "grup tampil" = judulnya tampil ATAU daftarnya bernama grup itu.
function hasGroup(name: string): boolean {
    return (
        [...document.querySelectorAll('[data-sidebar="group-label"]')].some(
            (element) => element.textContent === name,
        ) || screen.queryByRole('list', { name }) !== null
    );
}

function renderSidebar(user: {
    roles: string[];
    permissions: string[];
    can_walk_in?: boolean;
}) {
    mocks.user = user;

    const result = render(
        <TooltipProvider>
            <SidebarProvider>
                <AppSidebar />
            </SidebarProvider>
        </TooltipProvider>,
    );

    openAllParents();

    return result;
}

// DL-57 (a), D-73, design/03-layout-navigation-sidebar.md §2.1 (grup "Pasien (desktop)"), domains/04-booking/backend.md §4.
describe('AppSidebar grup Pasien (DL-57 a, D-73)', () => {
    it('pasien dengan izin appointments.book-own melihat grup Pasien berisi Beranda, Daftar, lalu Keluarga', () => {
        renderSidebar({
            roles: ['patient'],
            permissions: ['appointments.book-own'],
        });

        expect(screen.getByText('Pasien')).not.toBeNull();

        const link = screen.getByRole('link', { name: 'Keluarga' });

        expect(link.getAttribute('href')).toBe('/family-members');

        // D-118 butir 6: "Daftar" (patient/booking/create) sebelum Keluarga, urutan design/03-layout-navigation-sidebar.md §2.1.
        const booking = screen.getByRole('link', { name: 'Daftar' });

        expect(booking.getAttribute('href')).toBe('/booking');
        expect(
            booking.compareDocumentPosition(link) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();

        // D-137: "Beranda" (patient/dashboard, /dashboard) paling atas grup, sebelum Daftar.
        const home = screen.getByRole('link', { name: 'Beranda' });

        expect(home.getAttribute('href')).toBe('/dashboard');
        expect(home.getAttribute('data-test')).toBe('nav-patient-home');
        expect(
            home.compareDocumentPosition(booking) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();

        // D-190 (a) [harapan lama "Riwayat dan Kontrol tidak tampil" diubah atas izin D-190 f]: "Kontrol"
        // (patient/follow-ups/index) sesudah Keluarga; Riwayat menyusul di MT-T6.9-02.
        const followUps = screen.getByRole('link', { name: 'Kontrol' });

        expect(followUps.getAttribute('href')).toBe('/follow-ups');
        expect(followUps.getAttribute('data-test')).toBe(
            'nav-patient-follow-ups',
        );
        expect(
            link.compareDocumentPosition(followUps) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();

        // D-192 (a) [harapan lama "Riwayat tidak tampil" diubah atas izin D-192 g]: "Riwayat" (patient/visits/index,
        // /visits) sesudah Keluarga, sebelum Kontrol (design/03-layout-navigation-sidebar.md §2.1).
        const visits = screen.getByRole('link', { name: 'Riwayat' });

        expect(visits.getAttribute('href')).toBe('/visits');
        expect(visits.getAttribute('data-test')).toBe('nav-patient-visits');
        expect(
            link.compareDocumentPosition(visits) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            visits.compareDocumentPosition(followUps) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('pasien tanpa izin appointments.book-own tidak melihat grup Pasien', () => {
        renderSidebar({ roles: ['patient'], permissions: [] });

        expect(screen.queryByText('Pasien')).toBeNull();
        expect(screen.queryByRole('link', { name: 'Keluarga' })).toBeNull();
    });

    it('izin book-own tanpa role patient tidak cukup', () => {
        renderSidebar({
            roles: ['assistant'],
            permissions: ['appointments.book-own'],
        });

        expect(screen.queryByText('Pasien')).toBeNull();
        expect(screen.queryByRole('link', { name: 'Keluarga' })).toBeNull();
    });

    it('petugas tidak melihat grup Pasien', () => {
        renderSidebar({ roles: ['doctor'], permissions: [] });

        expect(screen.queryByText('Pasien')).toBeNull();
    });
});

// ACCESS-08, ACCESS-09, design/03-layout-navigation-sidebar.md §2.1 (grup "Administrasi"), D-77, D-79, D-81: grup tampil bila branches.manage ATAU
// users.manage; tiap item sesuai izinnya sendiri (Pengguna = users.manage; Cabang, Dokter = branches.manage);
// urutan Pengguna, Cabang, Dokter.
describe('AppSidebar grup Administrasi (D-77, D-79, D-81)', () => {
    it('pemilik kedua izin melihat grup Administrasi berisi Pengguna, Cabang, lalu Dokter berurutan', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['users.manage', 'branches.manage'],
        });

        expect(hasGroup('Administrasi')).toBe(true);

        const usersLink = screen.getByRole('link', { name: 'Pengguna' });
        const link = screen.getByRole('link', { name: 'Cabang' });
        const doctorLink = screen.getByRole('link', { name: 'Dokter' });

        expect(usersLink.getAttribute('href')).toBe('/admin/users');
        expect(link.getAttribute('href')).toBe('/admin/branches');
        expect(doctorLink.getAttribute('href')).toBe('/admin/doctors');
        expect(
            usersLink.compareDocumentPosition(link) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            link.compareDocumentPosition(doctorLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();

        for (const label of [
            'Kondisi gigi',
            'Teks persetujuan',
            'Audit log',
            'WhatsApp',
        ]) {
            expect(screen.queryByText(label)).toBeNull();
        }
    });

    // design/03-layout-navigation-sidebar.md §2.1, D-109: "Pengaturan sistem" (admin/settings, settings.manage) menyusul Dokter.
    it('izin settings.manage menampilkan Pengaturan sistem sesudah Dokter', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['users.manage', 'branches.manage', 'settings.manage'],
        });

        const doctorLink = screen.getByRole('link', { name: 'Dokter' });
        const settingsLink = screen.getByRole('link', {
            name: 'Pengaturan sistem',
        });

        expect(settingsLink.getAttribute('href')).toBe('/admin/settings');
        expect(settingsLink.getAttribute('data-test')).toBe(
            'nav-admin-settings',
        );
        expect(
            doctorLink.compareDocumentPosition(settingsLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('settings.manage saja menampilkan grup Administrasi hanya berisi Pengaturan sistem', () => {
        renderSidebar({ roles: ['admin'], permissions: ['settings.manage'] });

        expect(hasGroup('Administrasi')).toBe(true);
        expect(
            screen.getByRole('link', { name: 'Pengaturan sistem' }),
        ).not.toBeNull();
        expect(screen.queryByRole('link', { name: 'Pengguna' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Cabang' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Dokter' })).toBeNull();
    });

    it('D-891: Admin cabang melihat Pengaturan sistem dan WhatsApp', () => {
        renderSidebar({
            roles: ['admin'],
            permissions: ['users.manage', 'branches.manage'],
        });
        expect(
            screen
                .getByRole('link', { name: 'Pengaturan sistem' })
                .getAttribute('href'),
        ).toBe('/admin/settings');
        expect(
            screen.getByRole('link', { name: 'WhatsApp' }).getAttribute('href'),
        ).toBe('/admin/whatsapp');
        for (const label of ['Kondisi gigi', 'Teks persetujuan']) {
            expect(screen.queryByText(label)).toBeNull();
        }
    });

    it('D-625: branches.manage tanpa role admin atau Superadmin tidak menampilkan Pengaturan sistem', () => {
        renderSidebar({
            roles: [],
            permissions: ['users.manage', 'branches.manage'],
        });

        expect(screen.queryByText('Pengaturan sistem')).toBeNull();
    });

    it('izin branches.manage saja menampilkan Cabang dan Dokter tanpa Pengguna', () => {
        // D-244 (2), MT-T10.4-01: pemegang izin non-Admin (P4) tidak berubah; Admin cabang tidak melihat Dokter (sementara).
        renderSidebar({ roles: [], permissions: ['branches.manage'] });

        expect(hasGroup('Administrasi')).toBe(true);
        expect(screen.getByRole('link', { name: 'Cabang' })).not.toBeNull();
        expect(screen.getByRole('link', { name: 'Dokter' })).not.toBeNull();
        expect(screen.queryByRole('link', { name: 'Pengguna' })).toBeNull();
    });

    it('izin users.manage saja menampilkan grup berisi hanya Pengguna, tanpa syarat role', () => {
        renderSidebar({ roles: ['admin'], permissions: ['users.manage'] });

        expect(hasGroup('Administrasi')).toBe(true);
        expect(
            screen.getByRole('link', { name: 'Pengguna' }).getAttribute('href'),
        ).toBe('/admin/users');
        expect(screen.queryByRole('link', { name: 'Cabang' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Dokter' })).toBeNull();
    });

    it('tanpa izin users.manage dan branches.manage grup Administrasi tidak tampil', () => {
        renderSidebar({ roles: ['admin'], permissions: [] });

        expect(hasGroup('Administrasi')).toBe(false);
        expect(screen.queryByRole('link', { name: 'Pengguna' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Cabang' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Dokter' })).toBeNull();
    });

    // design/03-layout-navigation-sidebar.md §2.1, D-215: "Kondisi gigi" (admin/tooth-conditions, settings.manage) menyusul Pengaturan sistem.
    it('izin settings.manage menampilkan Kondisi gigi sesudah Pengaturan sistem dan sebelum WhatsApp', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: [
                'users.manage',
                'branches.manage',
                'settings.manage',
                'whatsapp.manage',
            ],
        });

        const settingsLink = screen.getByRole('link', {
            name: 'Pengaturan sistem',
        });
        const conditionLink = screen.getByRole('link', {
            name: 'Kondisi gigi',
        });
        const whatsappLink = screen.getByRole('link', { name: 'WhatsApp' });

        expect(conditionLink.getAttribute('href')).toBe(
            '/admin/tooth-conditions',
        );
        expect(conditionLink.getAttribute('data-test')).toBe(
            'nav-admin-tooth-conditions',
        );
        expect(
            settingsLink.compareDocumentPosition(conditionLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            conditionLink.compareDocumentPosition(whatsappLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('tanpa settings.manage Kondisi gigi tidak tampil', () => {
        renderSidebar({
            roles: ['admin'],
            permissions: ['users.manage', 'branches.manage'],
        });

        expect(screen.queryByText('Kondisi gigi')).toBeNull();
    });

    // design/03-layout-navigation-sidebar.md §2.1, D-1004: "Bank tindakan" sesudah Kondisi gigi, sebelum Teks persetujuan.
    it('izin settings.manage menampilkan Bank tindakan sesudah Kondisi gigi dan sebelum Teks persetujuan', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: [
                'branches.manage',
                'settings.manage',
                'consent-texts.manage',
            ],
        });

        const conditionLink = screen.getByRole('link', {
            name: 'Kondisi gigi',
        });
        const treatmentLink = screen.getByRole('link', {
            name: 'Bank tindakan',
        });
        const consentLink = screen.getByRole('link', {
            name: 'Teks persetujuan',
        });

        expect(treatmentLink.getAttribute('href')).toBe('/admin/treatments');
        expect(treatmentLink.getAttribute('data-test')).toBe(
            'nav-admin-treatments',
        );
        expect(
            conditionLink.compareDocumentPosition(treatmentLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            treatmentLink.compareDocumentPosition(consentLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('tanpa settings.manage dan bukan Admin cabang, Bank tindakan tidak tampil', () => {
        renderSidebar({ roles: [], permissions: ['branches.manage'] });

        expect(screen.queryByText('Bank tindakan')).toBeNull();
    });

    // design/03-layout-navigation-sidebar.md §2.1, D-217: "Teks persetujuan" (admin/consent-texts, consent-texts.manage) sesudah Kondisi gigi, sebelum WhatsApp.
    it('izin consent-texts.manage menampilkan Teks persetujuan sesudah Kondisi gigi dan sebelum WhatsApp', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: [
                'users.manage',
                'branches.manage',
                'settings.manage',
                'consent-texts.manage',
                'whatsapp.manage',
            ],
        });

        const conditionLink = screen.getByRole('link', {
            name: 'Kondisi gigi',
        });
        const consentLink = screen.getByRole('link', {
            name: 'Teks persetujuan',
        });
        const whatsappLink = screen.getByRole('link', { name: 'WhatsApp' });

        expect(consentLink.getAttribute('href')).toBe('/admin/consent-texts');
        expect(consentLink.getAttribute('data-test')).toBe(
            'nav-admin-consent-texts',
        );
        expect(
            conditionLink.compareDocumentPosition(consentLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            consentLink.compareDocumentPosition(whatsappLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('consent-texts.manage saja menampilkan grup Administrasi hanya berisi Teks persetujuan; tanpa izin itu tidak tampil', () => {
        renderSidebar({
            roles: ['admin'],
            permissions: ['consent-texts.manage'],
        });

        expect(hasGroup('Administrasi')).toBe(true);
        expect(
            screen.getByRole('link', { name: 'Teks persetujuan' }),
        ).not.toBeNull();
        expect(screen.queryByRole('link', { name: 'Pengguna' })).toBeNull();

        cleanup();
        renderSidebar({
            roles: ['admin'],
            permissions: ['users.manage', 'settings.manage'],
        });

        expect(screen.queryByText('Teks persetujuan')).toBeNull();
    });

    // design/03-layout-navigation-sidebar.md §2.1, D-219: "Audit log" (admin/audit-log, audit-log.view) sesudah Teks persetujuan, sebelum WhatsApp.
    // D-262 [harapan lama "Audit log sebelum WhatsApp" diubah atas izin D-254 c]: WhatsApp kini anak Pengaturan sistem,
    // sehingga Audit log (item tingkat atas terakhir) berada sesudah Teks persetujuan dan sesudah WhatsApp.
    it('izin audit-log.view menampilkan Audit log sesudah Teks persetujuan dan sesudah WhatsApp', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: [
                'users.manage',
                'consent-texts.manage',
                'audit-log.view',
                'whatsapp.manage',
            ],
        });

        const consentLink = screen.getByRole('link', {
            name: 'Teks persetujuan',
        });
        const auditLink = screen.getByRole('link', { name: 'Audit log' });
        const whatsappLink = screen.getByRole('link', { name: 'WhatsApp' });

        expect(auditLink.getAttribute('href')).toBe('/admin/audit-log');
        expect(auditLink.getAttribute('data-test')).toBe('nav-admin-audit-log');
        expect(
            consentLink.compareDocumentPosition(auditLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            whatsappLink.compareDocumentPosition(auditLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('audit-log.view saja menampilkan grup Administrasi hanya berisi Audit log, tanpa syarat role; tanpa izin itu tidak tampil', () => {
        renderSidebar({ roles: ['admin'], permissions: ['audit-log.view'] });

        expect(hasGroup('Administrasi')).toBe(true);
        expect(screen.getByRole('link', { name: 'Audit log' })).not.toBeNull();
        expect(screen.queryByRole('link', { name: 'Pengguna' })).toBeNull();

        cleanup();
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['users.manage', 'consent-texts.manage'],
        });

        expect(screen.queryByText('Audit log')).toBeNull();
    });

    // design/03-layout-navigation-sidebar.md §2.1, D-203 (c): "WhatsApp" (admin/whatsapp, whatsapp.manage) item terakhir grup Administrasi.
    it('izin whatsapp.manage menampilkan WhatsApp sesudah Pengaturan sistem', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: [
                'users.manage',
                'branches.manage',
                'settings.manage',
                'whatsapp.manage',
            ],
        });

        const settingsLink = screen.getByRole('link', {
            name: 'Pengaturan sistem',
        });
        const whatsappLink = screen.getByRole('link', { name: 'WhatsApp' });

        expect(whatsappLink.getAttribute('href')).toBe('/admin/whatsapp');
        expect(whatsappLink.getAttribute('data-test')).toBe(
            'nav-admin-whatsapp',
        );
        expect(
            settingsLink.compareDocumentPosition(whatsappLink) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('whatsapp.manage saja menampilkan grup Administrasi hanya berisi WhatsApp, tanpa syarat role', () => {
        renderSidebar({ roles: ['admin'], permissions: ['whatsapp.manage'] });

        expect(hasGroup('Administrasi')).toBe(true);
        expect(screen.getByRole('link', { name: 'WhatsApp' })).not.toBeNull();
        expect(
            screen.queryByRole('link', { name: 'Pengaturan sistem' }),
        ).toBeNull();
    });

    it('tanpa whatsapp.manage WhatsApp tidak tampil', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['users.manage', 'branches.manage', 'settings.manage'],
        });

        expect(screen.queryByRole('link', { name: 'WhatsApp' })).toBeNull();
    });
});

// ACCESS-03, design/03-layout-navigation-sidebar.md §2.1 (grup "Dokter", item Asisten → staff/assistants/index, role doctor), D-84:
// tampil bila role doctor DAN izin assistants.manage; hanya untuk menu, server tetap memeriksa Policy.
describe('AppSidebar grup Dokter (D-84)', () => {
    // D-171 (d): harapan lama "berisi hanya Asisten" + `queryByText('Delegasi')` null bersifat sementara (D-84);
    // diganti menjadi Asisten lalu Delegasi (staff/delegations/index, KeyRound, nav-doctor-delegations, tanpa badge).
    it('dokter dengan izin assistants.manage melihat grup Dokter berisi Asisten lalu Delegasi', () => {
        renderSidebar({
            roles: ['doctor'],
            permissions: ['assistants.manage'],
        });

        expect(hasGroup('Dokter')).toBe(true);

        const link = screen.getByRole('link', { name: 'Asisten' });

        expect(link.getAttribute('href')).toBe('/staff/assistants');
        expect(link.getAttribute('data-test')).toBe('nav-doctor-assistants');

        const delegations = screen.getByRole('link', { name: 'Delegasi' });

        expect(delegations.getAttribute('href')).toBe('/staff/delegations');
        expect(delegations.getAttribute('data-test')).toBe(
            'nav-doctor-delegations',
        );
        expect(
            link.compareDocumentPosition(delegations) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('ACCESS-03, D-84, D-262: aktif di halamannya (/staff/assistants) dan satu-satunya item menu yang aktif', () => {
        mocks.url = '/staff/assistants';
        renderSidebar({
            roles: ['doctor'],
            permissions: ['assistants.manage'],
        });

        expect(
            [
                ...document.querySelectorAll(
                    '[data-sidebar="menu-button"][data-active="true"]',
                ),
            ].map((item) => item.getAttribute('data-test')),
        ).toEqual(['nav-doctor-assistants']);
    });

    it('dokter tanpa izin assistants.manage tidak melihat grup Dokter', () => {
        renderSidebar({ roles: ['doctor'], permissions: [] });

        expect(screen.queryByText('Dokter')).toBeNull();
        expect(screen.queryByRole('link', { name: 'Asisten' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Delegasi' })).toBeNull();
    });

    it('izin assistants.manage tanpa role doctor tidak cukup', () => {
        renderSidebar({
            roles: ['assistant'],
            permissions: ['assistants.manage'],
        });

        expect(screen.queryByText('Dokter')).toBeNull();
        expect(screen.queryByRole('link', { name: 'Asisten' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Delegasi' })).toBeNull();
    });

    it('grup Dokter terpisah dari grup Administrasi: item "Dokter" admin tidak muncul tanpa branches.manage', () => {
        renderSidebar({
            roles: ['doctor'],
            permissions: ['assistants.manage'],
        });

        expect(hasGroup('Administrasi')).toBe(false);
        expect(screen.queryByRole('link', { name: 'Dokter' })).toBeNull();
    });
});

// design/03-layout-navigation-sidebar.md §2.1 (grup "Praktik", item Jadwal → staff/schedules/index, Sesi → staff/sessions/index, role assistant/doctor),
// D-91, D-102: tampil bila role doctor ATAU assistant DAN izin schedules.manage; hanya untuk menu, server tetap memeriksa Policy.
// D-102 butir 2 menambah "Sesi" di bawah "Jadwal" (D-91 menyatakan Sesi ditambahkan di tiket yang membuat halamannya).
describe('AppSidebar grup Praktik (D-91, D-102)', () => {
    it.each(['doctor', 'assistant'])(
        '%s dengan izin schedules.manage melihat grup Praktik berisi Jadwal lalu Sesi',
        (role) => {
            renderSidebar({ roles: [role], permissions: ['schedules.manage'] });

            expect(hasGroup('Praktik')).toBe(true);

            const link = screen.getByRole('link', { name: 'Jadwal' });

            expect(link.getAttribute('href')).toBe('/staff/schedules');
            expect(link.getAttribute('data-test')).toBe(
                'nav-practice-schedules',
            );

            const sessions = screen.getByRole('link', { name: 'Sesi' });

            expect(sessions.getAttribute('href')).toBe('/staff/sessions');
            expect(sessions.getAttribute('data-test')).toBe(
                'nav-practice-sessions',
            );
            expect(
                link.compareDocumentPosition(sessions) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
            expect(screen.queryByText('Laporan')).toBeNull();
        },
    );

    it('petugas tanpa izin schedules.manage tidak melihat grup Praktik', () => {
        renderSidebar({ roles: ['doctor'], permissions: [] });

        expect(hasGroup('Praktik')).toBe(false);
        expect(screen.queryByRole('link', { name: 'Jadwal' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Sesi' })).toBeNull();
    });

    it('izin schedules.manage tanpa role doctor/assistant (mis. superadmin) tidak cukup', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['schedules.manage'],
        });

        expect(hasGroup('Praktik')).toBe(false);
    });

    it('urutan grup: Pasien, Praktik, lalu Dokter (design/03-layout-navigation-sidebar.md §2.1)', () => {
        renderSidebar({
            roles: ['doctor', 'patient'],
            permissions: [
                'appointments.book-own',
                'schedules.manage',
                'assistants.manage',
            ],
        });

        // D-262: Praktik dan Dokter hanya berisi satu item tingkat atas, jadi tanpa judul; daftarnya bernama grup.
        const patient = screen.getByText('Pasien');
        const practice = screen.getByRole('list', { name: 'Praktik' });
        const doctor = screen.getByRole('list', { name: 'Dokter' });

        expect(
            patient.compareDocumentPosition(practice) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            practice.compareDocumentPosition(doctor) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });
});

// design/03-layout-navigation-sidebar.md §2.1, domains/10-reports-audit/backend.md §4 [D-209 f], D-210: item "Laporan" (staff/reports/index) di grup Praktik setelah
// "Sesi", tampil berdasarkan izin `reports.view` saja (tanpa syarat role; Superadmin berizin ikut melihat). Hanya untuk
// menu; server tetap memeriksa Gate. Baris lama "tanpa reports.view → tanpa Laporan" di blok D-91/D-102 tetap berlaku.
describe('AppSidebar item Laporan (D-209, D-210)', () => {
    it.each(['doctor', 'assistant'])(
        '%s dengan schedules.manage dan reports.view melihat Jadwal, Sesi, lalu Laporan',
        (role) => {
            renderSidebar({
                roles: [role],
                permissions: ['schedules.manage', 'reports.view'],
            });

            const sessions = screen.getByRole('link', { name: 'Sesi' });
            const reports = screen.getByRole('link', { name: 'Laporan' });

            expect(reports.getAttribute('href')).toBe('/staff/reports');
            expect(reports.getAttribute('data-test')).toBe(
                'nav-practice-reports',
            );
            expect(
                sessions.compareDocumentPosition(reports) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
        },
    );

    it('superadmin dengan reports.view melihat grup Praktik berisi hanya Laporan', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['schedules.manage', 'reports.view'],
        });

        expect(hasGroup('Praktik')).toBe(true);
        expect(
            screen.getByRole('link', { name: 'Laporan' }).getAttribute('href'),
        ).toBe('/staff/reports');
        expect(screen.queryByRole('link', { name: 'Jadwal' })).toBeNull();
        expect(screen.queryByRole('link', { name: 'Sesi' })).toBeNull();
    });

    it('dokter dengan reports.view tanpa schedules.manage melihat Praktik berisi hanya Laporan', () => {
        renderSidebar({ roles: ['doctor'], permissions: ['reports.view'] });

        expect(hasGroup('Praktik')).toBe(true);
        expect(screen.getByRole('link', { name: 'Laporan' })).not.toBeNull();
        expect(screen.queryByRole('link', { name: 'Jadwal' })).toBeNull();
    });
});

// design/03-layout-navigation.md §8, D-94 A1: kerangka onboarding — sidebar hanya "Onboarding". [Lama: + "Keluar" di bawah sidebar (D-94 A2);
// baru: "Keluar" lewat menu avatar, D-262/D-259 atas izin D-254 c.]
describe('AppSidebar kerangka onboarding (design/03-layout-navigation.md §8, D-94)', () => {
    it('di halaman staff/onboarding/show hanya menampilkan Onboarding, tanpa Keluar di sidebar', () => {
        mocks.component = 'staff/onboarding/show';
        renderSidebar({
            roles: ['assistant', 'patient'],
            permissions: [
                'schedules.manage',
                'appointments.book-own',
                'users.manage',
            ],
        });

        const onboarding = screen.getByRole('link', { name: 'Onboarding' });

        expect(onboarding.getAttribute('href')).toBe('/staff/onboarding');
        expect(onboarding.getAttribute('data-test')).toBe('nav-onboarding');
        // Selalu aktif (D-94 A1): satu-satunya item menu, tertandai aktif.
        expect(onboarding.getAttribute('data-active')).toBe('true');

        for (const label of [
            'Dashboard',
            'Hari ini',
            'Pasien',
            'Praktik',
            'Administrasi',
            'Pengaturan akun',
            'Keluar',
        ]) {
            expect(screen.queryByText(label)).toBeNull();
        }
    });

    it('di halaman lain tidak menampilkan menu Onboarding dan juga tanpa Pengaturan akun di sidebar (D-262)', () => {
        renderSidebar({ roles: ['assistant'], permissions: [] });

        expect(screen.queryByText('Onboarding')).toBeNull();
        expect(screen.queryByText('Pengaturan akun')).toBeNull();
    });
});

// design/03-layout-navigation-sidebar.md §2.1, D-121, D-122 butir 2: item "Persetujuan" di grup "Hari ini" di bawah Dashboard, badge neutral hitungan.
describe('AppSidebar item Persetujuan (design/03-layout-navigation-sidebar.md §2.1, D-122)', () => {
    it.each(['doctor', 'assistant'])(
        '%s dengan izin appointments.manage melihat Persetujuan di bawah Dashboard',
        (role) => {
            renderSidebar({
                roles: [role],
                permissions: ['appointments.manage'],
            });

            const dashboard = screen.getByRole('link', { name: 'Dashboard' });
            const approvals = screen.getByRole('link', {
                name: 'Persetujuan',
            });

            expect(approvals.getAttribute('href')).toBe('/staff/approvals');
            expect(approvals.getAttribute('data-test')).toBe('nav-approvals');
            expect(
                dashboard.compareDocumentPosition(approvals) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
        },
    );

    it('hitungan > 0 tampil sebagai badge neutral dan masuk aria-label', () => {
        mocks.pendingApprovalsCount = 4;
        renderSidebar({
            roles: ['assistant'],
            permissions: ['appointments.manage'],
        });

        const approvals = screen.getByRole('link', {
            name: 'Persetujuan, 4 menunggu',
        });
        const badge = document.querySelector(
            '[data-test="nav-approvals-badge"]',
        );

        expect(approvals.getAttribute('data-test')).toBe('nav-approvals');
        expect(badge?.textContent).toBe('4');
        expect(badge?.className).toContain('bg-muted');
        expect(badge?.className).toContain('text-neutral-foreground');
        expect(badge?.className).toContain('tabular-nums');
    });

    it('D-402: aktif di halamannya (/staff/approvals) dan satu-satunya item menu yang aktif', () => {
        mocks.url = '/staff/approvals';
        mocks.pendingApprovalsCount = 2;
        renderSidebar({
            roles: ['assistant'],
            permissions: ['appointments.manage'],
        });

        expect(
            screen
                .getByRole('link', { name: 'Persetujuan, 2 menunggu' })
                .getAttribute('data-active'),
        ).toBe('true');
        expect(
            [
                ...document.querySelectorAll(
                    '[data-active="true"][data-test^="nav-"]',
                ),
            ].map((item) => item.getAttribute('data-test')),
        ).toEqual(['nav-approvals']);
    });

    // D-402 (dulu Browser `StaffQueueShowTest` QUEUE-01): item Antrean aktif di halaman antrean (design/03-layout-navigation-sidebar.md §2.1, D-149 butir 11).
    it('QUEUE-01, D-149 butir 11: Antrean aktif di halamannya (/staff/queue) dan satu-satunya item menu yang aktif', () => {
        mocks.url = '/staff/queue';
        renderSidebar({
            roles: ['assistant'],
            permissions: ['queue.manage'],
        });

        expect(
            screen
                .getByRole('link', { name: 'Antrean' })
                .getAttribute('data-active'),
        ).toBe('true');
        expect(
            [
                ...document.querySelectorAll(
                    '[data-active="true"][data-test^="nav-"]',
                ),
            ].map((item) => item.getAttribute('data-test')),
        ).toEqual(['nav-queue']);
    });

    // D-402 (dulu Browser `StaffAppointmentShowTest` BOOK-10): halaman detail pendaftaran tidak ada di menu sidebar
    // (design/03-layout-navigation-sidebar.md §2.1), jadi tidak ada item menu yang aktif di sana.
    it('BOOK-10, design/03-layout-navigation-sidebar.md §2.1: halaman detail pendaftaran (/staff/appointments/7) tidak punya item menu yang aktif', () => {
        mocks.url = '/staff/appointments/7';
        mocks.pendingApprovalsCount = 2;
        renderSidebar({
            roles: ['assistant'],
            permissions: ['appointments.manage'],
        });

        expect(
            screen.getByRole('link', { name: 'Persetujuan, 2 menunggu' }),
        ).not.toBeNull();
        expect(
            document.querySelectorAll(
                '[data-sidebar="menu-button"][data-active="true"]',
            ),
        ).toHaveLength(0);
    });

    it('D-402, BOOK-17: menu Dashboard staf menuju /staff/dashboard dan aktif di halamannya', () => {
        mocks.url = '/staff/dashboard';
        renderSidebar({
            roles: ['doctor'],
            permissions: ['appointments.manage'],
        });

        const dashboardLink = screen.getByRole('link', { name: 'Dashboard' });

        expect(dashboardLink.getAttribute('data-test')).toBe('nav-dashboard');
        expect(dashboardLink.getAttribute('href')).toBe('/staff/dashboard');
        expect(dashboardLink.getAttribute('data-active')).toBe('true');
    });

    it('hitungan 0 tanpa badge dan aria-label tetap "Persetujuan"', () => {
        renderSidebar({
            roles: ['doctor'],
            permissions: ['appointments.manage'],
        });

        expect(
            screen.getByRole('link', { name: 'Persetujuan' }),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="nav-approvals-badge"]'),
        ).toBeNull();
    });

    it('item lain tidak mendapat badge', () => {
        mocks.pendingApprovalsCount = 4;
        renderSidebar({
            roles: ['doctor'],
            permissions: ['appointments.manage', 'schedules.manage'],
        });

        expect(
            document.querySelectorAll('[data-sidebar="menu-badge"]').length,
        ).toBe(1);
    });

    it('tanpa izin appointments.manage tidak tampil', () => {
        renderSidebar({ roles: ['doctor'], permissions: [] });

        expect(screen.queryByRole('link', { name: /Persetujuan/ })).toBeNull();
    });

    it('izin appointments.manage tanpa role doctor/assistant tidak cukup', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['appointments.manage'],
        });

        expect(screen.queryByRole('link', { name: /Persetujuan/ })).toBeNull();
    });
});

// D-124: item "Dashboard" menuju staff.dashboard hanya untuk izin appointments.manage (sama dengan syarat pengalihan
// `/dashboard` D-123); pengguna lain tetap `/dashboard` agar tidak menuju halaman 403.
describe('AppSidebar item Dashboard (D-124)', () => {
    it.each(['doctor', 'assistant'])(
        '%s dengan izin appointments.manage menuju /staff/dashboard',
        (role) => {
            renderSidebar({
                roles: [role],
                permissions: ['appointments.manage'],
            });

            expect(
                screen
                    .getByRole('link', { name: 'Dashboard' })
                    .getAttribute('href'),
            ).toBe('/staff/dashboard');
        },
    );

    it('izin appointments.manage tanpa role doctor/assistant (superadmin) tetap menuju /staff/dashboard', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['appointments.manage'],
        });

        expect(
            screen
                .getByRole('link', { name: 'Dashboard' })
                .getAttribute('href'),
        ).toBe('/staff/dashboard');
    });

    it('pengguna tanpa role dan tanpa izin (admin tanpa izin) tetap melihat Dashboard menuju /dashboard', () => {
        renderSidebar({ roles: ['admin'], permissions: [] });

        expect(hasGroup('Hari ini')).toBe(true);
        expect(
            screen
                .getByRole('link', { name: 'Dashboard' })
                .getAttribute('href'),
        ).toBe('/dashboard');
        expect(screen.queryByRole('link', { name: 'Beranda' })).toBeNull();
    });

    // D-137: pasien memakai "Beranda" di grup Pasien; item "Dashboard" dan grup "Hari ini" tidak tampil (tanpa dua
    // item ke tujuan yang sama).
    it('pasien tanpa appointments.manage tidak melihat Dashboard dan grup Hari ini; Beranda menuju /dashboard', () => {
        renderSidebar({
            roles: ['patient'],
            permissions: ['appointments.book-own'],
        });

        expect(screen.queryByRole('link', { name: 'Dashboard' })).toBeNull();
        expect(screen.queryByText('Hari ini')).toBeNull();
        expect(
            screen.getByRole('link', { name: 'Beranda' }).getAttribute('href'),
        ).toBe('/dashboard');
    });

    // `/dashboard` mengalihkan pemilik appointments.manage ke staff.dashboard [D-124]: Beranda tak terjangkau, tidak tampil.
    it('user dua-peran (pasien + appointments.manage) melihat Dashboard ke /staff/dashboard dan tanpa Beranda', () => {
        renderSidebar({
            roles: ['doctor', 'patient'],
            permissions: ['appointments.manage', 'appointments.book-own'],
        });

        expect(
            screen
                .getByRole('link', { name: 'Dashboard' })
                .getAttribute('href'),
        ).toBe('/staff/dashboard');
        expect(screen.queryByRole('link', { name: 'Beranda' })).toBeNull();
    });
});

// design/03-layout-navigation-sidebar.md §2.1 (grup "Hari ini": Daftar walk-in → staff/walk-in/create, asisten/admin klinik), D-266: kemampuan datang dari
// server (`auth.user.can_walk_in` = izin appointments.manage + patients.manage + bukan dokter murni); dokter tidak melihatnya.
// Lama (D-129 butir 3): doctor/assistant + dua izin → baru: peran harian + `can_walk_in`, dokter dikecualikan [D-266, D-267 a].
describe('AppSidebar item Daftar walk-in (design/03-layout-navigation-sidebar.md §2.1, D-129, D-266)', () => {
    it.each(['assistant', 'admin'])(
        '%s dengan can_walk_in melihat "Daftar walk-in" setelah Persetujuan',
        (role) => {
            renderSidebar({
                roles: [role],
                permissions: ['appointments.manage', 'patients.manage'],
                can_walk_in: true,
            });

            const approvals = screen.getByRole('link', {
                name: 'Persetujuan',
            });
            const walkIn = screen.getByRole('link', {
                name: 'Daftar walk-in',
            });

            expect(walkIn.getAttribute('href')).toBe('/staff/walk-in/create');
            expect(walkIn.getAttribute('data-test')).toBe('nav-walk-in');
            expect(
                walkIn.querySelector('svg')?.getAttribute('class'),
            ).toContain('lucide-user-plus');
            expect(
                approvals.compareDocumentPosition(walkIn) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
        },
    );

    it.each(['doctor', 'assistant'])(
        '%s tanpa can_walk_in tidak melihat "Daftar walk-in" walau izin lengkap [D-266]',
        (role) => {
            renderSidebar({
                roles: [role],
                permissions: ['appointments.manage', 'patients.manage'],
                can_walk_in: false,
            });

            expect(
                screen.getByRole('link', { name: 'Persetujuan' }),
            ).not.toBeNull();
            expect(
                screen.queryByRole('link', { name: 'Daftar walk-in' }),
            ).toBeNull();
        },
    );

    it('dokter tetap melihat Antrean dan Persetujuan tetapi tidak Daftar walk-in [D-266]', () => {
        renderSidebar({
            roles: ['doctor'],
            permissions: [
                'appointments.manage',
                'patients.manage',
                'queue.manage',
            ],
            can_walk_in: false,
        });

        expect(screen.getByRole('link', { name: 'Antrean' })).not.toBeNull();
        expect(
            screen.queryByRole('link', { name: 'Daftar walk-in' }),
        ).toBeNull();
    });

    it('izin lengkap dan can_walk_in tanpa peran harian (Superadmin) tetap tanpa menu [aturan lama dipertahankan, D-266 butir 4]', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['appointments.manage', 'patients.manage'],
            can_walk_in: true,
        });

        expect(
            screen.queryByRole('link', { name: 'Daftar walk-in' }),
        ).toBeNull();
    });
});

// design/03-layout-navigation-sidebar.md §2.1 (grup "Pasien": Pasien → staff/patients/index, assistant/doctor), D-132 (halaman memerlukan
// patients.manage), D-133 butir 14: ikon Users, satu grup "Pasien" bersama item pasien-akun (urutan D-112 tetap).
describe('AppSidebar item Pasien petugas (design/03-layout-navigation-sidebar.md §2.1, D-133)', () => {
    it.each(['doctor', 'assistant'])(
        '%s dengan izin patients.manage melihat grup Pasien berisi item "Pasien"',
        (role) => {
            renderSidebar({ roles: [role], permissions: ['patients.manage'] });

            const link = screen.getByRole('link', { name: 'Pasien' });

            expect(link.getAttribute('href')).toBe('/staff/patients');
            expect(link.getAttribute('data-test')).toBe('nav-patients');
            expect(link.querySelector('svg')?.getAttribute('class')).toContain(
                'lucide-users',
            );
            // D-262 [lama: judul grup + item = dua elemen "Pasien"]: grup berisi satu item tingkat atas tanpa judul.
            expect(hasGroup('Pasien')).toBe(true);
            expect(screen.getAllByText('Pasien')).toHaveLength(1);
        },
    );

    it('tanpa patients.manage atau tanpa role doctor/assistant/superadmin tidak tampil', () => {
        renderSidebar({ roles: ['doctor'], permissions: [] });

        expect(screen.queryByRole('link', { name: 'Pasien' })).toBeNull();

        cleanup();
        renderSidebar({ roles: ['superadmin'], permissions: [] });

        expect(screen.queryByRole('link', { name: 'Pasien' })).toBeNull();

        cleanup();
        renderSidebar({ roles: [], permissions: ['patients.manage'] });

        expect(screen.queryByRole('link', { name: 'Pasien' })).toBeNull();
    });

    it('user ber-dua-peran: satu judul grup "Pasien", item Daftar, Keluarga lalu Pasien', () => {
        renderSidebar({
            roles: ['doctor', 'patient'],
            permissions: ['patients.manage', 'appointments.book-own'],
        });

        // Satu judul grup + satu item "Pasien" = dua teks (bukan tiga).
        expect(screen.getAllByText('Pasien')).toHaveLength(2);

        const booking = screen.getByRole('link', { name: 'Daftar' });
        const family = screen.getByRole('link', { name: 'Keluarga' });
        const staff = screen.getByRole('link', { name: 'Pasien' });

        expect(
            booking.compareDocumentPosition(family) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(
            family.compareDocumentPosition(staff) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });

    it('grup Pasien petugas berada di atas Praktik (D-112)', () => {
        renderSidebar({
            roles: ['doctor'],
            permissions: ['patients.manage', 'schedules.manage'],
        });

        const patients = screen.getByRole('link', { name: 'Pasien' });
        // D-262: grup Praktik berisi satu item tingkat atas (Jadwal), jadi tanpa judul; daftarnya bernama grup.
        const practice = screen.getByRole('list', { name: 'Praktik' });

        expect(
            patients.compareDocumentPosition(practice) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
    });
});

// design/03-layout-navigation-sidebar.md §2.1 (grup "Hari ini": Antrean → staff/queue/show, assistant/doctor, setelah Persetujuan dan sebelum Daftar
// walk-in), domains/05-queue/backend.md §4 D-148 (halaman memerlukan `queue.manage`; `appointments.manage` tidak menggantikan),
// D-149 butir 11: ikon ListOrdered, data-test nav-queue, tanpa badge.
describe('AppSidebar item Antrean (design/03-layout-navigation-sidebar.md §2.1, D-149)', () => {
    it.each(['assistant', 'admin'])(
        '%s dengan izin queue.manage melihat "Antrean" setelah Persetujuan dan sebelum Daftar walk-in',
        (role) => {
            renderSidebar({
                roles: [role],
                permissions: [
                    'appointments.manage',
                    'patients.manage',
                    'queue.manage',
                ],
                can_walk_in: true,
            });

            const approvals = screen.getByRole('link', {
                name: 'Persetujuan',
            });
            const queue = screen.getByRole('link', { name: 'Antrean' });
            const walkIn = screen.getByRole('link', {
                name: 'Daftar walk-in',
            });

            expect(queue.getAttribute('href')).toBe('/staff/queue');
            expect(queue.getAttribute('data-test')).toBe('nav-queue');
            expect(queue.querySelector('svg')?.getAttribute('class')).toContain(
                'lucide-list-ordered',
            );
            expect(queue.querySelector('[data-slot="badge"]')).toBeNull();
            expect(
                approvals.compareDocumentPosition(queue) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
            expect(
                queue.compareDocumentPosition(walkIn) &
                    Node.DOCUMENT_POSITION_FOLLOWING,
            ).toBeTruthy();
        },
    );

    it('queue.manage saja (tanpa appointments.manage) tetap menampilkan Antrean di grup Hari ini', () => {
        renderSidebar({ roles: ['assistant'], permissions: ['queue.manage'] });

        expect(screen.getByRole('link', { name: 'Antrean' })).toBeTruthy();
        expect(screen.getByText('Hari ini')).toBeTruthy();
    });

    it('tanpa izin queue.manage tidak tampil, walau punya appointments.manage', () => {
        renderSidebar({
            roles: ['doctor'],
            permissions: ['appointments.manage'],
        });

        expect(screen.queryByRole('link', { name: 'Antrean' })).toBeNull();
    });

    it('izin queue.manage tanpa role doctor/assistant tidak cukup', () => {
        renderSidebar({ roles: ['superadmin'], permissions: ['queue.manage'] });

        expect(screen.queryByRole('link', { name: 'Antrean' })).toBeNull();
    });
});

// design/03-layout-navigation-sidebar.md §2.1 (tabel "Isi menu per role": Delegasi → staff/delegations/index untuk assistant dan doctor; hitungan
// "Delegasi N" = permintaan delegasi pending untuk dokter, badge neutral), D-173 (viewAny asisten = role assistant +
// medical-records.request-change; shared `pendingDelegationRequestsCount`), D-174 (grup Dokter asisten hanya berisi Delegasi,
// data-test sama, badge hanya jalur dokter, tidak tampil bila 0; pola badge D-122).
describe('AppSidebar item Delegasi asisten dan hitungan Delegasi N (D-173, D-174)', () => {
    it('asisten dengan medical-records.request-change melihat grup Dokter berisi hanya Delegasi, tanpa badge', () => {
        mocks.pendingDelegationRequestsCount = 3;
        renderSidebar({
            roles: ['assistant'],
            permissions: ['medical-records.request-change'],
        });

        expect(hasGroup('Dokter')).toBe(true);
        expect(screen.queryByRole('link', { name: 'Asisten' })).toBeNull();
        const delegations = screen.getByRole('link', { name: 'Delegasi' });
        expect(delegations.getAttribute('href')).toBe('/staff/delegations');
        expect(delegations.getAttribute('data-test')).toBe(
            'nav-doctor-delegations',
        );
        expect(
            document.querySelector(
                '[data-test="nav-doctor-delegations-badge"]',
            ),
        ).toBeNull();
    });

    it('role assistant tanpa medical-records.request-change tidak melihat Delegasi', () => {
        renderSidebar({ roles: ['assistant'], permissions: [] });

        expect(screen.queryByRole('link', { name: /Delegasi/ })).toBeNull();
    });

    it('izin medical-records.request-change tanpa role assistant tidak cukup', () => {
        renderSidebar({
            roles: ['admin'],
            permissions: ['medical-records.request-change'],
        });

        expect(screen.queryByRole('link', { name: /Delegasi/ })).toBeNull();
    });

    it('dokter: hitungan > 0 tampil sebagai badge neutral dan masuk aria-label', () => {
        mocks.pendingDelegationRequestsCount = 2;
        renderSidebar({
            roles: ['doctor'],
            permissions: ['assistants.manage'],
        });

        const delegations = screen.getByRole('link', {
            name: 'Delegasi, 2 menunggu',
        });
        const badge = document.querySelector(
            '[data-test="nav-doctor-delegations-badge"]',
        );

        expect(delegations.getAttribute('data-test')).toBe(
            'nav-doctor-delegations',
        );
        expect(badge?.textContent).toBe('2');
        expect(badge?.className).toContain('bg-muted');
        expect(badge?.className).toContain('text-neutral-foreground');
    });

    it('dokter: hitungan 0 tanpa badge', () => {
        renderSidebar({
            roles: ['doctor'],
            permissions: ['assistants.manage'],
        });

        expect(screen.getByRole('link', { name: 'Delegasi' })).not.toBeNull();
        expect(
            document.querySelector(
                '[data-test="nav-doctor-delegations-badge"]',
            ),
        ).toBeNull();
    });

    it('dokter yang juga asisten mendapat satu item Delegasi saja (jalur dokter, dengan badge)', () => {
        mocks.pendingDelegationRequestsCount = 1;
        renderSidebar({
            roles: ['doctor', 'assistant'],
            permissions: [
                'assistants.manage',
                'medical-records.request-change',
            ],
        });

        expect(screen.getAllByRole('link', { name: /^Delegasi/ }).length).toBe(
            1,
        );
        expect(
            screen.getByRole('link', { name: 'Delegasi, 1 menunggu' }),
        ).not.toBeNull();
        expect(screen.getByRole('link', { name: 'Asisten' })).not.toBeNull();
    });
});

// design/03-layout-navigation-sidebar.md §2.1 (item "Permintaan perubahan" grup Pasien, role assistant/doctor; hitungan "Permintaan perubahan N" =
// `pending` untuk dokter, badge neutral), kontrak D-176 (Policy viewAny: dokter view+edit ATAU asisten
// view+request-change; shared `pendingMedicalChangeRequestsCount`), D-177 d (setelah "Pasien", ikon FilePenLine,
// `nav-change-requests`, badge hanya jalur dokter, multi-role satu item).
describe('AppSidebar item Permintaan perubahan dan hitungan (D-176, D-177)', () => {
    const doctorPermissions = [
        'medical-records.view',
        'medical-records.edit',
        'patients.manage',
    ];

    it('dokter: item di grup Pasien sesudah Pasien, menuju /staff/change-requests, badge neutral + aria-label', () => {
        mocks.pendingMedicalChangeRequestsCount = 2;
        renderSidebar({ roles: ['doctor'], permissions: doctorPermissions });

        const link = screen.getByRole('link', {
            name: 'Permintaan perubahan, 2 menunggu',
        });
        expect(link.getAttribute('href')).toBe('/staff/change-requests');
        expect(link.getAttribute('data-test')).toBe('nav-change-requests');
        const badge = document.querySelector(
            '[data-test="nav-change-requests-badge"]',
        );
        expect(badge?.textContent).toBe('2');
        expect(badge?.className).toContain('bg-muted');
        expect(badge?.className).toContain('text-neutral-foreground');
        // D-177: item berbadge memberi ruang kanan agar badge tidak menimpa label panjang (label terpotong rapi "…").
        expect(link.className.split(' ')).toContain('pr-8');

        const patients = screen.getByRole('link', { name: 'Pasien' });
        expect(
            patients.compareDocumentPosition(link) &
                Node.DOCUMENT_POSITION_FOLLOWING,
        ).toBeTruthy();
        expect(patients.closest('[data-sidebar="group"]')).toBe(
            link.closest('[data-sidebar="group"]'),
        );
    });

    it('dokter: hitungan 0 tanpa badge', () => {
        renderSidebar({ roles: ['doctor'], permissions: doctorPermissions });

        expect(
            screen.getByRole('link', { name: 'Permintaan perubahan' }),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="nav-change-requests-badge"]'),
        ).toBeNull();
    });

    it('asisten dengan view + request-change melihat item tanpa badge walau hitungan > 0', () => {
        mocks.pendingMedicalChangeRequestsCount = 3;
        renderSidebar({
            roles: ['assistant'],
            permissions: [
                'medical-records.view',
                'medical-records.request-change',
            ],
        });

        expect(
            screen.getByRole('link', { name: 'Permintaan perubahan' }),
        ).not.toBeNull();
        expect(
            document.querySelector('[data-test="nav-change-requests-badge"]'),
        ).toBeNull();
    });

    it.each([
        [['doctor'], ['medical-records.view']],
        [['doctor'], ['medical-records.edit']],
        [['assistant'], ['medical-records.request-change']],
        [['assistant'], ['medical-records.view']],
        [
            ['admin'],
            [
                'medical-records.view',
                'medical-records.edit',
                'medical-records.request-change',
            ],
        ],
    ])('role %j dengan izin %j tidak melihat item', (roles, permissions) => {
        renderSidebar({ roles, permissions });

        expect(
            screen.queryByRole('link', { name: /Permintaan perubahan/ }),
        ).toBeNull();
    });

    it('dokter yang juga asisten mendapat satu item (jalur dokter, dengan badge)', () => {
        mocks.pendingMedicalChangeRequestsCount = 1;
        renderSidebar({
            roles: ['doctor', 'assistant'],
            permissions: [
                'medical-records.view',
                'medical-records.edit',
                'medical-records.request-change',
            ],
        });

        expect(
            screen.getAllByRole('link', { name: /^Permintaan perubahan/ })
                .length,
        ).toBe(1);
        expect(
            screen.getByRole('link', {
                name: 'Permintaan perubahan, 1 menunggu',
            }),
        ).not.toBeNull();
    });
});

// MT-T10.3-02, D-242 butir 2, D-244 butir 3: Admin cabang (role admin + paket 7 izin operasional) melihat menu kerja harian;
// Admin tanpa cabang menerima `permissions: []` dari server (UserResource) sehingga tidak melihatnya; menu khusus dokter tetap
// khusus dokter. Lama (D-242 sebelum): menu kerja harian hanya untuk role doctor/assistant → baru: ditambah role admin.
const ADMIN_PACKAGE = [
    'appointments.manage',
    'patients.manage',
    'patients.move-account',
    'schedules.manage',
    'queue.manage',
    'reports.view',
    'reports.export',
];
const DAILY_WORK_TEST_IDS = [
    'nav-dashboard',
    'nav-approvals',
    'nav-walk-in',
    'nav-queue',
    'nav-patients',
    'nav-practice-schedules',
    'nav-practice-sessions',
    'nav-practice-reports',
];

const navTest = (id: string) => document.querySelector(`[data-test="${id}"]`);

describe('AppSidebar menu kerja harian Admin cabang (D-242 butir 2)', () => {
    it('Admin ber-cabang (role admin + paket izin) melihat Dashboard, Persetujuan, Daftar walk-in, Antrean, Pasien, Jadwal, Sesi, dan Laporan', () => {
        renderSidebar({
            roles: ['admin'],
            permissions: ADMIN_PACKAGE,
            can_walk_in: true,
        });

        for (const id of DAILY_WORK_TEST_IDS) {
            expect(navTest(id), id).not.toBeNull();
        }
        expect(navTest('nav-dashboard')?.getAttribute('href')).toBe(
            '/staff/dashboard',
        );
    });

    it('Admin tanpa cabang (permissions kosong dari server) tidak melihat menu kerja harian maupun grup Administrasi', () => {
        renderSidebar({ roles: ['admin'], permissions: [] });

        for (const id of DAILY_WORK_TEST_IDS) {
            if (id !== 'nav-dashboard') {
                expect(navTest(id), id).toBeNull();
            }
        }
        expect(hasGroup('Administrasi')).toBe(false);
    });

    it('menu khusus dokter dan asisten tetap tidak tampil untuk Admin', () => {
        renderSidebar({ roles: ['admin'], permissions: ADMIN_PACKAGE });

        for (const id of [
            'nav-doctor-assistants',
            'nav-doctor-delegations',
            'nav-change-requests',
        ]) {
            expect(navTest(id), id).toBeNull();
        }
        expect(hasGroup('Administrasi')).toBe(false);
    });
});

// D-262 [matriks lama "daftar menu persis per peran (audit menu)" dihapus atas izin D-254 c]: digantikan matriks pohon
// bersarang (tertutup dan terbuka) di `app-sidebar-nested.test.tsx`.
describe('AppSidebar Admin cabang melihat Cabang dan Dokter (MT-T10.4-02, D-242 butir 3)', () => {
    it('Admin ber-branches.manage melihat Cabang dan Dokter (per cabang); Superadmin juga', () => {
        renderSidebar({ roles: ['admin'], permissions: ['branches.manage'] });

        expect(screen.getByRole('link', { name: 'Cabang' })).not.toBeNull();
        expect(screen.getByRole('link', { name: 'Dokter' })).not.toBeNull();
        cleanup();

        renderSidebar({
            roles: ['superadmin'],
            permissions: ['branches.manage'],
        });
        expect(screen.getByRole('link', { name: 'Dokter' })).not.toBeNull();
    });
});

// Harapan: D-332 (keputusan user 2 Des 2026, "Ya, notifikasi + menu"): menu Delegasi jalur dokter membawa `?tab=permintaan` selama
// ada permintaan menunggu (di ponsel mendarat di segmen Permintaan); hitungan 0 = alamat polos; jalur asisten selalu polos.
describe('AppSidebar item Delegasi membawa segmen Permintaan (D-332)', () => {
    it('dokter dengan hitungan > 0: href /staff/delegations?tab=permintaan, data-test dan badge tidak berubah', () => {
        mocks.pendingDelegationRequestsCount = 2;
        renderSidebar({
            roles: ['doctor'],
            permissions: ['assistants.manage'],
        });

        const link = screen.getByRole('link', { name: 'Delegasi, 2 menunggu' });

        expect(link.getAttribute('href')).toBe(
            '/staff/delegations?tab=permintaan',
        );
        expect(link.getAttribute('data-test')).toBe('nav-doctor-delegations');
        expect(
            document.querySelector('[data-test="nav-doctor-delegations-badge"]')
                ?.textContent,
        ).toBe('2');
    });

    it('dokter dengan hitungan 0: href polos /staff/delegations', () => {
        renderSidebar({
            roles: ['doctor'],
            permissions: ['assistants.manage'],
        });

        expect(
            screen.getByRole('link', { name: 'Delegasi' }).getAttribute('href'),
        ).toBe('/staff/delegations');
    });

    it('asisten tetap polos walau hitungan bersama > 0', () => {
        mocks.pendingDelegationRequestsCount = 3;
        renderSidebar({
            roles: ['assistant'],
            permissions: ['medical-records.request-change'],
        });

        expect(
            screen.getByRole('link', { name: 'Delegasi' }).getAttribute('href'),
        ).toBe('/staff/delegations');
    });
});

// design/03-layout-navigation-sidebar.md §2.1, D-1016: Superadmin membuka "Pasien" dan "Permintaan perubahan" (baca), tanpa menu
// kerja harian; "Permintaan perubahan" tidak di-prefetch bagi akun Superadmin karena memuatnya sudah dicatat.
describe('AppSidebar jalan masuk Superadmin ke data pasien (D-1016)', () => {
    const superadminPermissions = [
        ...ADMIN_PACKAGE,
        'medical-records.view',
        'reports.view',
    ];

    const prefetchOf = (id: string) =>
        navTest(id)?.getAttribute('data-prefetch');

    it('Superadmin melihat Pasien dan Permintaan perubahan tanpa badge, tanpa menu kerja harian', () => {
        mocks.pendingMedicalChangeRequestsCount = 3;
        renderSidebar({
            roles: ['superadmin'],
            permissions: superadminPermissions,
            can_walk_in: true,
        });

        expect(navTest('nav-patients')?.getAttribute('href')).toBe(
            '/staff/patients',
        );
        expect(navTest('nav-change-requests')?.getAttribute('href')).toBe(
            '/staff/change-requests',
        );
        expect(navTest('nav-change-requests-badge')).toBeNull();

        for (const id of [
            'nav-approvals',
            'nav-queue',
            'nav-walk-in',
            'nav-practice-schedules',
            'nav-practice-sessions',
        ]) {
            expect(navTest(id), id).toBeNull();
        }
    });

    it('Superadmin tanpa medical-records.view: Pasien tanpa anak', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: ['patients.manage'],
        });

        expect(navTest('nav-patients')?.tagName).toBe('A');
        expect(navTest('nav-patients-toggle')).toBeNull();
        expect(navTest('nav-change-requests')).toBeNull();
    });

    it('Superadmin: Permintaan perubahan tanpa prefetch, Pasien tetap prefetch', () => {
        renderSidebar({
            roles: ['superadmin'],
            permissions: superadminPermissions,
        });

        expect(prefetchOf('nav-change-requests')).toBe('false');
        expect(prefetchOf('nav-patients')).toBe('true');
    });

    it.each([
        ['doctor', 'medical-records.edit', 'Permintaan perubahan, 2 menunggu'],
        ['assistant', 'medical-records.request-change', 'Permintaan perubahan'],
        ['admin', 'branches.manage', 'Permintaan perubahan'],
    ])(
        'Superadmin yang juga %s: satu item per menu, tanpa prefetch',
        (role, permission, label) => {
            mocks.pendingMedicalChangeRequestsCount = 2;
            renderSidebar({
                roles: ['superadmin', role],
                permissions: [...superadminPermissions, permission],
            });

            expect(
                document.querySelectorAll('[data-test="nav-patients"]'),
            ).toHaveLength(1);
            expect(
                document.querySelectorAll('[data-test="nav-change-requests"]'),
            ).toHaveLength(1);
            expect(
                navTest('nav-change-requests')?.getAttribute('aria-label'),
            ).toBe(label);
            expect(prefetchOf('nav-change-requests')).toBe('false');
        },
    );

    it.each([
        ['doctor', 'medical-records.edit'],
        ['assistant', 'medical-records.request-change'],
    ])('%s biasa: Permintaan perubahan tetap prefetch', (role, permission) => {
        renderSidebar({
            roles: [role],
            permissions: ['medical-records.view', permission],
        });

        expect(prefetchOf('nav-change-requests')).toBe('true');
    });
});
