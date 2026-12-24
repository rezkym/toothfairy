import { Plus } from 'lucide-react';
import { useRef, useState } from 'react';

import type { StaffFollowUp } from '@/components/follow-ups/follow-up';
import { FollowUpSheet } from '@/components/follow-ups/follow-up-sheet';
import type { FollowUpStatusTarget } from '@/components/follow-ups/follow-up-status-dialog';
import { FollowUpStatusDialog } from '@/components/follow-ups/follow-up-status-dialog';
import { StaffFollowUpList } from '@/components/follow-ups/staff-follow-up-list';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';

const ADD_BUTTON = 'add-follow-up-button';

/**
 * Sheet/dialog dibuka lewat state, jadi fokus dikembalikan manual ke pemicunya (design/04-components/05-overlays-feedback.md §1, design/06-accessibility.md §Fokus keyboard). Bila pemicu
 * sudah hilang (baris menjadi final setelah selesai/batal), fokus ke "Tambah jadwal kontrol".
 */
function returnFocus(event: Event, testId: string) {
    event.preventDefault();
    (
        document.querySelector<HTMLElement>(`[data-test="${testId}"]`) ??
        document.querySelector<HTMLElement>(`[data-test="${ADD_BUTTON}"]`)
    )?.focus();
}

/**
 * Tab Kontrol `staff/visits/show` (domains/06-clinical-records/ui.md §2.3, MED-07, D-188, D-189, D-190 b/d): dokter pemilik (`can_update_follow_ups`)
 * mendapat tombol utama "Tambah jadwal kontrol" (sheet) dan aksi baris ("Ubah" sheet, "Tandai selesai"/"Batalkan jadwal
 * kontrol" dialog) pada baris `can_update`; selain itu hanya-baca + alert info alasan (design/04-components/01-buttons-forms.md §1). Daftar dari props;
 * sukses = props baru + toast server.
 */
export function VisitFollowUpsPanel({
    visitId,
    patientName,
    branchTimezone,
    followUps,
    canUpdate,
}: {
    visitId: number;
    patientName: string;
    branchTimezone: string;
    followUps: StaffFollowUp[];
    canUpdate: boolean;
}) {
    const panelRef = useRef<HTMLDivElement>(null);
    const [sheetOpen, setSheetOpen] = useState(false);
    const [editing, setEditing] = useState<StaffFollowUp | null>(null);
    const [statusOpen, setStatusOpen] = useState(false);
    const [statusTarget, setStatusTarget] =
        useState<FollowUpStatusTarget | null>(null);

    function openSheet(followUp: StaffFollowUp | null) {
        setEditing(followUp);
        setSheetOpen(true);
    }

    function openStatus(target: FollowUpStatusTarget) {
        setStatusTarget(target);
        setStatusOpen(true);
    }

    function closeFocus(event: Event, testId: string) {
        // Panel sudah dibuang ("Muat ulang", D-985): fokus milik halaman baru, bukan pemicu lama.
        if (panelRef.current === null) {
            event.preventDefault();

            return;
        }

        returnFocus(event, testId);
    }

    return (
        <div
            ref={panelRef}
            data-test="visit-follow-ups-panel"
            className="grid gap-4"
        >
            {canUpdate ? (
                <div className="flex md:justify-end">
                    <Button
                        type="button"
                        data-test={ADD_BUTTON}
                        className="w-full md:w-auto"
                        onClick={() => openSheet(null)}
                    >
                        <Plus aria-hidden />
                        Tambah jadwal kontrol
                    </Button>
                </div>
            ) : (
                <Alert variant="info" data-test="follow-ups-readonly">
                    <AlertDescription>
                        Hanya dokter kunjungan yang dapat menambah atau mengubah
                        jadwal kontrol.
                    </AlertDescription>
                </Alert>
            )}

            <StaffFollowUpList
                emptyText="Belum ada jadwal kontrol untuk kunjungan ini."
                followUps={followUps}
                actions={
                    canUpdate
                        ? {
                              onEdit: (followUp) => openSheet(followUp),
                              onComplete: (followUp) =>
                                  openStatus({ followUp, kind: 'complete' }),
                              onCancel: (followUp) =>
                                  openStatus({ followUp, kind: 'cancel' }),
                          }
                        : undefined
                }
            />

            <FollowUpSheet
                visitId={visitId}
                patientName={patientName}
                branchTimezone={branchTimezone}
                followUp={editing}
                open={sheetOpen}
                onOpenChange={setSheetOpen}
                onCloseAutoFocus={(event) =>
                    closeFocus(
                        event,
                        editing === null
                            ? ADD_BUTTON
                            : `follow-up-edit-${editing.id}`,
                    )
                }
            />
            <FollowUpStatusDialog
                visitId={visitId}
                target={statusTarget}
                patientName={patientName}
                open={statusOpen}
                onOpenChange={setStatusOpen}
                onCloseAutoFocus={(event) =>
                    closeFocus(
                        event,
                        `follow-up-menu-${statusTarget?.followUp.id}`,
                    )
                }
            />
        </div>
    );
}
