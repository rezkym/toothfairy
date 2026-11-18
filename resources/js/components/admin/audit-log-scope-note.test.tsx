import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it } from 'vite-plus/test';
import { AuditLogScopeNote } from '@/components/admin/audit-log-scope-note';

afterEach(cleanup);

/**
 * MT-T10.4-04 (Admin cabang, D-244 butir 5) dan MT-T11.8-02 (dokter/asisten, D-250 butir 3): kalimat lingkup dipilih dari prop
 * `scope` + `practice_roles` server; `all` tidak menampilkan apa pun. Kalimat Admin cabang tidak berubah.
 */
describe('AuditLogScopeNote', () => {
    it.each([
        [
            'Admin cabang (branches)',
            'branches',
            [],
            'Menampilkan catatan yang berkaitan dengan cabang Anda.',
        ],
        [
            'dokter (practice, doctor)',
            'practice',
            ['doctor'],
            'Menampilkan riwayat perubahan praktik Anda, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis.',
        ],
        [
            'asisten (practice, assistant)',
            'practice',
            ['assistant'],
            'Menampilkan riwayat perubahan praktik dokter yang Anda bantu.',
        ],
        [
            'dokter + asisten (practice)',
            'practice',
            ['doctor', 'assistant'],
            'Menampilkan riwayat perubahan praktik Anda dan praktik dokter yang Anda bantu, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis.',
        ],
        [
            'Admin + dokter (branches_practice)',
            'branches_practice',
            ['doctor'],
            'Menampilkan catatan yang berkaitan dengan cabang Anda dan riwayat perubahan praktik Anda, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis.',
        ],
        [
            'Admin + asisten (branches_practice)',
            'branches_practice',
            ['assistant'],
            'Menampilkan catatan yang berkaitan dengan cabang Anda dan riwayat perubahan praktik dokter yang Anda bantu.',
        ],
        [
            'Admin + dokter + asisten (branches_practice)',
            'branches_practice',
            ['doctor', 'assistant'],
            'Menampilkan catatan yang berkaitan dengan cabang Anda, riwayat perubahan praktik Anda, dan praktik dokter yang Anda bantu, termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis.',
        ],
    ] as const)('%s: kalimat lingkup persis', (_label, scope, roles, text) => {
        render(
            <AuditLogScopeNote
                scope={scope}
                practiceRoles={[...roles]}
                canViewMedicalLogs={(roles as readonly string[]).includes(
                    'doctor',
                )}
            />,
        );

        expect(screen.getByText(text)).not.toBeNull();
        expect(
            document.querySelector('[data-test="audit-log-scope-note"]'),
        ).not.toBeNull();
    });

    it('all (Superadmin dan pemegang tanpa role): tidak menampilkan apa pun', () => {
        const { container } = render(
            <AuditLogScopeNote
                scope="all"
                practiceRoles={[]}
                canViewMedicalLogs
            />,
        );

        expect(container.childElementCount).toBe(0);
    });

    it.each([
        [
            'dokter tanpa profil (practice)',
            'practice',
            ['doctor'],
            'Menampilkan riwayat perubahan praktik Anda.',
        ],
        [
            'dokter tanpa profil + asisten',
            'practice',
            ['doctor', 'assistant'],
            'Menampilkan riwayat perubahan praktik Anda dan praktik dokter yang Anda bantu.',
        ],
        [
            'Admin + dokter tanpa profil',
            'branches_practice',
            ['doctor'],
            'Menampilkan catatan yang berkaitan dengan cabang Anda dan riwayat perubahan praktik Anda.',
        ],
        [
            'Admin + dokter tanpa profil + asisten',
            'branches_practice',
            ['doctor', 'assistant'],
            'Menampilkan catatan yang berkaitan dengan cabang Anda, riwayat perubahan praktik Anda, dan praktik dokter yang Anda bantu.',
        ],
    ] as const)(
        '%s: tanpa can_view_medical_logs, kalimat tidak menjanjikan akses rekam medis',
        (_label, scope, roles, text) => {
            render(
                <AuditLogScopeNote
                    scope={scope}
                    practiceRoles={[...roles]}
                    canViewMedicalLogs={false}
                />,
            );

            expect(screen.getByText(text)).not.toBeNull();
        },
    );
});
