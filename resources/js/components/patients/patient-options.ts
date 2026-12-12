/** Bentuk `StaffPatientListResource` (domains/01-auth-account/backend.md §5, D-132): identitas saja + `can_view_detail`. */
export type StaffPatientListItem = {
    id: number;
    name: string;
    medical_record_number: string;
    phone: string | null;
    account_user_id: number | null;
    relationship_to_account: string | null;
    relationship_label: string | null;
    account_name: string | null;
    account_phone: string | null;
    can_view_detail: boolean;
    /** Kunjungan terakhir dalam scope baca klinis petugas (D-255); tidak dikirim bila tanpa hak klinis, `null` bila tidak ada. */
    last_visit?: { started_at: string; timezone: string } | null;
};

/** Bentuk `StaffPatientResource` (D-132); `birth_date` = `Y-m-d` tanpa zona, nilai kosong `null`. */
export type StaffPatient = Omit<
    StaffPatientListItem,
    'can_view_detail' | 'last_visit'
> & {
    nik: string | null;
    birth_date: string | null;
    gender: string | null;
    gender_label: string | null;
    address: string | null;
};

/** "{nama akun} ({hubungan})" atau "Tanpa akun" (D-133 butir 6/10), sama di tabel dan kartu "Akun keluarga". */
export function accountText(
    patient: StaffPatientListItem | StaffPatient,
): string {
    if (patient.account_name === null) {
        return 'Tanpa akun';
    }

    return patient.relationship_label
        ? `${patient.account_name} (${patient.relationship_label})`
        : patient.account_name;
}

/**
 * Kalimat "{awalan} {nama}." dengan satu titik penutup: nama yang sudah berakhir titik (gelar, "S.E.") tidak ditambah titik lagi
 * (design/05-ux-writing.md §5, D-392 S3).
 */
export function sentenceEndingWithName(
    beforeName: string,
    name: string,
): string {
    return `${beforeName} ${name}${name.endsWith('.') ? '' : '.'}`;
}
