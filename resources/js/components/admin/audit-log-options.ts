import { index } from '@/routes/admin/audit-log';

/**
 * `detail` satu baris audit log (03-system-design §2.2 kontrak D-218): `restricted=true` = isi sengaja tidak dikirim (log klinis/
 * pribadi atau tak dikenal), `before`/`after` selalu null untuk log itu; `info` kosong dikirim `[]`, bukan objek.
 */
export type AuditLogDetailData = {
    restricted: boolean;
    info: Record<string, unknown> | unknown[];
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
    changed_fields: string[] | null;
};

/** Bentuk AuditLogResource: satu baris `admin/audit-log` (D-218). */
export type AuditLogEntry = {
    id: number;
    created_at: string;
    log_name: string;
    log_label: string;
    description: string;
    action_label: string;
    causer: { id: number; name: string } | null;
    subject: { type_label: string; id: number } | null;
    detail: AuditLogDetailData;
};

/** `filters` (D-218): nilai query yang sedang berlaku; null bila kosong. */
export type AuditLogFilterValues = {
    log_name: string | null;
    causer: string | null;
    date_from: string | null;
    date_to: string | null;
};

/** `pagination` (D-218): 20 per halaman; kosong → `last_page` 1, `from`/`to` null. */
export type AuditLogPaginationMeta = {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

/** `options.log_names` (D-218): 13 jenis log, label dari server. */
export type AuditLogOption = { value: string; label: string };

/** `property_labels` (D-218): kamus label properti; kunci tanpa label tampil apa adanya. */
export type AuditLogPropertyLabels = Record<string, string>;

/**
 * URL daftar dengan parameter yang terisi saja (D-218, D-219 a): kata kunci kosong dan halaman 1 dibuang; rentang tanggal hanya
 * dikirim sebagai PASANGAN (server mewajibkan keduanya). Filter selalu kembali ke halaman 1; hanya paginasi yang mengirim `page`.
 */
export function auditLogUrl(filters: AuditLogFilterValues, page = 1): string {
    const query: Record<string, string | number> = {};
    const causer = filters.causer?.trim();

    if (filters.log_name) {
        query.log_name = filters.log_name;
    }

    if (causer) {
        query.causer = causer;
    }

    if (filters.date_from && filters.date_to) {
        query.date_from = filters.date_from;
        query.date_to = filters.date_to;
    }

    if (page > 1) {
        query.page = page;
    }

    return index.url({ query });
}

/** Ada filter aktif (menentukan kalimat kosong: "tidak cocok" vs "belum ada catatan"). */
export function auditLogHasFilters(filters: AuditLogFilterValues): boolean {
    return (
        filters.log_name !== null ||
        filters.causer !== null ||
        filters.date_from !== null ||
        filters.date_to !== null
    );
}
