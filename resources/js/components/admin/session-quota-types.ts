/** Satu baris tabel "Kuota per cabang" (domains/11-admin-settings/backend.md §5, D-624); `updated_*` null = belum pernah diubah lewat aplikasi. */
export type SessionQuotaRow = {
    branch_id: number;
    branch_name: string;
    timezone: string;
    initial_capacity: number;
    max_capacity: number;
    updated_by_name: string | null;
    updated_at: string | null;
};

/** Pasangan kuota; bawaan `config/clinic.php` dikirim sebagai `quotaDefaults`. */
export type SessionQuotaValues = {
    initial_capacity: number;
    max_capacity: number;
};

/** Sasaran dialog kuota: satu baris cabang ("Ubah kuota {cabang}") atau `{ all: bawaan }` ("Terapkan kuota ke semua cabang"). */
export type SessionQuotaTarget = SessionQuotaRow | { all: SessionQuotaValues };
