import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { update } from '@/actions/App/Http/Controllers/Admin/AuditRetentionController';
import { AuditRetentionShortenDialog } from '@/components/admin/audit-retention-shorten-dialog';
import type { ShortenTarget } from '@/components/admin/audit-retention-shorten-dialog';
import { SettingsSection } from '@/components/admin/settings-section';
import { CONTROL_SIZE, focusTrigger } from '@/components/form-sheet';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { cn } from '@/lib/utils';

/** Masa simpan: jumlah tahun atau `forever` (Selamanya). */
type Retention = number | 'forever';

/**
 * Satu baris prop `auditRetention` (kontrak PK-16a, domains/11-admin-settings/backend.md §5). Kelompok terkunci selalu Selamanya;
 * `estimates` adalah objek per tahun (kunci teks) berisi perkiraan catatan yang jadi terhapus, hanya untuk pilihan yang lebih pendek
 * dari nilai sekarang (semua pilihan tahun bila Selamanya), `{}` bila tidak ada.
 */
export type AuditRetentionRow =
    | {
          log_name: string;
          label: string;
          locked: true;
          retention: 'forever';
      }
    | {
          log_name: string;
          label: string;
          locked: false;
          retention: Retention;
          estimates: Record<string, number>;
      };

/** Enam pilihan tetap (D-605), urut dari terpendek. */
const OPTIONS: readonly Retention[] = [1, 2, 3, 5, 10, 'forever'];

const optionLabel = (option: Retention) =>
    option === 'forever' ? 'Selamanya' : `${option} tahun`;

/** Panjang masa simpan sebagai angka pembanding; Selamanya yang terpanjang. */
const length = (retention: Retention) =>
    retention === 'forever' ? Number.POSITIVE_INFINITY : retention;

/**
 * Kontrak `estimates` diperiksa saat render: tiap pilihan yang lebih pendek dari nilai sekarang wajib punya kunci. Kunci yang hilang
 * adalah galat kontrak backend, jadi dilempar (kegagalan keras); tidak ditebak 0 dan tidak diganti teks tanpa angka.
 */
function assertEstimates(row: AuditRetentionRow) {
    if (row.locked) {
        return;
    }

    for (const option of OPTIONS) {
        if (
            length(option) < length(row.retention) &&
            !(String(option) in row.estimates)
        ) {
            throw new Error(
                `Kontrak auditRetention: estimates untuk "${row.log_name}" tidak memuat pilihan ${option} tahun.`,
            );
        }
    }
}

/**
 * Seksi "Masa simpan catatan aktivitas" di `admin/settings` (domains/11-admin-settings/ui.md §2.A, §4.A, D-605): satu baris per kelompok
 * menurut urutan prop. Kelompok terkunci menampilkan "Selamanya" + badge "Terkunci"; lainnya Select enam pilihan. Memperpanjang
 * langsung terkirim; memperpendek (termasuk dari Selamanya) membuka dialog konfirmasi dan baru terkirim dengan `confirm_shorten`.
 * Menyimpan tidak menghapus apa pun; penghapusan hanya di pembersihan harian pukul 03.00. Toast dari flash server, tanpa toast klien.
 */
export function AuditRetentionSection({ rows }: { rows: AuditRetentionRow[] }) {
    rows.forEach(assertEstimates);

    const [processing, setProcessing] = useState(false);
    const [rowError, setRowError] = useState<{
        logName: string;
        message: string;
    } | null>(null);
    const [dialog, setDialog] = useState<{
        target: ShortenTarget | null;
        open: boolean;
        error?: string;
    }>({ target: null, open: false });
    // Select nonaktif saat permintaan berjalan; setelah selesai, fokus dikembalikan ke Select yang baru diubah (bukan jatuh ke body).
    const refocus = useRef<string | null>(null);
    // Memilih pilihan yang lebih pendek membuka dialog: Select tidak boleh merebut fokus kembali ke pemicunya (fokus awal dialog di "Kembali").
    const opensDialog = useRef(false);

    useEffect(() => {
        if (!processing && refocus.current !== null) {
            document
                .querySelector<HTMLElement>(
                    `[data-test="audit-retention-select-${refocus.current}"]`,
                )
                ?.focus();
            refocus.current = null;
        }
    }, [processing]);

    function send(
        payload: Record<string, string | number | boolean>,
        onError: (message: string) => void,
        onSuccess?: () => void,
    ) {
        router.patch(update.url(), payload, {
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
                setRowError(null);
                setDialog((current) => ({ ...current, error: undefined }));
            },
            onSuccess,
            onError: (errors) => onError(Object.values(errors)[0]),
            onFinish: () => setProcessing(false),
        });
    }

    function change(row: AuditRetentionRow & { locked: false }, next: string) {
        const retention: Retention =
            next === 'forever' ? 'forever' : Number(next);

        if (retention === row.retention) {
            return;
        }

        if (length(retention) > length(row.retention)) {
            refocus.current = row.log_name;
            send({ log_name: row.log_name, retention }, (message) =>
                setRowError({ logName: row.log_name, message }),
            );

            return;
        }

        opensDialog.current = true;
        setDialog({
            target: {
                logName: row.log_name,
                label: row.label,
                retention: Number(retention),
                estimate: row.estimates[String(retention)],
            },
            open: true,
        });
    }

    function confirm() {
        const target = dialog.target;
        if (target === null) {
            return;
        }

        send(
            {
                log_name: target.logName,
                retention: target.retention,
                confirm_shorten: true,
            },
            (message) =>
                setDialog((current) => ({ ...current, error: message })),
            () => setDialog((current) => ({ ...current, open: false })),
        );
    }

    return (
        <SettingsSection
            id="audit-retention"
            title="Masa simpan catatan aktivitas"
            description="Catatan aktivitas yang lebih lama dari masa simpannya dihapus setiap hari pukul 03.00. Empat kelompok disimpan selamanya dan tidak dapat diubah."
        >
            <ul className="divide-y divide-rule">
                {rows.map((row) => {
                    const error =
                        rowError?.logName === row.log_name
                            ? rowError.message
                            : undefined;
                    const errorId = `audit-retention-${row.log_name}-error`;

                    return (
                        <li
                            key={row.log_name}
                            data-test={`audit-retention-row-${row.log_name}`}
                            className="grid gap-2 py-3 first:pt-0 last:pb-0"
                        >
                            <div className="flex flex-col gap-2 md:flex-row md:items-center md:justify-between md:gap-4">
                                <span
                                    data-test={`audit-retention-label-${row.log_name}`}
                                    className="text-sm font-medium"
                                >
                                    {row.label}
                                </span>
                                <div
                                    data-test={`audit-retention-control-${row.log_name}`}
                                    className="md:w-48"
                                >
                                    {row.locked ? (
                                        <div className="flex min-h-11 items-center gap-2 md:min-h-10">
                                            <span className="text-sm">
                                                Selamanya
                                            </span>
                                            <Badge tone="neutral">
                                                Terkunci
                                            </Badge>
                                        </div>
                                    ) : (
                                        <Select
                                            value={String(row.retention)}
                                            disabled={processing}
                                            onValueChange={(next) =>
                                                change(row, next)
                                            }
                                        >
                                            <SelectTrigger
                                                data-test={`audit-retention-select-${row.log_name}`}
                                                aria-label={`Masa simpan ${row.label}`}
                                                aria-invalid={
                                                    error ? true : undefined
                                                }
                                                aria-describedby={
                                                    error ? errorId : undefined
                                                }
                                                className={cn(
                                                    CONTROL_SIZE,
                                                    'w-full bg-card tabular-nums',
                                                )}
                                            >
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent
                                                onCloseAutoFocus={(event) => {
                                                    if (opensDialog.current) {
                                                        event.preventDefault();
                                                        opensDialog.current = false;
                                                    }
                                                }}
                                            >
                                                {OPTIONS.map((option) => (
                                                    <SelectItem
                                                        key={option}
                                                        value={String(option)}
                                                        className="min-h-11 tabular-nums md:min-h-10"
                                                    >
                                                        {optionLabel(option)}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    )}
                                </div>
                            </div>
                            <InputError id={errorId} message={error} />
                        </li>
                    );
                })}
            </ul>

            <AuditRetentionShortenDialog
                target={dialog.target}
                open={dialog.open}
                processing={processing}
                error={dialog.error}
                onConfirm={confirm}
                onOpenChange={(open) =>
                    setDialog((current) => ({
                        ...current,
                        open,
                        error: open ? current.error : undefined,
                    }))
                }
                onCloseAutoFocus={(event) =>
                    focusTrigger(
                        event,
                        `audit-retention-select-${dialog.target?.logName}`,
                    )
                }
            />
        </SettingsSection>
    );
}
