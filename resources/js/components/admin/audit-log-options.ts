import {
    DEFAULT_QUERY_KEYS,
    sortQuery,
} from '@/components/data-table/data-table-query';
import type { ActiveSort } from '@/components/data-table/data-table-query';
import { formatDateTime } from '@/lib/format-date';
import { index } from '@/routes/admin/audit-log';

/**
 * `detail` satu baris audit log (domains/10-reports-audit/backend.md §5.3, kontrak D-218): `restricted=true` = isi sengaja tidak dikirim (log klinis/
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

/** `options.log_names` (D-218): 13 jenis log, label dari server. */
export type AuditLogOption = { value: string; label: string };

/** `property_labels` (D-218): kamus label properti; kunci tanpa label tampil apa adanya. */
export type AuditLogPropertyLabels = Record<string, string>;

/**
 * URL daftar dengan parameter yang terisi saja (D-218, D-219 a): kata kunci kosong dibuang; rentang tanggal hanya dikirim
 * sebagai PASANGAN (server mewajibkan keduanya). Mengganti filter selalu kembali ke halaman 1 dan mempertahankan urutan kolom
 * (D-265) serta jumlah baris per halaman (`perPage`, bila dipilih) yang berlaku.
 */
export function auditLogUrl(
    filters: AuditLogFilterValues,
    sort: ActiveSort | null = null,
    perPage: string | null = null,
): string {
    const query: Record<string, string> = {};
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

    if (perPage !== null) {
        query[DEFAULT_QUERY_KEYS.perPage] = perPage;
    }

    return index.url({ query: sortQuery(query, DEFAULT_QUERY_KEYS, sort) });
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

/** Nama satu catatan untuk pembaca layar: "{aksi}, {waktu zona klinik}" (tombol Detail dan kotak pilih baris). */
export function auditLogLabel(log: AuditLogEntry, timezone: string): string {
    return `${log.action_label}, ${formatDateTime(log.created_at, timezone)}`;
}
