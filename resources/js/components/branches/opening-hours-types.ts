/** Bentuk JSON `GET admin/branches/{branch}/opening-hours` (domains/02-access-organization/backend.md §1.4, D-619): jam lokal cabang `HH:MM`. */
export type OpeningHoursDay = {
    /** Hari ISO 1–7 (Senin–Minggu). */
    day_of_week: number;
    is_open: boolean;
    opens_at: string | null;
    closes_at: string | null;
};

export type OpeningException = {
    id: number;
    /** Tanggal kalender lokal cabang `Y-m-d`. */
    date: string;
    is_closed: boolean;
    opens_at: string | null;
    closes_at: string | null;
    reason: string | null;
    /** Tanggalnya sudah lewat menurut zona cabang: tidak dapat diubah atau dihapus (D-622). */
    is_past: boolean;
};

export type OpeningHoursData = {
    timezone: string;
    /** Minimal satu baris jam buka mingguan; false = "Jam buka belum diatur." */
    configured: boolean;
    days: OpeningHoursDay[];
    exceptions: OpeningException[];
};

/** Cabang yang dirujuk sheet dan dialog jam buka. */
export type OpeningBranch = { id: number; name: string };
