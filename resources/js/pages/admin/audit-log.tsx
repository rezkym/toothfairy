import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AuditLogScopeNote } from '@/components/admin/audit-log-scope-note';
import type {
    AuditLogScope,
    AuditPracticeRole,
} from '@/components/admin/audit-log-scope-note';
import {
    AUDIT_LOG_FILTER_KEYS,
    AUDIT_LOG_SEARCH_KEY,
    AuditLogFilters,
} from '@/components/admin/audit-log-filters';
import { auditLogHasFilters } from '@/components/admin/audit-log-options';
import type {
    AuditLogEntry,
    AuditLogFilterValues,
    AuditLogOption,
    AuditLogPropertyLabels,
} from '@/components/admin/audit-log-options';
import { AuditLogSheet } from '@/components/admin/audit-log-sheet';
import { AuditLogTable } from '@/components/admin/audit-log-table';
import {
    DEFAULT_QUERY_KEYS,
    parseQuery,
    readSort,
} from '@/components/data-table/data-table-query';
import { DataTableToolbar } from '@/components/data-table/data-table-toolbar';
import { focusTrigger } from '@/components/form-sheet';
import type { Paginated } from '@/components/paginated';
import { index } from '@/routes/admin/audit-log';

/** Props `admin/audit-log` (domains/10-reports-audit/backend.md §5.3, kontrak D-218): hanya baris halaman ini (`per_page`, bawaan 10). */
type Props = {
    logs: Paginated<AuditLogEntry>;
    filters: AuditLogFilterValues;
    options: { log_names: AuditLogOption[] };
    /** Lingkup pemirsa (D-244 butir 5, D-250): semua, cabang Admin, praktik dokter/asisten, atau gabungannya. */
    scope: AuditLogScope;
    practice_roles: AuditPracticeRole[];
    /** True bila catatan `medical-*` ikut dikirim (Superadmin, atau dokter berprofil). */
    can_view_medical_logs: boolean;
    property_labels: AuditLogPropertyLabels;
};

/**
 * `admin/audit-log` (domains/10-reports-audit/ui.md §2.2, OPS-05, NFR-15; teks D-219): h1 (tanpa tombol utama) → bar atas (kolom Pengguna, jenis log, rentang
 * tanggal, Reset; semuanya berlaku otomatis) → Data Table (waktu, pengguna, aksi, objek; urut Waktu dan Pengguna) → baris bawah paginasi ("1–10 dari N", "Baris per halaman", "Halaman x dari y", « ‹ › »). "Detail" per baris
 * membuka sheet read-only berisi keterangan dan sebelum/sesudah; log klinis/pribadi hanya menampilkan catatan pembatasan dan nama
 * field berubah (server sudah menyaring, D-218). Fokus kembali ke tombol "Detail" baris itu saat sheet tutup (D-114).
 */
export default function AuditLog({
    logs,
    filters,
    options,
    scope,
    practice_roles: practiceRoles,
    can_view_medical_logs: canViewMedicalLogs,
    property_labels: propertyLabels,
}: Props) {
    const { props, url } = usePage();
    const query = parseQuery(url);
    const sort = readSort(query, DEFAULT_QUERY_KEYS);
    // Baris yang sheet-nya terbuka; tetap tersimpan saat menutup agar fokus kembali ke tombol barisnya.
    const [selected, setSelected] = useState<AuditLogEntry | null>(null);
    const [isOpen, setOpen] = useState(false);

    return (
        <>
            <Head title="Audit log" />

            <div className="space-y-6">
                <header>
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Audit log
                    </h1>
                    <AuditLogScopeNote
                        scope={scope}
                        practiceRoles={practiceRoles}
                        canViewMedicalLogs={canViewMedicalLogs}
                    />
                </header>

                <DataTableToolbar
                    url={index().url}
                    data-test="audit-log-filters"
                    search={{
                        id: 'audit-log-causer',
                        name: AUDIT_LOG_SEARCH_KEY,
                        label: 'Pengguna',
                        placeholder: 'Nama pengguna',
                        error: props.errors.causer,
                    }}
                    filterKeys={AUDIT_LOG_FILTER_KEYS}
                    filters={
                        <AuditLogFilters
                            filters={filters}
                            logNames={options.log_names}
                            errors={props.errors}
                            sort={sort}
                            perPage={query[DEFAULT_QUERY_KEYS.perPage] ?? null}
                        />
                    }
                >
                    <section className="space-y-3">
                        <AuditLogTable
                            logs={logs}
                            onOpen={(log) => {
                                setSelected(log);
                                setOpen(true);
                            }}
                            emptyState={
                                <p data-test="audit-log-empty">
                                    {auditLogHasFilters(filters)
                                        ? 'Tidak ada catatan yang cocok. Periksa filter atau pilih Semua jenis log.'
                                        : 'Belum ada catatan audit.'}
                                </p>
                            }
                        />
                    </section>
                </DataTableToolbar>
            </div>

            <AuditLogSheet
                log={selected}
                propertyLabels={propertyLabels}
                timezone={props.clinicTimezone}
                open={isOpen}
                onOpenChange={setOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, `audit-log-${selected?.id}-detail`)
                }
            />
        </>
    );
}

AuditLog.layout = {
    breadcrumbs: [
        {
            title: 'Audit log',
            href: index(),
        },
    ],
};
