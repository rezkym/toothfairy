export type User = {
    id: number;
    name: string;
    avatar?: string;
    /** Nama role glossary §3 (D-73); untuk visibilitas menu, server tetap memeriksa Policy. */
    roles: string[];
    /** Izin efektif (langsung + role, tanpa duplikasi) [D-73]. */
    permissions: string[];
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User;
};
