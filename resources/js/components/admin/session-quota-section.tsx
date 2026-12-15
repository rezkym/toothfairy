import { useRef, useState } from 'react';
import { SessionQuotaDialog } from '@/components/admin/session-quota-dialog';
import { SessionQuotaTable } from '@/components/admin/session-quota-table';
import type {
    SessionQuotaRow,
    SessionQuotaTarget,
    SessionQuotaValues,
} from '@/components/admin/session-quota-types';
import { SettingsSection } from '@/components/admin/settings-section';
import { Button } from '@/components/ui/button';

/**
 * Seksi "Kuota per cabang" di `admin/settings` (domains/11-admin-settings/ui.md §1.B, §2.B; D-623, D-624, D-625): tabel satu baris per cabang
 * dengan tombol "Ubah" per baris dan, bila diizinkan (Superadmin), tombol "Terapkan ke semua cabang" di atas tabel. Keduanya membuka
 * dialog; fokus kembali ke pemicunya setelah dialog tertutup.
 */
export function SessionQuotaSection({
    rows,
    defaults,
    canApplyToAll,
}: {
    rows: SessionQuotaRow[];
    defaults?: SessionQuotaValues;
    canApplyToAll: boolean;
}) {
    const [target, setTarget] = useState<SessionQuotaTarget | null>(null);
    const [open, setOpen] = useState(false);
    const trigger = useRef<HTMLElement | null>(null);

    function openFor(next: SessionQuotaTarget) {
        trigger.current =
            document.activeElement instanceof HTMLElement
                ? document.activeElement
                : null;
        setTarget(next);
        setOpen(true);
    }

    return (
        <SettingsSection
            id="session-quota"
            title="Kuota per cabang"
            description="Kuota awal terisi otomatis di form sesi, jadwal praktik, dan onboarding. Batas maksimal adalah kuota terbesar untuk satu sesi. Mengubah nilai tidak mengubah sesi dan jadwal yang sudah ada."
        >
            <div className="space-y-4">
                {canApplyToAll && defaults !== undefined && (
                    <div className="flex md:justify-end">
                        <Button
                            type="button"
                            variant="outline"
                            data-test="apply-session-quota-all-button"
                            className="w-full md:w-auto"
                            onClick={() => openFor({ all: defaults })}
                        >
                            Terapkan ke semua cabang
                        </Button>
                    </div>
                )}
                <SessionQuotaTable
                    rows={rows}
                    emptyState={
                        <p data-test="session-quota-empty">Belum ada cabang.</p>
                    }
                    onEdit={(branchId) => {
                        const row = rows.find(
                            (item) => item.branch_id === branchId,
                        );

                        if (row !== undefined) {
                            openFor(row);
                        }
                    }}
                />
            </div>

            <SessionQuotaDialog
                target={target}
                open={open}
                onOpenChange={setOpen}
                onCloseAutoFocus={(event) => {
                    event.preventDefault();
                    trigger.current?.focus();
                }}
            />
        </SettingsSection>
    );
}
