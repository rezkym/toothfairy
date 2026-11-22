import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { AuditLogScopeNote } from '@/components/admin/audit-log-scope-note';
import type {
    AuditLogScope,
    AuditPracticeRole,
} from '@/components/admin/audit-log-scope-note';
import { AuditLogFilters } from '@/components/admin/audit-log-filters';
import { auditLogHasFilters } from '@/components/admin/audit-log-options';
import type {
    AuditLogEntry,
    AuditLogFilterValues,
    AuditLogOption,
    AuditLogPropertyLabels,
} from '@/components/admin/audit-log-options';
import { AuditLogSheet } from '@/components/admin/audit-log-sheet';
import { AuditLogTable } from '@/components/admin/audit-log-table';
import { focusTrigger } from '@/components/form-sheet';
import { Pagination } from '@/components/ui/pagination';
import type {
    PaginationLinks,
    PaginationMeta,
} from '@/components/ui/pagination';
import { index } from '@/routes/admin/audit-log';

/** Props `admin/audit-log` (03-system-design §2.2, kontrak D-218): hanya baris halaman ini, 20 per halaman. */
type Props = {
    logs: AuditLogEntry[];
    filters: AuditLogFilterValues;
    pagination: PaginationMeta;
    links: PaginationLinks;
    options: { log_names: AuditLogOption[] };
    /** Lingkup pemirsa (D-244 butir 5, D-250): semua, cabang Admin, praktik dokter/asisten, atau gabungannya. */
    scope: AuditLogScope;
    practice_roles: AuditPracticeRole[];
    /** True bila catatan `medical-*` ikut dikirim (Superadmin, atau dokter berprofil). */
    can_view_medical_logs: boolean;
    property_labels: AuditLogPropertyLabels;
};

/**
 * `admin/audit-log` (design/06 §5, OPS-05, NFR-15; teks D-219): h1 (tanpa tombol utama) → bar filter (jenis log, pengguna, rentang
 * tanggal) → total "{n} catatan" → tabel/daftar (waktu, pengguna, aksi, objek) → paginasi 20 per halaman. "Detail" per baris
 * membuka sheet read-only berisi keterangan dan sebelum/sesudah; log klinis/pribadi hanya menampilkan catatan pembatasan dan nama
 * field berubah (server sudah menyaring, D-218). Fokus kembali ke tombol "Detail" baris itu saat sheet tutup (D-114).
 */
export default function AuditLog({
    logs,
    filters,
    pagination,
    links,
    options,
    scope,
    practice_roles: practiceRoles,
    can_view_medical_logs: canViewMedicalLogs,
    property_labels: propertyLabels,
}: Props) {
    const { props } = usePage();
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

                <AuditLogFilters
                    filters={filters}
                    logNames={options.log_names}
                    errors={props.errors}
                />

                <section className="space-y-3">
                    <p
                        data-test="audit-log-count"
                        className="text-sm text-muted-foreground tabular-nums"
                    >
                        {pagination.total} catatan
                    </p>

                    {logs.length === 0 ? (
                        <p
                            data-test="audit-log-empty"
                            className="text-muted-foreground"
                        >
                            {auditLogHasFilters(filters)
                                ? 'Tidak ada catatan yang cocok. Periksa filter atau pilih Semua jenis log.'
                                : 'Belum ada catatan audit.'}
                        </p>
                    ) : (
                        <AuditLogTable
                            logs={logs}
                            onOpen={(log) => {
                                setSelected(log);
                                setOpen(true);
                            }}
                        />
                    )}

                    <Pagination
                        data-test="audit-log-pagination"
                        label="Halaman daftar catatan audit"
                        meta={pagination}
                        links={links}
                    />
                </section>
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
