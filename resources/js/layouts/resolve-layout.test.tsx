import type { Page } from '@inertiajs/core';
import { describe, expect, it, vi } from 'vite-plus/test';

import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import PatientLayout from '@/layouts/patient-layout';
import PublicLayout from '@/layouts/public-layout';
import { resolveLayout } from '@/layouts/resolve-layout';
import SettingsLayout from '@/layouts/settings/layout';

vi.mock('@/hooks/use-mobile', () => ({ useIsMobile: () => false }));

function pageOf(roles: string[] | null): Page {
    return {
        props: { auth: { user: roles && { id: 1, roles } } },
    } as unknown as Page;
}

// design/03-layout-navigation.md §1, §3.1 dan D-260: halaman settings/* milik akun pasien memakai kerangka pasien (bottom nav tetap tampil);
// akun yang juga petugas tetap memakai kerangka petugas agar sidebar petugas tidak hilang di ponsel (jawaban orchestrator, Q8).
describe('resolveLayout (D-260)', () => {
    it.each([
        ['auth/login', AuthLayout],
        ['public/schedule', PublicLayout],
        ['patient/dashboard', PatientLayout],
        ['staff/dashboard', AppLayout],
        ['admin/users', AppLayout],
    ])('%s memakai kerangka sesuai awalan halaman', (name, layout) => {
        expect(resolveLayout(name, pageOf(['doctor']))).toBe(layout);
    });

    it('settings/* bagi akun hanya-pasien memakai kerangka pasien + pengaturan akun', () => {
        expect(resolveLayout('settings/profile', pageOf(['patient']))).toEqual([
            PatientLayout,
            SettingsLayout,
        ]);
    });

    it.each([
        [['doctor']],
        [['assistant']],
        [['admin']],
        [['superadmin']],
        [['patient', 'doctor']],
        [['patient', 'assistant']],
        [['patient', 'admin']],
        [['patient', 'superadmin']],
        [[]],
    ])('settings/* bagi peran %j memakai kerangka petugas', (roles) => {
        expect(resolveLayout('settings/security', pageOf(roles))).toEqual([
            AppLayout,
            SettingsLayout,
        ]);
    });

    it('settings/* tanpa pengguna login jatuh ke kerangka petugas (tidak melempar galat)', () => {
        expect(resolveLayout('settings/profile', pageOf(null))).toEqual([
            AppLayout,
            SettingsLayout,
        ]);
    });
});
