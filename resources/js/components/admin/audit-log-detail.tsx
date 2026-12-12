import type {
    AuditLogDetailData,
    AuditLogPropertyLabels,
} from '@/components/admin/audit-log-options';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { cn } from '@/lib/utils';

function Empty() {
    return <span className="text-muted-foreground">—</span>;
}

/**
 * Satu nilai properti apa adanya dari server (D-218, D-219 b): teks (baris baru dipertahankan), angka polos (ID tanpa pemisah
 * ribuan), boolean "Ya"/"Tidak", null/kosong "—", array = daftar, objek bersarang = daftar berlabel. Nilai ISO/tanggal tidak
 * diformat (keputusan orchestrator D-219).
 */
function Value({
    value,
    labels,
    tinted,
}: {
    value: unknown;
    labels: AuditLogPropertyLabels;
    tinted: boolean;
}) {
    if (value === null || value === undefined || value === '') {
        return <Empty />;
    }

    if (typeof value === 'boolean') {
        return <>{value ? 'Ya' : 'Tidak'}</>;
    }

    if (typeof value === 'number') {
        return <>{String(value)}</>;
    }

    if (Array.isArray(value)) {
        return value.length === 0 ? (
            <Empty />
        ) : (
            <ul className="grid gap-1">
                {value.map((item, index) => (
                    <li key={index}>
                        <Value value={item} labels={labels} tinted={tinted} />
                    </li>
                ))}
            </ul>
        );
    }

    if (typeof value === 'object') {
        return Object.keys(value).length === 0 ? (
            <Empty />
        ) : (
            <Entries values={value} labels={labels} tinted={tinted} />
        );
    }

    // Selain string, JSON hanya memuat tipe yang sudah ditangani di atas; JSON.stringify sekadar pengaman tipe.
    return (
        <span className="whitespace-pre-wrap">
            {typeof value === 'string' ? value : JSON.stringify(value)}
        </span>
    );
}

/** Daftar "label → nilai": label dari `property_labels`, kunci tanpa label tampil dengan nama mentah. */
function Entries({
    values,
    labels,
    tinted,
}: {
    values: object;
    labels: AuditLogPropertyLabels;
    tinted: boolean;
}) {
    return (
        <dl className="grid gap-2">
            {Object.entries(values).map(([key, value]) => (
                <div key={key} className="grid min-w-0 gap-0.5">
                    <dt
                        className={cn(
                            'text-sm break-words',
                            tinted
                                ? 'font-medium text-foreground'
                                : 'text-muted-foreground',
                        )}
                    >
                        {labels[key] ?? key}
                    </dt>
                    <dd className="min-w-0 text-sm break-words text-foreground">
                        <Value value={value} labels={labels} tinted={tinted} />
                    </dd>
                </div>
            ))}
        </dl>
    );
}

/** Blok "Sebelum"/"Sesudah": latar token status + label teks (domains/06-clinical-records/ui.md §2.5 change-requests, token `--danger-soft`/`--success-soft`). */
function ValueBlock({
    testId,
    label,
    tone,
    values,
    labels,
}: {
    testId: string;
    label: 'Sebelum' | 'Sesudah';
    tone: 'danger' | 'success';
    values: object;
    labels: AuditLogPropertyLabels;
}) {
    return (
        <div
            data-test={testId}
            className={cn(
                'grid min-w-0 content-start gap-2 rounded-lg p-3',
                tone === 'danger' ? 'bg-danger-soft' : 'bg-success-soft',
            )}
        >
            <span
                className={cn(
                    'text-xs font-medium',
                    tone === 'danger'
                        ? 'text-danger-foreground'
                        : 'text-success-foreground',
                )}
            >
                {label}
            </span>
            <Entries values={values} labels={labels} tinted />
        </div>
    );
}

/**
 * Isi sheet detail audit log (domains/10-reports-audit/ui.md §2.2, kontrak D-218, D-219 b): "Keterangan" (`info`), blok "Sebelum"/"Sesudah"
 * bertumpuk bila log non-klinis, dan untuk `restricted=true` catatan tetap "Isi klinis tetap butuh izin eksplisit." beserta
 * "Bagian yang berubah" (nama field saja). Server sudah menyaring; komponen hanya merender yang dikirim, dan `before`/`after`
 * tidak pernah dirender untuk log `restricted`.
 */
export function AuditLogDetail({
    detail,
    propertyLabels,
}: {
    detail: AuditLogDetailData;
    propertyLabels: AuditLogPropertyLabels;
}) {
    const info = Object.entries(detail.info);
    const before = detail.restricted ? null : detail.before;
    const after = detail.restricted ? null : detail.after;
    const changedFields = detail.restricted
        ? (detail.changed_fields ?? [])
        : [];

    return (
        <div data-test="audit-log-detail" className="grid gap-6">
            {detail.restricted && (
                <Alert data-test="audit-log-restricted-note">
                    <AlertDescription>
                        Isi klinis tetap butuh izin eksplisit. Halaman ini hanya
                        menampilkan siapa, kapan, dan apa yang dilakukan.
                    </AlertDescription>
                </Alert>
            )}

            {info.length > 0 && (
                <section data-test="audit-log-info" className="grid gap-3">
                    <h3 className="text-base font-semibold">Keterangan</h3>
                    <Entries
                        values={detail.info}
                        labels={propertyLabels}
                        tinted={false}
                    />
                </section>
            )}

            {before !== null && (
                <ValueBlock
                    testId="audit-log-before"
                    label="Sebelum"
                    tone="danger"
                    values={before}
                    labels={propertyLabels}
                />
            )}
            {after !== null && (
                <ValueBlock
                    testId="audit-log-after"
                    label="Sesudah"
                    tone="success"
                    values={after}
                    labels={propertyLabels}
                />
            )}

            {changedFields.length > 0 && (
                <section
                    data-test="audit-log-changed-fields"
                    className="grid gap-3"
                >
                    <h3 className="text-base font-semibold">
                        Bagian yang berubah
                    </h3>
                    <ul className="grid gap-1 text-sm">
                        {changedFields.map((field) => (
                            <li key={field} className="break-words">
                                {propertyLabels[field] ?? field}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {!detail.restricted &&
                info.length === 0 &&
                before === null &&
                after === null && (
                    <p className="text-sm text-muted-foreground">
                        Tidak ada rincian tambahan.
                    </p>
                )}
        </div>
    );
}
