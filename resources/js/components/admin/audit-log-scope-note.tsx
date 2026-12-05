export type AuditLogScope =
    | 'all'
    | 'branches'
    | 'practice'
    | 'branches_practice';
export type AuditPracticeRole = 'doctor' | 'assistant';

type Props = {
    scope: AuditLogScope;
    practiceRoles: AuditPracticeRole[];
    /** Bagian "akses rekam medis" hanya bila server benar-benar menyertakan catatan medis (dokter berprofil, D-250 butir 2). */
    canViewMedicalLogs: boolean;
};

const BRANCH = 'catatan yang berkaitan dengan cabang Anda';
const MEDICAL =
    ', termasuk akses rekam medis pasien yang Anda tangani tanpa isi klinis';

/** Bagian praktik dari kalimat: praktik sendiri (dokter) dan/atau praktik dokter yang dibantu (asisten). */
function practicePart(roles: AuditPracticeRole[], withBranch: boolean): string {
    const doctor = roles.includes('doctor');
    const assistant = roles.includes('assistant');

    if (doctor && assistant) {
        return withBranch
            ? `${BRANCH}, riwayat perubahan praktik Anda, dan praktik dokter yang Anda bantu`
            : 'riwayat perubahan praktik Anda dan praktik dokter yang Anda bantu';
    }

    const own = doctor
        ? 'riwayat perubahan praktik Anda'
        : 'riwayat perubahan praktik dokter yang Anda bantu';

    return withBranch ? `${BRANCH} dan ${own}` : own;
}

/**
 * Kalimat lingkup halaman audit log (MT-T10.4-04 Admin cabang, MT-T11.8-02 dokter/asisten; D-244 butir 5, D-250 butir 3): dipilih dari
 * prop `scope` + `practice_roles` + `can_view_medical_logs` server; `all` tidak menampilkan apa pun. Teks bantu muted, tanpa kontrol.
 * Janji "akses rekam medis" hanya tampil bila catatan medis memang dikirim server (dokter tanpa profil tidak mendapatnya).
 */
export function AuditLogScopeNote({
    scope,
    practiceRoles,
    canViewMedicalLogs,
}: Props) {
    let text: string | null = null;

    if (scope === 'branches') {
        text = `Menampilkan ${BRANCH}.`;
    } else if (
        (scope === 'practice' || scope === 'branches_practice') &&
        practiceRoles.length > 0
    ) {
        const medical =
            canViewMedicalLogs && practiceRoles.includes('doctor')
                ? MEDICAL
                : '';
        text = `Menampilkan ${practicePart(practiceRoles, scope === 'branches_practice')}${medical}.`;
    }

    if (text === null) {
        return null;
    }

    return (
        <p
            data-test="audit-log-scope-note"
            className="text-sm text-muted-foreground"
        >
            {text}
        </p>
    );
}
