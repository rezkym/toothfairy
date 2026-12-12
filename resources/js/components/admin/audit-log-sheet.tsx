import type { ReactNode } from 'react';
import { AuditLogDetail } from '@/components/admin/audit-log-detail';
import type {
    AuditLogEntry,
    AuditLogPropertyLabels,
} from '@/components/admin/audit-log-options';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useIsPhone } from '@/hooks/use-is-phone';
import { formatDateTimeWithZone } from '@/lib/format-date';

/** Baris label–nilai: label abu kiri, nilai kanan (pola `ChangeRequestSheet`). */
function Field({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex items-start justify-between gap-4 border-b border-rule py-2 text-sm">
            <dt className="shrink-0 text-muted-foreground">{label}</dt>
            <dd className="min-w-0 text-right break-words">{children}</dd>
        </div>
    );
}

/**
 * Sheet detail audit log (design/04-components/05-overlays-feedback.md §2, D-219 b), read-only tanpa footer/tombol aksi: judul = `action_label`, deskripsi =
 * `log_label`; baris Waktu (zona klinik + singkatan), Pengguna, Objek; lalu isi `AuditLogDetail`. Kanan 440px, ponsel penuh
 * layar dari bawah. Dibuka lewat state halaman, jadi fokus dikembalikan manual (`onCloseAutoFocus`, D-114).
 */
export function AuditLogSheet({
    log,
    propertyLabels,
    timezone,
    open,
    onOpenChange,
    onCloseAutoFocus,
}: {
    log: AuditLogEntry | null;
    propertyLabels: AuditLogPropertyLabels;
    timezone: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onCloseAutoFocus: (event: Event) => void;
}) {
    const isPhone = useIsPhone();

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                data-test="audit-log-sheet"
                side={isPhone ? 'bottom' : 'right'}
                onCloseAutoFocus={onCloseAutoFocus}
                className={
                    isPhone
                        ? 'h-svh gap-0 border-t-0'
                        : 'w-full gap-0 rounded-l-2xl sm:max-w-110'
                }
            >
                {log !== null && (
                    <>
                        <SheetHeader className="gap-1 p-4 pr-14 md:p-6 md:pr-14">
                            <SheetTitle className="text-xl font-semibold break-words">
                                {log.action_label}
                            </SheetTitle>
                            <SheetDescription className="break-words">
                                {log.log_label}
                            </SheetDescription>
                        </SheetHeader>

                        <div className="grid min-h-0 flex-1 content-start gap-6 overflow-y-auto px-4 pb-4 md:px-6 md:pb-6">
                            <dl>
                                <Field label="Waktu">
                                    <span className="tabular-nums">
                                        {formatDateTimeWithZone(
                                            log.created_at,
                                            timezone,
                                        )}
                                    </span>
                                </Field>
                                <Field label="Pengguna">
                                    {log.causer === null ? (
                                        <span className="text-muted-foreground">
                                            Tanpa pengguna (tamu)
                                        </span>
                                    ) : (
                                        log.causer.name
                                    )}
                                </Field>
                                <Field label="Objek">
                                    {log.subject === null ? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    ) : (
                                        <span className="tabular-nums">
                                            {`${log.subject.type_label} #${log.subject.id}`}
                                        </span>
                                    )}
                                </Field>
                            </dl>

                            <AuditLogDetail
                                detail={log.detail}
                                propertyLabels={propertyLabels}
                            />
                        </div>
                    </>
                )}
            </SheetContent>
        </Sheet>
    );
}
