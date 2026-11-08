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
            [key: string]: unknown;
        };
    }
}
