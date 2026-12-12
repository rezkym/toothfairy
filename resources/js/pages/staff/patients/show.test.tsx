import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeAll, describe, expect, it, vi } from 'vite-plus/test';

import type { StaffPatient } from '@/components/patients/patient-options';
import PatientShow from '@/pages/staff/patients/show';

const { pageProps, setLayoutProps } = vi.hoisted(() => ({
    pageProps: { current: {} as Record<string, unknown> },
    setLayoutProps: vi.fn(),
}));

vi.mock('@inertiajs/react', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@inertiajs/react')>()),
    usePage: () => ({
        props: pageProps.current,
        url: '/staff/patients/7',
    }),
    setLayoutProps,
    Head: ({ title }: { title?: string }) => <title>{title}</title>,
}));

// D-402: isi halaman `staff/patients/show` (domains/01-auth-account/ui.md §2, D-133 butir 8–12, D-266, D-134/D-135) dibuktikan di sini (dulu
// Browser `StaffPatientShowTest`, ID sumber sama); tiap komponen punya test sendiri (`patient-profile-panel`,
// `patient-info-list`, `patient-tabs`), props: Feature `Patients/StaffPatientShowTest`.
beforeAll(() => {
    window.matchMedia ??= ((query: string) => ({
        matches: false,
        media: query,
        addEventListener: () => {},
        removeEventListener: () => {},
        addListener: () => {},
        removeListener: () => {},
        dispatchEvent: () => false,
        onchange: null,
    })) as unknown as typeof window.matchMedia;
});

afterEach(() => {
    cleanup();
    setLayoutProps.mockReset();
});

const SITI: StaffPatient = {
    id: 7,
    name: 'Siti Aminah',
    medical_record_number: 'RM-2036-00001',
    phone: '6281234567890',
    account_user_id: 3,
    relationship_to_account: 'child',
    relationship_label: 'Anak',
    account_name: 'Budi Pemilik Akun',
    account_phone: '6281399990000',
    nik: '1234567890123456',
    birth_date: '1990-01-02',
    gender: 'female',
    gender_label: 'Perempuan',
    address: 'Jalan Fiktif 1',
};

function renderShow({
    patient = SITI,
    canWalkIn = true,
    permissions = ['patients.manage', 'patients.move-account'],
}: {
    patient?: StaffPatient;
    canWalkIn?: boolean;
    permissions?: string[];
} = {}) {
    pageProps.current = {
        auth: { user: { can_walk_in: canWalkIn, permissions } },
        clinicTimezone: 'Asia/Jakarta',
    };

    return render(
        <PatientShow
            patient={patient}
            genders={[]}
            relationships={[]}
            filters={{ q: null }}
            files={null}
            can_manage_files
            can_view_clinical
            can_reset_password={false}
            follow_ups={null}
            visits={null}
            summary={null}
        />,
    );
}

const byTest = (testId: string) =>
    document.querySelector(`[data-test="${testId}"]`);

function menuItems(): (string | null)[] {
    fireEvent.keyDown(byTest('patient-menu') as HTMLElement, { key: 'Enter' });

    return screen.getAllByRole('menuitem').map((item) => item.textContent);
}

describe('staff/patients/show isi halaman (D-133, D-266, D-134)', () => {
    it('domains/01-auth-account/ui.md §2, design/03-layout-navigation.md §5, design/03-layout-navigation-tab.md §7a, design/04-components/02-cards-alerts-badges.md §6 [D-133 butir 8–11; harapan tab diubah atas izin D-187 g, D-190 f dan D-192 g]: header objek pasien, tab Ringkasan aktif + Kunjungan + Lampiran + Kontrol, kartu identitas, tombol utama "Daftarkan ke sesi" [aktor asisten]', () => {
        renderShow();

        expect(document.querySelector('title')?.textContent).toBe(
            'Siti Aminah',
        );
        expect(document.querySelector('h1')?.textContent).toBe('Siti Aminah');
        expect(setLayoutProps).toHaveBeenCalledWith({
            breadcrumbs: [
                {
                    title: 'Pasien',
                    href: expect.objectContaining({ url: '/staff/patients' }),
                },
                {
                    title: 'Siti Aminah',
                    href: expect.objectContaining({ url: '/staff/patients/7' }),
                },
            ],
        });
        expect(byTest('patient-rm-badge')?.textContent).toBe('RM-2036-00001');
        expect(
            document.querySelector(
                '[data-test="patient-tabs"] a[aria-current="page"]',
            )?.textContent,
        ).toBe('Ringkasan');
        expect(
            [...document.querySelectorAll('[data-test="patient-tabs"] a')].map(
                (link) => link.textContent,
            ),
        ).toEqual(['Ringkasan', 'Kunjungan', 'Lampiran', 'Kontrol']);
        expect(byTest('patient-tabs')?.textContent).not.toContain('Odontogram');
        expect(byTest('patient-info-value-phone')?.textContent).toBe(
            '0812 3456 7890',
        );
        expect(byTest('patient-info-value-nik')?.textContent).toBe(
            '1234567890123456',
        );
        expect(byTest('patient-info-value-birth_date')?.textContent).toBe(
            '2 Jan 1990',
        );
        expect(byTest('patient-info-value-gender')?.textContent).toBe(
            'Perempuan',
        );
        expect(byTest('patient-info-value-address')?.textContent).toBe(
            'Jalan Fiktif 1',
        );
        expect(byTest('patient-info-value-account')?.textContent).toBe(
            'Budi Pemilik Akun (Anak) · 0813 9999 0000',
        );
        expect(byTest('register-session-button')?.textContent).toBe(
            'Daftarkan ke sesi',
        );
        expect(byTest('register-session-button')?.getAttribute('href')).toBe(
            '/staff/walk-in/create?patient_id=7',
        );
        expect(byTest('patient-menu')?.getAttribute('aria-label')).toBe(
            'Lainnya',
        );
    });

    it('item menu "Lainnya" mengikuti izin patients.move-account dan status akun pasien (AUTH-09, AUTH-19, D-134 [D-135 butir A])', () => {
        const offline = {
            ...SITI,
            account_user_id: null,
            account_name: null,
            account_phone: null,
            relationship_to_account: null,
            relationship_label: null,
        };

        // Pasien berakun: "Pindahkan ke akun lain", tanpa "Tautkan ke akun"; "Ubah identitas" tetap pertama.
        renderShow();
        expect(menuItems()).toEqual([
            'Ubah identitas',
            'Pindahkan ke akun lain',
        ]);
        cleanup();

        // Pasien tanpa akun: "Tautkan ke akun" (patients.manage cukup), tanpa "Pindahkan ke akun lain".
        renderShow({ patient: offline });
        expect(menuItems()).toEqual(['Ubah identitas', 'Tautkan ke akun']);
        cleanup();

        // Tanpa izin patients.move-account: item pindah hilang walau pasien punya akun; item tautkan tidak terpengaruh.
        renderShow({ permissions: ['patients.manage'] });
        expect(menuItems()).toEqual(['Ubah identitas']);
        cleanup();
        renderShow({ patient: offline, permissions: ['patients.manage'] });
        expect(menuItems()).toEqual(['Ubah identitas', 'Tautkan ke akun']);
    });

    it('D-266: dokter (tanpa can_walk_in) tidak melihat tombol "Daftarkan ke sesi"; menu "Lainnya" tetap ada', () => {
        renderShow({ canWalkIn: false });

        expect(byTest('register-session-button')).toBeNull();
        expect(byTest('patient-menu')).not.toBeNull();
        expect(
            byTest('patient-info-identity')?.querySelector('h2')?.textContent,
        ).toBe('Identitas');
    });
});
