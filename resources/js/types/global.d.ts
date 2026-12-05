import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            /** Zona klinik dari `config('clinic.timezone')` [D-73]. */
            clinicTimezone: string;
            /** Jumlah PendingApproval dalam scope; 0 tanpa `appointments.manage` [D-121]. */
            pendingApprovalsCount: number;
            /** Jumlah permintaan delegasi Pending milik profil dokter; 0 untuk lainnya [D-173]. */
            pendingDelegationRequestsCount: number;
            /** Jumlah permintaan perubahan medis Pending pada kunjungan dokter; 0 untuk lainnya [D-176]. */
            pendingMedicalChangeRequestsCount: number;
            [key: string]: unknown;
        };
    }
}
