/** Item `files` tab Lampiran (domains/06-clinical-records/backend.md §5, D-185, D-186); waktu ISO-8601 UTC. */
export type StaffMedicalFile = {
    id: number;
    name: string;
    size: number;
    mime_type: string;
    created_at: string;
    uploaded_by_name: string | null;
    visible_to_patient: boolean;
    download_url: string;
};

/** Item `files` di `staff/patients/show`: bentuk yang sama + info kunjungan (D-186 a). */
export type StaffPatientMedicalFile = StaffMedicalFile & {
    visit_id: number;
    visit_started_at: string;
    doctor_name: string;
};

const FILE_TYPE_LABELS: Record<string, string> = {
    'application/pdf': 'PDF',
    'image/jpeg': 'JPEG',
    'image/png': 'PNG',
};

/** Jenis file untuk deskripsi baris (D-187 d) dari MIME yang diterima server (D-184 b). */
export function fileTypeLabel(mimeType: string): string {
    return FILE_TYPE_LABELS[mimeType] ?? mimeType;
}

/** Tipe yang diterima input unggah (FILE-01, D-184 b). */
export const ACCEPTED_FILE_TYPES = '.jpg,.jpeg,.png,.pdf';

/** Teks batas unggah dari PRD FILE-01 (D-187 a); server tetap penentu batas (`clinic.medical_file_max_kilobytes`). */
export const UPLOAD_HELP =
    'JPG, JPEG, PNG, atau PDF. Maksimal 10 MB per file. Bisa memilih beberapa file sekaligus.';
